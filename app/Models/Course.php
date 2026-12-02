<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    protected $fillable = ['title', 'slug', 'description', 'category', 'track', 'level', 'min_age', 'max_age', 'thumbnail', 'is_published', 'created_by'];

    protected function casts(): array
    {
        return [
            'completion_approved_at' => 'datetime',
            'is_published' => 'boolean',
            'min_age' => 'integer',
            'max_age' => 'integer',
        ];
    }

    public function lessons()
    {
        return $this->hasMany(Lesson::class)->orderBy('order');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isEnrolledBy(User $user): bool
    {
        return $this->enrollments()->where('user_id', $user->id)->exists();
    }

    // Progress % for a given user
    public function progressFor(User $user): int
    {
        $totalLessons = $this->lessons()->count();
        if ($totalLessons === 0) return 0;

        $completed = LessonProgress::whereIn('lesson_id', $this->lessons()->pluck('id'))
            ->where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->count();

        return (int) round(($completed / $totalLessons) * 100);
    }

    public function completedLessonsCountFor(User $user): int
    {
        return LessonProgress::whereIn('lesson_id', $this->lessons()->pluck('id'))
            ->where('user_id', $user->id)
            ->whereNotNull('completed_at')
            ->count();
    }

    public function quiz()
    {
        return $this->hasOne(Quiz::class);
    }

    // Owner (2 Dec 2026): a course can be completed (final quiz, certificate)
    // only after an admin approved it as ready, and only if it has lessons.
    public function completionApprover()
    {
        return $this->belongsTo(User::class, 'completion_approved_by');
    }

    public function isCompletionOpen(): bool
    {
        return $this->completion_approved_at !== null && $this->lessons()->exists();
    }

    public const NOT_OPEN_MESSAGE = 'This course is still being prepared. You can complete it and request a certificate once our team approves it.';

    public function allLessonsCompletedAndPassedBy(User $user): bool
    {
        // An empty course used to count as "all lessons done".
        if (!$this->isCompletionOpen()) {
            return false;
        }

        foreach ($this->lessons as $lesson) {
            // Lesson itself must be marked complete
            if (!$lesson->isCompletedBy($user)) {
                return false;
            }

            // If the lesson has its own quiz, it must be passed
            if ($lesson->quiz && !$lesson->quiz->isPassedBy($user)) {
                return false;
            }
        }

        return true;
    }

    public function isCertificateEligibleFor(User $user): bool
    {
        // Must have completed all lessons + lesson quizzes
        if (!$this->allLessonsCompletedAndPassedBy($user)) {
            return false;
        }

        // If course has a final quiz, must have passed it
        if ($this->quiz && !$this->quiz->isPassedBy($user)) {
            return false;
        }

        return true;
    }
}
