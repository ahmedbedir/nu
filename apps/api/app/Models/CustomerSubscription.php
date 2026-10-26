<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A purchased plan. Validity starts at purchase (#159) and units are consumed
 * exactly once per visit reference (unique index on usage).
 */
class CustomerSubscription extends Model
{
    use HasPublicId;

    protected $fillable = [
        'user_id', 'subscription_plan_id', 'units_remaining', 'used_units',
        'purchased_at', 'valid_until', 'status', 'paused_at', 'resumed_at', 'pauses_used',
    ];

    protected function casts(): array
    {
        return [
            'purchased_at' => 'datetime',
            'valid_until' => 'datetime',
            'paused_at' => 'datetime',
            'resumed_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active'
            && ($this->valid_until === null || $this->valid_until->isFuture());
    }
}