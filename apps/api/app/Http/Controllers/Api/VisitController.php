<?php

namespace App\Http\Controllers\Api;

use App\Models\ProfessionalProfile;
use App\Models\Visit;
use App\Domain\Visits\Services\VisitSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Visit list, visibility and execution endpoints. */
class VisitController extends Controller
{
    public function __construct(private readonly VisitSessionService $visits) {}

    /** GET /api/v1/visits */
    public function index(Request $request): JsonResponse
    {
        $profile = ProfessionalProfile::query()->where('user_id', $request->user()->id)->first();

        $visits = Visit::query()
            ->whereHas('booking', function ($q) use ($request, $profile) {
                $q->when($profile, fn ($x) => $x->where('professional_profile_id', $profile->id), fn ($x) => $x->where('customer_user_id', $request->user()->id));
            })
            ->with(['booking.request.service', 'booking.visitAddress', 'professional'])
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (Visit $v) => $this->summary($v));

        return response()->json(['data' => $visits]);
    }

    /** GET /api/v1/visits/{visit} */
    public function show(Request $request, Visit $visit): JsonResponse
    {
        $visit->loadMissing('booking');
        $profile = ProfessionalProfile::query()->where('user_id', $request->user()->id)->first();
        $isCustomer = (int) $visit->booking->customer_user_id === (int) $request->user()->id;
        $isProvider = $profile && (int) $profile->id === (int) $visit->professional_profile_id;

        if (! $isCustomer && ! $isProvider) abort(403);

        return response()->json(['visit' => $this->summary($visit)]);
    }

    public function departureEta(Request $request, Visit $visit): JsonResponse
    {
        $this->assertProvider($request, $visit);
        $data = $request->validate(['minutes' => ['required', 'integer', 'between:0,240']]);
        return response()->json(['visit' => $this->summary($this->visits->setDepartureEta($visit, (int) $data['minutes'], $request->user()))]);
    }

    public function depart(Request $request, Visit $visit): JsonResponse
    {
        $this->assertProvider($request, $visit);
        return response()->json(['visit' => $this->summary($this->visits->markDeparted($visit, $request->user()))]);
    }

    public function arrive(Request $request, Visit $visit): JsonResponse
    {
        $this->assertProvider($request, $visit);
        $data = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:22,31.9'],
            'longitude' => ['nullable', 'numeric', 'between:24.6,36.9'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0'],
        ]);
        $updated = $this->visits->claimArrival($visit, $request->user(), $data['latitude'] ?? null, $data['longitude'] ?? null, $data['accuracy_m'] ?? null);
        return response()->json(['visit' => $this->summary($updated), 'note' => 'geofence_is_a_signal_only_it_never_starts_billing']);
    }

    public function confirmArrival(Request $request, Visit $visit): JsonResponse
    {
        $visit->loadMissing('booking');
        if ((int) $visit->booking->customer_user_id !== (int) $request->user()->id) abort(403);
        return response()->json(['visit' => $this->summary($this->visits->confirmArrival($visit, $request->user()))]);
    }

    public function complete(Request $request, Visit $visit): JsonResponse
    {
        $this->assertProvider($request, $visit);
        return response()->json(['visit' => $this->summary($this->visits->complete($visit, $request->user()))]);
    }

    private function assertProvider(Request $request, Visit $visit): void
    {
        $profile = ProfessionalProfile::query()->where('user_id', $request->user()->id)->first();
        if (! $profile || (int) $visit->professional_profile_id !== (int) $profile->id) abort(403);
    }

    private function summary(Visit $visit): array
    {
        return [
            'public_id' => $visit->public_id,
            'state' => $visit->state,
            'booking_public_id' => $visit->booking?->public_id,
            'departed_at' => $visit->departed_at?->toIso8601String(),
            'arrival_claimed_at' => $visit->arrival_claimed_at?->toIso8601String(),
            'arrival_confirmed_at' => $visit->arrival_confirmed_at?->toIso8601String(),
            'session_started_at' => $visit->session_started_at?->toIso8601String(),
            'session_ended_at' => $visit->session_ended_at?->toIso8601String(),
            'billed_minutes' => $visit->billed_minutes,
        ];
    }
}