<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionUsage extends Model
{
    // The schema deliberately uses the singular physical table name.
    protected $table = 'subscription_usage';

    protected $fillable = [
        'customer_subscription_id', 'reference_type', 'reference_id', 'units', 'used_at',
    ];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(CustomerSubscription::class, 'customer_subscription_id');
    }
}