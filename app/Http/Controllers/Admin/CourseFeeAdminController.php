<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseFeePayment;
use App\Notifications\CourseFeeDecided;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

// Admin review of Digital Skills certificate fee proofs (owner, 25 Dec 2026).
// admin.only, like Certificates and Courses.
class CourseFeeAdminController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'submitted');
        $payments = CourseFeePayment::with('user', 'course', 'reviewer')
            ->when(in_array($status, ['submitted', 'confirmed', 'rejected'], true), fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(30)
            ->withQueryString();
        $totalConfirmed = CourseFeePayment::where('status', 'confirmed')->sum('amount');

        return view('admin.course-fees.index', compact('payments', 'status', 'totalConfirmed'));
    }

    public function screenshot(CourseFeePayment $payment)
    {
        $path = $payment->payment_screenshot;
        abort_unless($path && Storage::disk('private')->exists($path), 404);

        return Storage::disk('private')->response($path);
    }

    public function confirm(CourseFeePayment $payment)
    {
        if ($payment->status !== 'submitted') {
            return back()->with('status', 'Already reviewed.');
        }
        $payment->update(['status' => 'confirmed', 'rejection_reason' => null, 'reviewed_by' => Auth::id(), 'reviewed_at' => now()]);
        $this->notifyStudent($payment, true);

        return back()->with('status', 'Certificate fee confirmed: the final test is open for '.$payment->user->name.'.');
    }

    public function reject(Request $request, CourseFeePayment $payment)
    {
        if ($payment->status !== 'submitted') {
            return back()->with('status', 'Already reviewed.');
        }
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:255']]);
        $payment->update(['status' => 'rejected', 'rejection_reason' => $data['rejection_reason'], 'reviewed_by' => Auth::id(), 'reviewed_at' => now()]);
        $this->notifyStudent($payment, false);

        return back()->with('status', 'Payment proof rejected.');
    }

    private function notifyStudent(CourseFeePayment $payment, bool $approved): void
    {
        try {
            $payment->user->notify(new CourseFeeDecided($payment->id, $approved));
        } catch (\Throwable $e) {
            \Log::error('CourseFeeDecided notification failed: '.$e->getMessage());
        }
    }
}
