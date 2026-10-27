<?php

namespace App\Http\Controllers\Api;

use App\Models\Visit;
use App\Models\VisitProcedure;
use App\Models\ProfessionalProfile;
use App\Domain\Compliance\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * In-visit clinical procedure documentation and shift handover (PRD-07, #93, #142).
 *
 * Records are append-only. A correction never overwrites the original: it stores the
 * prior snapshot alongside the corrected note, an actor and a reason (#97, T-038).
 */
class ProcedureController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /api/v1/visits/{visit}/procedures */
    public function index(Request $request, Visit $visit): JsonResponse
    {
        $this->assertCanView($request, $visit);

        return response()->json(['data' => $visit->procedures()->get()->map(fn (VisitProcedure $p) => [
            'public_id' => $p->public_id,
            'code' => $p->code,
            'name_ar' => $p->name_ar,
            'name_en' => $p->name_en,
            'notes' => $p->notes,
            'minutes' => $p->minutes,
            'source' => $p->source,
        ])]);
    }

    /** POST /api/v1/visits/{visit}/procedures */
    public function store(Request $request, Visit $visit): JsonResponse
    {
        $profile = $this->assertProvider($request, $visit);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'minutes' => ['nullable', 'integer', 'between:1,600'],
            'source' => ['sometimes', 'in:booked,added'],
        ]);

        if ($visit->session_started_at === null) {
            return response()->json([
                'message' => 'لا يمكن توثيق إجراء قبل بدء الجلسة المعتمدة',
                'code' => 'session_not_started',
            ], 409);
        }

        // An in-visit addition is marked so the invoice can require consent for it.
        $procedure = VisitProcedure::create([
            'visit_id' => $visit->id,
            'code' => $data['code'],
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'notes' => $data['notes'] ?? null,
            'minutes' => $data['minutes'] ?? null,
            'source' => $data['source'] ?? 'booked',
            'price' => 0,
        ]);

        $this->audit->log('visit.procedure_recorded', $request->user(), 'visit', $visit->public_id, 'visit_execution', [
            'code' => $procedure->code,
        ]);

        return response()->json(['procedure' => ['public_id' => $procedure->public_id]], 201);
    }

    /** POST /api/v1/visits/{visit}/procedures/{procedure}/correct */
    public function correct(Request $request, Visit $visit, VisitProcedure $procedure): JsonResponse
    {
        $this->assertProvider($request, $visit);

        if ((int) $procedure->visit_id !== (int) $visit->id) abort(404);

        $data = $request->validate([
            'notes' => ['required', 'string', 'max:2000'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $original = json_encode([
            'code' => $procedure->code,
            'name_ar' => $procedure->name_ar,
            'name_en' => $procedure->name_en,
            'notes' => $procedure->notes,
            'minutes' => $procedure->minutes,
        ], JSON_UNESCAPED_UNICODE);

        \App\Models\VisitProcedureCorrection::create([
            'procedure_id' => $procedure->id,
            'original_snapshot' => $original,
            'corrected_notes' => $data['notes'],
            'reason' => $data['reason'],
            'actor_user_id' => $request->user()->id,
        ]);

        $procedure->update(['notes' => $data['notes'], 'source' => 'corrected']);

        $this->audit->log('visit.procedure_corrected', $request->user(), 'visit', $visit->public_id, 'visit_execution', [
            'reason' => $data['reason'],
        ]);

        return response()->json([
            'procedure' => ['public_id' => $procedure->public_id],
            'original_preserved' => true,
        ]);
    }

    /** POST /api/v1/visits/{visit}/handover */
    public function handover(Request $request, Visit $visit): JsonResponse
    {
        $this->assertProvider($request, $visit);

        $data = $request->validate([
            'summary' => ['required', 'string', 'max:2000'],
            'to_professional_name' => ['nullable', 'string', 'max:160'],
        ]);

        $handover = \App\Models\ClinicalHandover::create([
            'visit_id' => $visit->id,
            'summary' => $data['summary'],
            'to_professional_name' => $data['to_professional_name'] ?? null,
            'procedures_done' => $visit->procedures()->pluck('code')->all(),
        ]);

        $this->audit->log('visit.handover_recorded', $request->user(), 'visit', $visit->public_id, 'visit_execution');

        return response()->json(['handover' => ['id' => $handover->id]], 201);
    }

    private function assertProvider(Request $request, Visit $visit): ProfessionalProfile
    {
        $profile = ProfessionalProfile::query()->where('user_id', $request->user()->id)->first();

        if (! $profile || (int) $profile->id !== (int) $visit->professional_profile_id) abort(403);

        return $profile;
    }

    private function assertCanView(Request $request, Visit $visit): void
    {
        $visit->loadMissing('booking');
        $profile = ProfessionalProfile::query()->where('user_id', $request->user()->id)->first();

        $isCustomer = (int) $visit->booking->customer_user_id === (int) $request->user()->id;
        $isProvider = $profile && (int) $profile->id === (int) $visit->professional_profile_id;

        if (! $isCustomer && ! $isProvider) abort(403);
    }
}