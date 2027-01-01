<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Owner, 1 Jan 2027: a counselor's end-of-day report (App\Support\NcDailyReports).
class NcDailyReport extends Model
{
    protected $fillable = ['user_id', 'work_date', 'figures', 'note', 'submitted_at'];

    protected function casts(): array
    {
        return ['figures' => 'array', 'work_date' => 'date', 'submitted_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
