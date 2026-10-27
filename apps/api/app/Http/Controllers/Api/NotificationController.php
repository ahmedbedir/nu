<?php

namespace App\Http\Controllers\Api;

use App\Models\NotificationDispatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Local notification/outbox visibility. Real transport adapters remain external gates. */
class NotificationController extends Controller
{
    /** GET /api/v1/admin/notifications */
    public function index(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('ops.dashboard')) abort(403);

        return response()->json(['data' => NotificationDispatch::query()->latest()->limit(100)->get()->map(fn ($n) => [
            'public_id' => $n->public_id,
            'kind' => $n->kind,
            'channel' => $n->channel,
            'state' => $n->state,
            'created_at' => $n->created_at?->toIso8601String(),
        ])]);
    }

    /** POST /api/v1/admin/notifications/{dispatch}/retry */
    public function retry(Request $request, NotificationDispatch $dispatch): JsonResponse
    {
        if (! $request->user()->hasPermission('ops.intervene')) abort(403);

        if (! in_array($dispatch->state, ['failed', 'queued'], true)) {
            return response()->json(['message' => 'لا يمكن إعادة محاولة الإرسال في حالته الحالية', 'code' => 'notification_not_retryable'], 409);
        }

        $dispatch->update(['state' => 'queued', 'provider_reference' => null]);

        return response()->json(['dispatch' => ['public_id' => $dispatch->public_id, 'state' => $dispatch->state]]);
    }
}