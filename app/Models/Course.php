<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    protected $fillable = ['title', 'slug', 'description', 'category', 'track', 'certificate_fee', 'level', 'min_age', 'max_age', 'thumbnail', 'is_published', 'created_by'];

    protected function casts(): array
    {
        return [
            'completion_approved_at' => 'datetime',
            'is_published' => 'boolean',
            'min_age' => 'integer',
            'max_age' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // course_fee_payments has no foreign key (errno 150 on the live database).
        static::deleted(fn (Course $course) => CourseFeePayment::where('course_id', $course->id)->delete());
    }

    public function lessons()
    {
        return $this->hasMany(Lesson::class)->orderBy('order');
    }

    public function certificates()
    {
        return $this->hasMany(Certificate::class);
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

    // Certificate fee (owner, 25 Dec 2026): only Digital Skills courses (track
    // = skills) ask for it, before the final test. certificate_fee null = this
    // default, 0 = free. Quran courses never ask.
    public const DEFAULT_CERTIFICATE_FEE = 3000;
    public const FEE_REQUIRED_MESSAGE = 'Pay the one-time certificate fee first. Your final test opens once our team confirms it.';

    public function certificateFee(): int
    {
        if ($this->track !== 'skills') {
            return 0;
        }

        return (int) ($this->certificate_fee ?? (int) setting('certificate_fee_default', self::DEFAULT_CERTIFICATE_FEE));
    }

    public function feePaymentFor(User $user): ?CourseFeePayment
    {
        return CourseFeePayment::where('user_id', $user->id)->where('course_id', $this->id)->first();
    }

    /** not_required / unpaid / submitted / confirmed / rejected */
    public function certificateFeeStatusFor(User $user): string
    {
        if ($this->certificateFee() <= 0) {
            return 'not_required';
        }

        $status = $this->feePaymentFor($user)?->status;
        if ($status === null && $this->passedBeforeTheFee($user)) {
            return 'not_required';
        }

        return $status ?? 'unpaid';
    }

    // Students who passed the final test, or got the certificate, before the
    // fee came in (25 Dec 2026) are not asked for it afterwards. The test now
    // opens only after the fee, so a pass without a payment came before it.
    private function passedBeforeTheFee(User $user): bool
    {
        return Certificate::where('user_id', $user->id)->where('course_id', $this->id)->exists()
            || ($this->quiz && $this->quiz->isPassedBy($user));
    }

    public function isCertificateFeeClearedFor(User $user): bool
    {
        return in_array($this->certificateFeeStatusFor($user), ['not_required', 'confirmed'], true);
    }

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
