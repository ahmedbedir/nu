<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDispatch extends Model
{
    use HasPublicId;
    protected $fillable = ['user_id', 'kind', 'channel', 'state', 'locale', 'payload', 'provider_reference', 'sent_at', 'delivered_at'];
    protected function casts(): array { return ['payload' => 'array', 'sent_at' => 'datetime', 'delivered_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}