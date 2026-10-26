<?php

namespace App\Http\Controllers\Api;

use App\Domain\Subscriptions\Services\SubscriptionService;
use App\Models\CustomerSubscription;
use App\Models\SubscriptionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /** GET /api/v1/subscription-plans — public catalogue of active plans. */
    public function plans(): JsonResponse
    {
        $plans = SubscriptionPlan::query()->where('status', 'active')->get()->map(fn (SubscriptionPlan $p) => [
            'public_id' => $p->public_id,
            'code' => $p->code,
            'name_ar' => $p->name_ar,
            'name_en' => $p->name_en,
            'kind' => $p->kind,
            'units' => $p->units,
            'price' => (string) $p->price,
            'currency' => $p->currency,
            'family_shared' => $p->family_shared,
            'max_pauses' => $p->max_pauses,
        ]);

        return response()->json(['data' => $plans]);
    }

    /** GET /api/v1/subscriptions — the caller's own subscriptions. */
    public function mine(Request $request): JsonResponse
    {
        $subs = CustomerSubscription::query()
            ->where('user_id', $request->user()->id)
            ->with('plan')
            ->latest()
            ->get()
            ->map(fn (CustomerSubscription $s) => $this->present($s));

        return response()->json(['data' => $subs]);
    }

    /** POST /api/v1/subscriptions */
    public function purchase(Request $request): JsonResponse
    {
        $data = $request->validate(['plan_public_id' => ['required', 'string']]);
        $plan = SubscriptionPlan::query()->where('public_id', $data['plan_public_id'])->firstOrFail();
        $subscription = $this->subscriptions->purchase($request->user(), $plan);

        return response()->json(['subscription' => $this->present($subscription->load('plan'))], 201);
    }

    /** POST /api/v1/subscriptions/{subscription}/pause */
    public function pause(Request $request, CustomerSubscription $subscription): JsonResponse
    {
        if ((int) $subscription->user_id !== (int) $request->user()->id) abort(403);
        return response()->json(['subscription' => $this->present($this->subscriptions->pause($subscription, $request->user())->load('plan'))]);
    }

    /** POST /api/v1/subscriptions/{subscription}/resume */
    public function resume(Request $request, CustomerSubscription $subscription): JsonResponse
    {
        if ((int) $subscription->user_id !== (int) $request->user()->id) abort(403);
        return response()->json(['subscription' => $this->present($this->subscriptions->resume($subscription)->load('plan'))]);
    }

    private function present(CustomerSubscription $s): array
    {
        return [
            'public_id' => $s->public_id,
            'plan_name_ar' => $s->plan?->name_ar,
            'plan_name_en' => $s->plan?->name_en,
            'units_remaining' => $s->units_remaining,
            'used_units' => $s->used_units,
            'status' => $s->status,
            'purchased_at' => $s->purchased_at?->toIso8601String(),
            'valid_until' => $s->valid_until?->toIso8601String(),
            'pauses_used' => $s->pauses_used,
        ];
    }
}