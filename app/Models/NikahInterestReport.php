<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Owner, 1 Jan 2027: "requirements not met" report on a received interest.
class NikahInterestReport extends Model
{
    protected $fillable = ['interest_id', 'reporter_profile_id', 'sender_profile_id', 'reason', 'failed', 'note'];

    protected function casts(): array
    {
        return ['failed' => 'array'];
    }

    public function interest()
    {
        return $this->belongsTo(NikahInterest::class, 'interest_id');
    }

    public function sender()
    {
        return $this->belongsTo(NikahProfile::class, 'sender_profile_id');
    }

    public function reporter()
    {
        return $this->belongsTo(NikahProfile::class, 'reporter_profile_id');
    }
}
