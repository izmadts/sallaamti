<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One certificate fee per member per Digital Skills course (owner, 25 Dec 2026).
class CourseFeePayment extends Model
{
    protected $fillable = ['user_id', 'course_id', 'amount', 'payment_method', 'payment_reference', 'payment_screenshot', 'status', 'rejection_reason', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'amount' => 'integer'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
