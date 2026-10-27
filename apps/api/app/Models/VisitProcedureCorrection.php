<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitProcedureCorrection extends Model
{
    protected $fillable = ['procedure_id', 'original_snapshot', 'corrected_notes', 'reason', 'actor_user_id'];
    public function procedure(): BelongsTo { return $this->belongsTo(VisitProcedure::class, 'procedure_id'); }
}