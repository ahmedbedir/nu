<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPlan extends Model
{
    use HasPublicId;

    protected $fillable = [
        'code', 'name_ar', 'name_en', 'kind', 'units', 'price', 'currency',
        'service_codes', 'region_codes', 'family_shared', 'carry_forward_months',
        'max_pauses', 'pause_max_days', 'renewal_mode', 'status',
    ];

    protected function casts(): array
    {
        return [
            'service_codes' => 'array',
            'region_codes' => 'array',
            'family_shared' => 'boolean',
            'price' => 'decimal:2',
        ];
    }
}