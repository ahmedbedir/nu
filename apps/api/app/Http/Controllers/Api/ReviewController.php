<?php

namespace App\Http\Controllers\Api;

use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Post-visit ratings (decisions #53–#55).
 *
 * A review is only accepted from a participant of a completed booking, and it is
 * NOT published until moderated. Ratings never influence clinical eligibility.
 */
class ReviewController extends Controller
{
    /** POST /api/v1/bookings/{booking}/reviews */
    public function store(Request $request, Booking $booking): JsonResponse
    {
        $isCustomer = (int) $booking->customer_user_id === (int) $request->user()->id;
        $isProvider = \App\Models\ProfessionalProfile::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($booking->professional_profile_id)
            ->exists();

        if (! $isCustomer && ! $isProvider) abort(403);

        if (! in_array($booking->state, ['provider_completed', 'customer_review_pending', 'invoiced', 'settled', 'closed'], true)) {
            return response()->json([
                'message' => 'لا يمكن التقييم قبل إتمام الزيارة',
                'code' => 'visit_not_completed',
            ], 409);
        }

        $data = $request->validate([
            'overall' => ['required', 'integer', 'between:1,5'],
            'cleanliness' => ['nullable', 'integer', 'between:1,5'],
            'punctuality' => ['nullable', 'integer', 'between:1,5'],
            'professionalism' => ['nullable', 'integer', 'between:1,5'],
            'communication' => ['nullable', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'direction' => ['sometimes', Rule::in(['customer_to_provider', 'provider_to_customer'])],
        ]);

        $review = Review::updateOrCreate(
            ['booking_id' => $booking->id, 'author_user_id' => $request->user()->id],
            [
                'visit_id' => $booking->visit?->id,
                'professional_profile_id' => $booking->professional_profile_id,
                'direction' => $data['direction'] ?? 'customer_to_provider',
                'overall' => $data['overall'],
                'cleanliness' => $data['cleanliness'] ?? null,
                'punctuality' => $data['punctuality'] ?? null,
                'professionalism' => $data['professionalism'] ?? null,
                'communication' => $data['communication'] ?? null,
                'comment' => $data['comment'] ?? null,
                'moderation_status' => 'pending',
            ],
        );

        return response()->json(['review' => [
            'public_id' => $review->public_id,
            'overall' => $review->overall,
            'moderation_status' => $review->moderation_status,
        ]], 201);
    }

    /** GET /api/v1/professionals/{profile}/reviews — approved reviews only. */
    public function forProfessional(string $profile): JsonResponse
    {
        $reviews = Review::query()
            ->whereHas('professional', fn ($q) => $q->where('public_id', $profile))
            ->where('moderation_status', 'approved')
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (Review $r) => [
                'overall' => $r->overall,
                'comment' => $r->comment,
                'created_at' => $r->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'data' => $reviews,
            'average' => $reviews->isEmpty() ? null : round($reviews->avg('overall'), 2),
        ]);
    }

    /** POST /api/v1/admin/reviews/{review}/moderate — staff only. */
    public function moderate(Request $request, Review $review): JsonResponse
    {
        $data = $request->validate([
            'verdict' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        $review->update([
            'moderation_status' => $data['verdict'],
            'moderated_by' => $request->user()->id,
            'moderated_at' => now(),
        ]);

        return response()->json(['review' => [
            'public_id' => $review->public_id,
            'moderation_status' => $review->moderation_status,
        ]]);
    }
}