<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutItem extends Model
{
    protected $fillable = ['payout_batch_id', 'professional_profile_id', 'gross', 'commission', 'adjustments', 'net', 'state'];
    protected function casts(): array { return ['gross' => 'decimal:2', 'commission' => 'decimal:2', 'adjustments' => 'decimal:2', 'net' => 'decimal:2']; }
    public function batch(): BelongsTo { return $this->belongsTo(PayoutBatch::class, 'payout_batch_id'); }
    public function professional(): BelongsTo { return $this->belongsTo(ProfessionalProfile::class, 'professional_profile_id'); }
}