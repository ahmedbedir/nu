<?php

namespace App\Domain\Subscriptions\Services;

use App\Models\CustomerSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * Subscription consumption (decisions #153–#162).
 *
 * Validity starts at purchase. A visit consumes units exactly once (enforced by a
 * unique index on `subscription_usage`), and a plan may only be paused within its
 * documented cap.
 */
class SubscriptionService
{
    public function purchase(User $user, SubscriptionPlan $plan): CustomerSubscription
    {
        if ($plan->status !== 'active') {
            throw new \DomainException('الباقة غير متاحة للشراء');
        }

        return DB::transaction(fn () => CustomerSubscription::create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'units_remaining' => $plan->units,
            'used_units' => 0,
            'purchased_at' => now(),
            'valid_until' => now()->addYear(),
            'status' => 'active',
        ]));
    }

    /**
     * Consume one unit for a visit. Idempotent per (subscription, visit).
     *
     * @return array{consumed: bool, reason?: string, units_remaining?: int}
     */
    public function consumeForVisit(CustomerSubscription $subscription, Visit $visit): array
    {
        return DB::transaction(function () use ($subscription, $visit) {
            $locked = CustomerSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                return ['consumed' => false, 'reason' => 'subscription_not_active'];
            }

            if ($locked->units_remaining < 1) {
                return ['consumed' => false, 'reason' => 'no_units_remaining'];
            }

            $already = \App\Models\SubscriptionUsage::query()
                ->where('customer_subscription_id', $locked->id)
                ->where('reference_type', 'visit')
                ->where('reference_id', (string) $visit->id)
                ->exists();

            if ($already) {
                return ['consumed' => false, 'reason' => 'already_consumed', 'units_remaining' => $locked->units_remaining];
            }

            \App\Models\SubscriptionUsage::create([
                'customer_subscription_id' => $locked->id,
                'reference_type' => 'visit',
                'reference_id' => (string) $visit->id,
                'units' => 1,
                'used_at' => now(),
            ]);

            $locked->decrement('units_remaining');
            $locked->increment('used_units');

            return ['consumed' => true, 'units_remaining' => $locked->fresh()->units_remaining];
        });
    }

    public function pause(CustomerSubscription $subscription, User $actor): CustomerSubscription
    {
        $plan = $subscription->plan;

        if (! $subscription->isActive()) {
            throw new \DomainException('لا يمكن إيقاف اشتراك غير نشط');
        }

        if ($subscription->pauses_used >= $plan->max_pauses) {
            throw new \DomainException('تم استخدام عدد مرات الإيقاف المتاح لهذه الباقة');
        }

        $subscription->update([
            'status' => 'paused',
            'paused_at' => now(),
            'pauses_used' => $subscription->pauses_used + 1,
        ]);

        return $subscription->fresh();
    }

    public function resume(CustomerSubscription $subscription): CustomerSubscription
    {
        if ($subscription->status !== 'paused') {
            throw new \DomainException('الاشتراك ليس موقوفًا');
        }

        $subscription->update(['status' => 'active', 'resumed_at' => now()]);

        return $subscription->fresh();
    }
}