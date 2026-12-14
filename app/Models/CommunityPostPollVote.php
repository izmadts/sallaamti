<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommunityPostPollVote extends Model
{
    protected $fillable = ['community_post_id', 'user_id', 'option_index'];

    // Production PDO returns uncast integer columns as strings.
    protected $casts = ['option_index' => 'integer', 'user_id' => 'integer', 'community_post_id' => 'integer'];

    public function post()
    {
        return $this->belongsTo(CommunityPost::class, 'community_post_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
