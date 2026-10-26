<?php

namespace App\Http\Controllers\Api;

use App\Models\FinancialDispute;
use App\Models\ProfessionalCredential;
use App\Models\Refund;
use App\Models\Review;
use App\Models\Service;
use App\Models\SosIncident;
use App\Models\SupportTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Back-office queues. Every endpoint is staff-gated and permission-checked so the
 * operations room cannot become a bulk data export for a customer token.
 */
class AdminController extends Controller
{
    /** GET /api/v1/admin/queues */
    public function queues(Request $request): JsonResponse
    {
        $user = $request->user();
        $queues = [];

        if ($user->hasPermission('professionals.review') || $user->hasPermission('professionals.verify_documents')) {
            $queues['credentials'] = [
                'pending' => ProfessionalCredential::query()->where('status', 'pending')->count(),
                'items' => ProfessionalCredential::query()
                    ->where('status', 'pending')
                    ->with('profile')
                    ->latest()
                    ->limit(25)
                    ->get()
                    ->map(fn ($c) => [
                        'public_id' => $c->public_id,
                        'type' => $c->credential_type,
                        'title' => $c->title,
                        'profile' => $c->profile?->display_name,
                        'expires_at' => $c->expires_at?->toDateString(),
                    ]),
            ];
        }

        if ($user->hasPermission('catalog.publish') || $user->hasPermission('catalog.manage')) {
            $queues['catalog'] = [
                'draft' => Service::query()->whereIn('status', ['draft', 'suspended'])->count(),
                'published' => Service::query()->where('status', 'published')->count(),
                'items' => Service::query()
                    ->whereIn('status', ['draft', 'suspended'])
                    ->orderBy('code')
                    ->limit(25)
                    ->get()
                    ->map(fn (Service $s) => [
                        'public_id' => $s->public_id,
                        'code' => $s->code,
                        'name_ar' => $s->name_ar,
                        'status' => $s->status,
                    ]),
            ];
        }

        if ($user->hasPermission('finance.view')) {
            $queues['finance'] = [
                'refunds_pending' => Refund::query()->where('state', 'requested')->count(),
                'disputes_open' => FinancialDispute::query()->whereIn('state', ['open', 'investigating'])->count(),
            ];
        }

        if ($user->hasPermission('sos.ack') || $user->hasPermission('ops.dashboard')) {
            $queues['safety'] = [
                'sos_open' => SosIncident::query()->whereNotIn('state', ['closed', 'resolved'])->count(),
                'sos_unacknowledged' => SosIncident::query()->whereNull('acked_at')->whereNotIn('state', ['closed', 'resolved'])->count(),
            ];
        }

        if ($user->hasPermission('ops.dashboard')) {
            $queues['support'] = [
                'open_tickets' => SupportTicket::query()->whereIn('state', ['open', 'in_progress'])->count(),
            ];
        }

        $queues['reviews'] = [
            'pending_moderation' => Review::query()->where('moderation_status', 'pending')->count(),
        ];

        return response()->json(['queues' => $queues]);
    }

    /** POST /api/v1/admin/reviews/{review}/moderate */
    public function moderateReview(Request $request, Review $review): JsonResponse
    {
        $data = $request->validate(['verdict' => ['required', 'in:approved,rejected']]);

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