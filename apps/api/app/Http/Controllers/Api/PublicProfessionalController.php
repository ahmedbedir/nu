<?php

namespace App\Http\Controllers\Api;

use App\Models\ProfessionalProfile;
use App\Models\Review;
use Illuminate\Http\JsonResponse;

/** Public professional summaries only: no live location, phone, credential number or PHI. */
class PublicProfessionalController extends Controller
{
    public function index(): JsonResponse
    {
        $profiles = ProfessionalProfile::query()
            ->where('status', 'active')
            ->with('profession')
            ->withAvg(['reviews as rating' => fn ($q) => $q->where('moderation_status', 'approved')], 'overall')
            ->withCount(['reviews as review_count' => fn ($q) => $q->where('moderation_status', 'approved')])
            ->limit(100)
            ->get()
            ->map(fn ($p) => $this->present($p));

        return response()->json(['data' => $profiles]);
    }

    public function show(ProfessionalProfile $professional): JsonResponse
    {
        if ($professional->status !== 'active') abort(404);

        $professional
            ->load('profession')
            ->loadAvg(['reviews as rating' => fn ($q) => $q->where('moderation_status', 'approved')], 'overall')
            ->loadCount(['reviews as review_count' => fn ($q) => $q->where('moderation_status', 'approved')]);

        return response()->json(['professional' => $this->present($professional) + [
            'reviews' => Review::query()
                ->where('professional_profile_id', $professional->id)
                ->where('moderation_status', 'approved')
                ->latest()
                ->limit(20)
                ->get(['overall', 'comment', 'created_at']),
        ]]);
    }

    private function present(ProfessionalProfile $p): array
    {
        return [
            'public_id' => $p->public_id,
            'display_name' => $p->display_name,
            'profession' => $p->profession?->name_ar,
            'years_experience_self_declared' => $p->years_experience_self_declared,
            'experience_label' => 'self_declared_not_verified',
            'rating' => isset($p->rating) ? round((float) $p->rating, 2) : null,
            'review_count' => (int) ($p->review_count ?? 0),
            'status' => $p->status,
        ];
    }
}