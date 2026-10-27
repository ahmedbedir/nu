<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoveragePolicy extends Model
{
    protected $fillable = ['region_id', 'service_code', 'minimum_verified_providers', 'is_active', 'activation_state', 'simulator_result'];
    protected function casts(): array { return ['is_active' => 'boolean', 'simulator_result' => 'array']; }
    public function region(): BelongsTo { return $this->belongsTo(Region::class); }
}