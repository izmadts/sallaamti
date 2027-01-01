<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NcDailySummary;
use App\Models\NcWorkProfile;
use App\Models\Setting;
use App\Models\User;
use App\Support\NcDaySummary;
use App\Support\NcWork;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

// Owner, 28 Dec 2026 (developer note, Hissa 1): Admin > NC Attendance.
// Each counselor's day (presence, active minutes, leads, calls, verified,
// attendance), the admin's attendance change with a reason, each NC's kind
// of work / shift / target, and the rules (Settings). Admin role only.
class NcAttendanceController extends Controller
{
    public function index(Request $request)
    {
        $date = $request->filled('date') && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date) ? $request->date : NcWork::today();
        $isToday = $date === NcWork::today();
        $tab = in_array($request->tab, NcWork::TYPES, true) ? $request->tab : 'all';

        $users = User::role(NcWork::ROLES)->where('is_active', true)->orderBy('name')->get();
        $profiles = NcWorkProfile::whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id');
        $stored = NcDailySummary::whereDate('date', $date)->whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id');
        // Owner, 1 Jan 2027: each counselor's end-of-day report.
        $reports = \App\Support\NcDailyReports::enabled()
            ? \App\Models\NcDailyReport::whereDate('work_date', $date)->whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id')
            : collect();

        $rows = $users->map(function (User $u) use ($profiles, $stored, $date, $isToday, $reports) {
            $p = $profiles[$u->id] ?? null;
            $summary = $stored[$u->id] ?? null;
            $figures = $isToday || ! $summary ? NcDaySummary::compute($u, $date, $p) : null;

            return [
                'user' => $u,
                'profile' => $p,
                'type' => NcWork::type($u, $p),
                'presence' => $p?->presence ?: 'offline',
                'summary' => $summary,
                'figures' => $figures ?? array_merge($summary->toArray(), ['target' => NcWork::target($p), 'late' => $summary->late]),
                'attendance' => $summary?->finalAttendance() ?? ($figures['attendance'] ?? null),
                'work_day' => NcWork::isWorkDay($p, $date),
                'report' => $reports[$u->id] ?? null,
            ];
        })->filter(fn ($r) => $tab === 'all' || $r['type'] === $tab)->values();

        $settings = collect(NcWork::DEFAULTS)->mapWithKeys(fn ($v, $k) => [$k => NcWork::setting($k)]);

        return view('admin.nc-attendance.index', compact('rows', 'date', 'isToday', 'tab', 'settings'));
    }

    public function override(Request $request, User $user)
    {
        abort_unless(NcWork::isCounselor($user), 404);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'attendance' => ['required', 'in:' . implode(',', NcDailySummary::ATTENDANCE)],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'Write why you are changing this attendance.',
        ]);
        $summary = NcDailySummary::where('user_id', $user->id)->whereDate('date', $data['date'])->first()
            ?? NcDaySummary::store($user, $data['date']);
        NcDaySummary::override($summary, $data['attendance'], $data['reason'], $request->user());

        return back()->with('status', "{$user->name}: attendance for {$data['date']} set to " . ucfirst($data['attendance']) . '.');
    }

    public function updateProfile(Request $request, User $user)
    {
        abort_unless(NcWork::isCounselor($user), 404);
        $data = $request->validate([
            'nc_type' => ['nullable', 'in:office,online'],
            'shift_start' => ['nullable', 'date_format:H:i'],
            'shift_end' => ['nullable', 'date_format:H:i', 'after:shift_start'],
            'work_days' => ['nullable', 'array'],
            'work_days.*' => ['integer', 'between:1,7'],
            'probation_started_at' => ['nullable', 'date'],
            'nc_status' => ['nullable', 'in:probation,permanent'],
            'daily_target' => ['nullable', 'integer', 'min:1', 'max:200'],
        ], [
            'shift_end.after' => 'The shift must end after it starts.',
        ]);
        $data['work_days'] = ! empty($data['work_days']) ? implode(',', collect($data['work_days'])->map(fn ($d) => (int) $d)->unique()->sort()->all()) : null;
        NcWork::profile($user)->update($data);
        NcDaySummary::forgetLive($user->id);

        return back()->with('status', "{$user->name}: work details saved.");
    }

    // An office NC outside the office today (a meeting, a visit): they may go
    // Online from anywhere until the end of this Pakistan day.
    public function allowOutside(User $user)
    {
        abort_unless(NcWork::isCounselor($user), 404);
        $until = Carbon::parse(NcWork::today(), NcWork::TZ)->endOfDay()->setTimezone(config('app.timezone'));
        NcWork::profile($user)->update(['geofence_exempt_until' => $until]);

        return back()->with('status', "{$user->name} may go Online from outside the office until midnight today.");
    }

    public function updateRules(Request $request)
    {
        $data = $request->validate([
            'nc_daily_target' => ['required', 'integer', 'min:1', 'max:200'],
            'nc_default_shift_start' => ['required', 'date_format:H:i'],
            'nc_default_shift_end' => ['required', 'date_format:H:i', 'after:nc_default_shift_start'],
            'nc_default_work_days' => ['required', 'array', 'min:1'],
            'nc_default_work_days.*' => ['integer', 'between:1,7'],
            'nc_auto_offline_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'nc_auto_offline_grace_minutes' => ['required', 'integer', 'min:1', 'max:60'],
            'nc_on_call_max_minutes' => ['required', 'integer', 'min:1', 'max:120'],
            'nc_full_minutes' => ['required', 'integer', 'min:1', 'max:900'],
            'nc_half_minutes' => ['required', 'integer', 'min:1', 'lt:nc_full_minutes'],
            'nc_full_min_leads' => ['required', 'integer', 'min:0', 'max:500'],
            'nc_late_grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'nc_activity_retention_days' => ['required', 'integer', 'min:7', 'max:365'],
            'nc_office_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:nc_office_lng'],
            'nc_office_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:nc_office_lat'],
            'nc_office_radius_m' => ['required', 'integer', 'min:20', 'max:5000'],
        ], [
            'nc_half_minutes.lt' => 'Half-day minutes must be less than full-day minutes.',
            'nc_default_shift_end.after' => 'The shift must end after it starts.',
        ]);
        $data['nc_default_work_days'] = implode(',', collect($data['nc_default_work_days'])->map(fn ($d) => (int) $d)->unique()->sort()->all());
        foreach ($data as $key => $value) {
            Setting::set($key, $value ?? '', 'nc_attendance');
        }

        return back()->with('status', 'NC attendance rules saved.');
    }
}
