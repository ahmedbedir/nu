<?php

namespace App\Http\Controllers\Api;

use App\Models\SupportTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportController extends Controller
{
    /** GET /api/v1/support-tickets */
    public function index(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()
            ->when(
                $request->user()->roles()->whereIn('scope', ['staff', 'system'])->exists(),
                fn ($q) => $q,
                fn ($q) => $q->where('user_id', $request->user()->id),
            )
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (SupportTicket $t) => [
                'public_id' => $t->public_id,
                'subject' => $t->subject,
                'category' => $t->category,
                'state' => $t->state,
                'created_at' => $t->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $tickets]);
    }

    /** POST /api/v1/support-tickets */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:4000'],
            'category' => ['sometimes', Rule::in(['general', 'clinical', 'financial', 'safety', 'privacy'])],
            'booking_public_id' => ['nullable', 'string'],
        ]);

        $bookingId = null;

        if (! empty($data['booking_public_id'])) {
            $booking = \App\Models\Booking::query()->where('public_id', $data['booking_public_id'])->first();

            if ($booking && (int) $booking->customer_user_id === (int) $request->user()->id) {
                $bookingId = $booking->id;
            }
        }

        $ticket = SupportTicket::create([
            'user_id' => $request->user()->id,
            'booking_id' => $bookingId,
            'subject' => $data['subject'],
            'description' => $data['description'],
            'category' => $data['category'] ?? 'general',
            'state' => 'open',
        ]);

        return response()->json(['ticket' => [
            'public_id' => $ticket->public_id,
            'state' => $ticket->state,
        ]], 201);
    }
}