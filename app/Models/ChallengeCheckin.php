<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChallengeCheckin extends Model
{
    protected $fillable = ['challenge_participant_id', 'challenge_id', 'day', 'source'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(ChallengeParticipant::class, 'challenge_participant_id');
    }
}
