<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A post-visit rating. Published only after moderation (#55).
 * Experience fields are self-declared and never used to grant clinical permission.
 */
class Review extends Model
{
    use HasPublicId;

    protected $fillable = [
        'booking_id', 'visit_id', 'author_user_id', 'professional_profile_id', 'direction',
        'cleanliness', 'punctuality', 'professionalism', 'communication', 'overall',
        'comment', 'moderation_status', 'moderated_by', 'moderated_at',
    ];

    protected function casts(): array
    {
        return ['moderated_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(ProfessionalProfile::class, 'professional_profile_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function isPublished(): bool
    {
        return $this->moderation_status === 'approved';
    }
}