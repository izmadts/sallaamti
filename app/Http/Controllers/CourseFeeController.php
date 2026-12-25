<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseFeePayment;
use App\Models\User;
use App\Notifications\NewCourseFeeSubmitted;
use App\Services\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Certificate fee for Digital Skills courses (owner, 25 Dec 2026: "Certificate
// fee rakho, sirf Digital courses ke liye"): pay once, an admin confirms the
// screenshot, then the final test and the certificate open. Same manual
// receipt flow as the Nikah fee; never auto-confirmed.
class CourseFeeController extends Controller
{
    public function show(Course $course)
    {
        $user = Auth::user();
        abort_unless($course->is_published, 404);
        abort_unless($course->isEnrolledBy($user), 403, 'Enroll in this course first.');

        if ($course->certificateFee() <= 0) {
            return redirect()->route('courses.show', $course);
        }

        $payment = $course->feePaymentFor($user);
        $accounts = static::accounts();

        return view('courses.certificate-fee', compact('course', 'payment', 'accounts'));
    }

    public function store(Request $request, Course $course)
    {
        $user = Auth::user();
        abort_unless($course->isEnrolledBy($user), 403, 'Enroll in this course first.');

        static::record($course, $user, $request);

        return redirect()->route('courses.certificate-fee', $course)
            ->with('status', __('db.Payment proof submitted! Our team will confirm it shortly.'));
    }

    /** Shared by the web form and the app (Api\V1\LearningController::submitCertificateFee). */
    public static function record(Course $course, User $user, Request $request): CourseFeePayment
    {
        abort_unless($course->certificateFee() > 0, 422, 'This course has no certificate fee.');

        $existing = $course->feePaymentFor($user);
        abort_if($existing && in_array($existing->status, ['submitted', 'confirmed'], true), 422,
            $existing?->status === 'confirmed' ? 'Your certificate fee is already confirmed.' : 'Your payment is already awaiting review.');

        $data = $request->validate([
            'payment_method' => ['required', 'in:jazzcash,easypaisa,bank_transfer'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'payment_screenshot' => ['required', 'image', 'max:4096'],
        ]);

        $payment = CourseFeePayment::updateOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            [
                'amount' => $course->certificateFee(),
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'payment_screenshot' => ImageOptimizer::store($request->file('payment_screenshot'), 'courses/fees', 'private'),
                'status' => 'submitted',
                'rejection_reason' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]
        );

        User::role('admin')->each(function ($admin) use ($payment) {
            try {
                $admin->notify(new NewCourseFeeSubmitted($payment->id));
            } catch (\Throwable $e) {
                \Log::error('NewCourseFeeSubmitted notification failed: '.$e->getMessage());
            }
        });

        return $payment;
    }

    /** The payment accounts from Admin > Settings (same as the Nikah fee page). */
    public static function accounts(): array
    {
        $out = [];
        if (setting('jazzcash_number')) {
            $out[] = ['method' => 'jazzcash', 'label' => 'JazzCash', 'number' => setting('jazzcash_number'), 'title' => setting('jazzcash_account_title')];
        }
        if (setting('easypaisa_number')) {
            $out[] = ['method' => 'easypaisa', 'label' => 'EasyPaisa', 'number' => setting('easypaisa_number'), 'title' => setting('easypaisa_account_title')];
        }
        if (setting('bank_name')) {
            $out[] = ['method' => 'bank_transfer', 'label' => setting('bank_name'), 'number' => setting('bank_account_number'), 'iban' => setting('bank_account_iban'), 'title' => setting('bank_account_title')];
        }

        return $out;
    }
}
