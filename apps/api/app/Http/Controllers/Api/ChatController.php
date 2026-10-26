<?php

namespace App\Http\Controllers\Api;

use App\Models\Booking;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ProfessionalProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Visit chat (decision #221).
 *
 * Chat exists only inside a legitimate booking and only for its two participants.
 * Messages are stored, never broadcast to third parties, and the UI must not be
 * used to send clinical orders.
 */
class ChatController extends Controller
{
    /** GET /api/v1/bookings/{booking}/conversation */
    public function show(Request $request, Booking $booking): JsonResponse
    {
        $this->assertParticipant($request, $booking);

        $conversation = ChatConversation::firstOrCreate(
            ['booking_id' => $booking->id, 'scope' => 'visit'],
            ['status' => 'open'],
        );

        return response()->json([
            'conversation' => [
                'public_id' => $conversation->public_id,
                'status' => $conversation->status,
                'messages' => $conversation->messages()->get()->map(fn (ChatMessage $m) => [
                    'public_id' => $m->public_id ?? null,
                    'sender_role' => $m->sender_role,
                    'body' => $m->body,
                    'created_at' => $m->created_at?->toIso8601String(),
                ]),
            ],
        ]);
    }

    /** POST /api/v1/bookings/{booking}/conversation/messages */
    public function send(Request $request, Booking $booking): JsonResponse
    {
        $role = $this->assertParticipant($request, $booking);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $conversation = ChatConversation::firstOrCreate(
            ['booking_id' => $booking->id, 'scope' => 'visit'],
            ['status' => 'open'],
        );

        if ($conversation->status !== 'open') {
            return response()->json(['message' => 'المحادثة مغلقة', 'code' => 'conversation_closed'], 409);
        }

        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $request->user()->id,
            'sender_role' => $role,
            'body' => $data['body'],
        ]);

        return response()->json(['message' => [
            'sender_role' => $message->sender_role,
            'body' => $message->body,
            'created_at' => $message->created_at?->toIso8601String(),
        ]], 201);
    }

    private function assertParticipant(Request $request, Booking $booking): string
    {
        if ((int) $booking->customer_user_id === (int) $request->user()->id) {
            return 'customer';
        }

        $isProvider = ProfessionalProfile::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($booking->professional_profile_id)
            ->exists();

        if ($isProvider) {
            return 'professional';
        }

        abort(403);
    }
}