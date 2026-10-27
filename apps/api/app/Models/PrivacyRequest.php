<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrivacyRequest extends Model
{
    use HasPublicId;
    protected $fillable = ['user_id', 'type', 'state', 'description', 'assigned_to', 'resolution', 'resolved_at'];
    protected function casts(): array { return ['resolved_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}