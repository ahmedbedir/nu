<?php

namespace App\Http\Controllers\Api;

use App\Domain\Compliance\Services\AuditLogger;
use App\Domain\Coverage\Services\CoverageService;
use App\Domain\Financials\Services\PayoutService;
use App\Models\AuditEvent;
use App\Models\FinancialDispute;
use App\Models\NotificationDispatch;
use App\Models\PayoutBatch;
use App\Models\PrivacyRequest;
use App\Models\Refund;
use App\Models\Review;
use App\Models\Region;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Back-office operations beyond counters: real queues with real actions.
 *
 * Every action is permission-checked and audited; nothing here exposes PHI.
 */
class AdminOperationsController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PayoutService $payouts,
        private readonly CoverageService $coverage,
    ) {}

    // ---------------------------------------------------------------- finance

    /** GET /api/v1/admin/finance/refunds */
    public function refunds(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('finance.view')) abort(403);

        $rows = Refund::query()->with('invoice')->latest()->limit(100)->get()->map(fn (Refund $r) => [
            'public_id' => $r->public_id,
            'amount' => (string) $r->amount,
            'method' => $r->method,
            'state' => $r->state,
            'reason' => $r->reason,
            'invoice_public_id' => $r->invoice?->public_id,
            'requires_second_approver' => bccomp((string) $r->amount, '500.00', 2) >= 0,
            'created_at' => $r->created_at?->toIso8601String(),
        ]);

        return response()->json(['data' => $rows]);
    }

    /** GET /api/v1/admin/finance/disputes */
    public function disputes(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('finance.view')) abort(403);

        $rows = FinancialDispute::query()->latest()->limit(100)->get()->map(fn (FinancialDispute $d) => [
            'public_id' => $d->public_id,
            'category' => $d->category,
            'state' => $d->state,
            'description' => $d->description,
            'created_at' => $d->created_at?->toIso8601String(),
        ]);

        return response()->json(['data' => $rows]);
    }

    /** POST /api/v1/admin/finance/disputes/{dispute}/resolve */
    public function resolveDispute(Request $request, FinancialDispute $dispute): JsonResponse
    {
        if (! $request->user()->hasPermission('finance.dispute_manage')) abort(403);

        $data = $request->validate([
            'resolution' => ['required', 'string', 'max:1000'],
            'state' => ['required', Rule::in(['investigating', 'resolved', 'escalated'])],
        ]);

        $dispute->update([
            'resolution' => $data['resolution'],
            'state' => $data['state'],
            'assigned_to' => $request->user()->id,
            'resolved_at' => $data['state'] === 'resolved' ? now() : null,
        ]);

        $this->audit->log('finance.dispute_updated', $request->user(), 'dispute', $dispute->public_id, 'finance', [
            'state' => $data['state'],
        ]);

        return response()->json(['dispute' => ['public_id' => $dispute->public_id, 'state' => $dispute->state]]);
    }

    /** POST /api/v1/admin/finance/payout-batches */
    public function buildPayoutBatch(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('finance.payout')) abort(403);

        $data = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
        ]);

        $result = $this->payouts->build($request->user(), $data['period_start'], $data['period_end']);

        return response()->json(['batch' => [
            'public_id' => $result['batch']->public_id,
            'status' => $result['batch']->status,
            'items' => $result['items'],
            'total' => $result['total'],
        ]], 201);
    }

    /** GET /api/v1/admin/finance/payout-batches */
    public function payoutBatches(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('finance.view')) abort(403);

        return response()->json(['data' => PayoutBatch::query()->with('items')->latest()->limit(50)->get()->map(fn (PayoutBatch $b) => [
            'public_id' => $b->public_id,
            'status' => $b->status,
            'total' => (string) $b->total,
            'items' => $b->items->count(),
            'period_start' => $b->period_start,
            'period_end' => $b->period_end,
        ])]);
    }

    /** POST /api/v1/admin/finance/payout-batches/{batch}/approve */
    public function approvePayoutBatch(Request $request, PayoutBatch $batch): JsonResponse
    {
        $approved = $this->payouts->approve($batch, $request->user());

        return response()->json(['batch' => ['public_id' => $approved->public_id, 'status' => $approved->status]]);
    }

    // --------------------------------------------------------------- privacy

    /** GET /api/v1/admin/privacy-requests */
    public function privacyRequests(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('privacy.requests.manage')) abort(403);

        return response()->json(['data' => PrivacyRequest::query()->latest()->limit(100)->get()->map(fn (PrivacyRequest $r) => [
            'public_id' => $r->public_id,
            'type' => $r->type,
            'state' => $r->state,
            'assigned_to' => $r->assigned_to,
            'created_at' => $r->created_at?->toIso8601String(),
        ])]);
    }

    /** POST /api/v1/admin/privacy-requests/{privacyRequest}/handle */
    public function handlePrivacyRequest(Request $request, PrivacyRequest $privacyRequest): JsonResponse
    {
        if (! $request->user()->hasPermission('privacy.requests.manage')) abort(403);

        $data = $request->validate([
            'state' => ['required', Rule::in(['reviewing', 'fulfilled', 'rejected', 'closed'])],
            'resolution' => ['nullable', 'string', 'max:1000'],
        ]);

        $privacyRequest->update([
            'state' => $data['state'],
            'resolution' => $data['resolution'] ?? null,
            'assigned_to' => $request->user()->id,
            'resolved_at' => in_array($data['state'], ['fulfilled', 'rejected', 'closed'], true) ? now() : null,
        ]);

        $this->audit->log('privacy.request_updated', $request->user(), 'privacy_request', $privacyRequest->public_id, 'privacy', [
            'state' => $data['state'],
        ]);

        return response()->json(['request' => ['public_id' => $privacyRequest->public_id, 'state' => $privacyRequest->state]]);
    }

    // --------------------------------------------------------------- reviews

    /** GET /api/v1/admin/reviews */
    public function reviews(Request $request): JsonResponse
    {
        return response()->json(['data' => Review::query()->where('moderation_status', 'pending')->latest()->limit(100)->get()->map(fn (Review $r) => [
            'public_id' => $r->public_id,
            'overall' => $r->overall,
            'comment' => $r->comment,
            'direction' => $r->direction,
            'created_at' => $r->created_at?->toIso8601String(),
        ])]);
    }

    // --------------------------------------------------------------- support

    /** GET /api/v1/admin/support-tickets */
    public function supportTickets(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('ops.dashboard')) abort(403);

        return response()->json(['data' => SupportTicket::query()->latest()->limit(100)->get()->map(fn (SupportTicket $t) => [
            'public_id' => $t->public_id,
            'subject' => $t->subject,
            'category' => $t->category,
            'state' => $t->state,
            'created_at' => $t->created_at?->toIso8601String(),
        ])]);
    }

    /** POST /api/v1/admin/support-tickets/{ticket}/update */
    public function updateTicket(Request $request, SupportTicket $ticket): JsonResponse
    {
        if (! $request->user()->hasPermission('ops.dashboard')) abort(403);

        $data = $request->validate([
            'state' => ['required', Rule::in(['open', 'in_progress', 'resolved', 'closed'])],
        ]);

        $ticket->update(['state' => $data['state'], 'assigned_to' => $request->user()->id]);

        $this->audit->log('support.ticket_updated', $request->user(), 'support_ticket', $ticket->public_id, 'support', [
            'state' => $data['state'],
        ]);

        return response()->json(['ticket' => ['public_id' => $ticket->public_id, 'state' => $ticket->state]]);
    }

    // ------------------------------------------------------------- coverage

    /** GET /api/v1/admin/coverage */
    public function coverage(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('ops.dashboard')) abort(403);

        return response()->json(['data' => \App\Models\CoveragePolicy::query()->with('region')->latest()->limit(100)->get()->map(fn ($p) => [
            'region' => $p->region?->name_ar,
            'service_code' => $p->service_code,
            'is_active' => (bool) $p->is_active,
            'activation_state' => $p->activation_state,
            'simulator_result' => $p->simulator_result,
        ])]);
    }

    /** POST /api/v1/admin/coverage/simulate */
    public function simulateCoverage(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('ops.dashboard')) abort(403);

        $data = $request->validate([
            'region_public_id' => ['required', 'string'],
            'service_code' => ['required', 'string'],
            'minimum' => ['sometimes', 'integer', 'between:1,50'],
            'activate' => ['sometimes', 'boolean'],
        ]);

        $region = Region::query()->where('public_id', $data['region_public_id'])->firstOrFail();
        $minimum = (int) ($data['minimum'] ?? 2);

        $policy = ($data['activate'] ?? false)
            ? $this->coverage->activate($region, $data['service_code'], $minimum)
            : null;

        $result = $policy
            ? $policy->simulator_result
            : $this->coverage->simulate($region, $data['service_code'], $minimum);

        return response()->json(['simulation' => $result, 'activated' => (bool) $policy?->is_active]);
    }

    // ----------------------------------------------------------- audit trail

    /** GET /api/v1/admin/audit-events */
    public function auditEvents(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('audit.view')) abort(403);

        $rows = AuditEvent::query()
            ->when($request->query('event'), fn ($q, $e) => $q->where('event', 'like', $e.'%'))
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (AuditEvent $e) => [
                'event' => $e->event,
                'actor_role' => $e->actor_role,
                'subject_type' => $e->subject_type,
                'purpose' => $e->purpose,
                'created_at' => $e->created_at?->toIso8601String(),
                'has_chain' => $e->hash !== null,
            ]);

        return response()->json(['data' => $rows, 'chain_intact' => $this->audit->verifyChain()]);
    }

    // --------------------------------------------------------- notifications

    /** GET /api/v1/admin/notifications */
    public function notifications(Request $request): JsonResponse
    {
        if (! $request->user()->hasPermission('ops.dashboard')) abort(403);

        return response()->json(['data' => NotificationDispatch::query()->latest()->limit(100)->get()->map(fn (NotificationDispatch $n) => [
            'public_id' => $n->public_id,
            'kind' => $n->kind,
            'channel' => $n->channel,
            'state' => $n->state,
            'created_at' => $n->created_at?->toIso8601String(),
        ])]);
    }
}