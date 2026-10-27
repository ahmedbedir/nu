<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayoutBatch extends Model
{
    use HasPublicId;

    protected $fillable = ['period_start', 'period_end', 'status', 'total', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'approved_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayoutItem::class);
    }
}