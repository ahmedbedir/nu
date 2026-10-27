<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicalHandover extends Model
{
    protected $fillable = ['visit_id', 'summary', 'procedures_done', 'to_professional_name'];
    protected function casts(): array { return ['procedures_done' => 'array']; }
    public function visit(): BelongsTo { return $this->belongsTo(Visit::class); }
}