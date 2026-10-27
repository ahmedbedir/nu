<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A documented clinical procedure on a visit. Corrections are appended, never overwritten in place. */
class VisitProcedure extends Model
{
    use HasPublicId;

    protected $fillable = [
        'visit_id', 'service_id', 'code', 'name_ar', 'name_en',
        'price', 'minutes', 'notes', 'source',
    ];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(VisitProcedureCorrection::class, 'procedure_id');
    }
}