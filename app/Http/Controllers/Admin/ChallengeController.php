<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\ChallengeCheckin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

// Owner, 14 Dec 2026: Trends & Challenges were only ever added by seeders.
// Admin (or staff with challenges.*) now creates, edits, publishes and
// follows them from the panel.
class ChallengeController extends Controller
{
    public const CATEGORIES = [
        'trend' => 'Trend',
        'fajr' => 'Fajr',
        'namaz' => 'Namaz',
        'quran' => 'Quran',
        'zikr' => 'Zikr / Dua',
        'fasting' => 'Fasting',
        'charity' => 'Charity / Sadaqah',
        'family' => 'Family',
        'health' => 'Health',
        'other' => 'Other',
    ];

    public const WINDOW_TYPES = [
        'any' => 'Any time of the day',
        'fajr' => 'Fajr window (4:30 to 8:00 am)',
        'custom' => 'Custom time window',
    ];

    public function index()
    {
        $challenges = Challenge::withCount([
            'participants',
            'participants as completed_count' => fn ($q) => $q->whereNotNull('completed_at'),
            'checkins as today_count' => fn ($q) => $q->whereDate('day', Challenge::today()->toDateString()),
        ])->orderBy('sort_order')->orderByDesc('starts_on')->get();

        return view('admin.challenges.index', compact('challenges'));
    }

    public function create()
    {
        $challenge = new Challenge([
            'starts_on' => Challenge::today(),
            'target_days' => 40,
            'window_type' => 'any',
            'category' => 'trend',
            'sort_order' => (int) Challenge::max('sort_order') + 1,
        ]);

        return view('admin.challenges.form', $this->formData($challenge));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?: ($data['title_en'] ?: $data['title']));
        $data['cover_path'] = $request->hasFile('cover') ? $request->file('cover')->store('challenges', 'public') : null;
        if ($data['is_published']) {
            $data['published_at'] = now();
        }

        $challenge = Challenge::create($data);

        return redirect()->route('admin.challenges.show', $challenge)->with('status', 'Challenge created.'.($challenge->is_published ? ' It is live for members.' : ' It is a draft: publish it when ready.'));
    }

    public function show(Challenge $challenge)
    {
        $today = Challenge::today();

        $stats = [
            'joined' => $challenge->participants()->count(),
            'today' => $challenge->checkins()->whereDate('day', $today->toDateString())->count(),
            'completed' => $challenge->participants()->whereNotNull('completed_at')->count(),
            'on_streak' => $challenge->participants()->where('current_streak', '>', 0)
                ->whereDate('last_checkin_on', '>=', $today->copy()->subDay()->toDateString())->count(),
            'checkins' => $challenge->checkins()->count(),
        ];

        // Check-ins per day for the last 14 days, oldest first.
        $from = $today->copy()->subDays(13);
        $perDay = ChallengeCheckin::where('challenge_id', $challenge->id)
            ->whereDate('day', '>=', $from->toDateString())
            ->selectRaw('day, COUNT(*) as total')->groupBy('day')->pluck('total', 'day')
            ->mapWithKeys(fn ($total, $day) => [substr((string) $day, 0, 10) => (int) $total]);
        $daily = collect(range(0, 13))->map(function ($i) use ($from, $perDay) {
            $d = $from->copy()->addDays($i);

            return ['label' => $d->format('d M'), 'total' => $perDay->get($d->toDateString(), 0)];
        });

        $participants = $challenge->participants()->with('user:id,name,email')
            ->orderByDesc('days_done')->orderByDesc('current_streak')->orderBy('joined_at')
            ->paginate(50);

        return view('admin.challenges.show', compact('challenge', 'stats', 'daily', 'participants'));
    }

    public function edit(Challenge $challenge)
    {
        return view('admin.challenges.form', $this->formData($challenge));
    }

    public function update(Request $request, Challenge $challenge)
    {
        $data = $this->validated($request, $challenge);
        $data['slug'] = $data['slug'] ? $this->uniqueSlug($data['slug'], $challenge->id) : $challenge->slug;

        if ($request->hasFile('cover')) {
            $this->deleteCover($challenge);
            $data['cover_path'] = $request->file('cover')->store('challenges', 'public');
        } elseif ($request->boolean('remove_cover')) {
            $this->deleteCover($challenge);
            $data['cover_path'] = null;
        }
        if ($data['is_published'] && ! $challenge->published_at) {
            $data['published_at'] = now();
        }

        $challenge->update($data);
        $this->forgetCounters($challenge);

        return redirect()->route('admin.challenges.show', $challenge)->with('status', 'Challenge saved.');
    }

    public function toggle(Challenge $challenge)
    {
        $challenge->is_published = ! $challenge->is_published;
        if ($challenge->is_published && ! $challenge->published_at) {
            $challenge->published_at = now();
        }
        $challenge->save();

        return back()->with('status', $challenge->is_published ? 'Published: members can see and join it.' : 'Unpublished: hidden from members.');
    }

    public function destroy(Challenge $challenge)
    {
        // Members' ticks are their worship record: never wipe them by accident.
        if ($challenge->participants()->exists()) {
            return back()->with('error', 'This challenge has participants, so it cannot be deleted. Unpublish it instead.');
        }

        $this->deleteCover($challenge);
        $challenge->delete();

        return redirect()->route('admin.challenges.index')->with('status', 'Challenge deleted.');
    }

    private function formData(Challenge $challenge): array
    {
        return [
            'challenge' => $challenge,
            'categories' => self::CATEGORIES + ($challenge->category && ! isset(self::CATEGORIES[$challenge->category]) ? [$challenge->category => ucfirst($challenge->category)] : []),
            'windowTypes' => self::WINDOW_TYPES,
        ];
    }

    private function validated(Request $request, ?Challenge $challenge = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'title_en' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/', Rule::unique('challenges', 'slug')->ignore($challenge?->id)],
            'description' => ['nullable', 'string', 'max:5000'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'why_text' => ['nullable', 'string', 'max:2000'],
            'why_text_en' => ['nullable', 'string', 'max:2000'],
            'why_ref' => ['nullable', 'string', 'max:255'],
            'why_ref_en' => ['nullable', 'string', 'max:255'],
            'rules' => ['nullable', 'string', 'max:5000'],
            'rules_en' => ['nullable', 'string', 'max:5000'],
            'checkin_label' => ['nullable', 'string', 'max:255'],
            'checkin_label_en' => ['nullable', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:30', 'regex:/^[a-z0-9_-]+$/'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'target_days' => ['required', 'integer', 'min:1', 'max:1000'],
            'window_type' => ['required', Rule::in(array_keys(self::WINDOW_TYPES))],
            'window_start' => ['nullable', 'required_if:window_type,custom', 'date_format:H:i'],
            'window_end' => ['nullable', 'required_if:window_type,custom', 'date_format:H:i', 'after:window_start'],
            'whatsapp_group_url' => ['nullable', 'url', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cover' => ['nullable', 'image', 'max:4096'],
        ], [
            'slug.regex' => 'The link name may only use small English letters, numbers and dashes, e.g. ramadan-quran.',
            'window_start.required_if' => 'Give the start time of the check-in window.',
            'window_end.required_if' => 'Give the end time of the check-in window.',
            'window_end.after' => 'The window must end after it starts.',
            'ends_on.after_or_equal' => 'The end date cannot be before the start date.',
        ]);

        // The form always sends every field; one left empty means "clear it".
        $data += array_fill_keys([
            'title_en', 'slug', 'description', 'description_en', 'why_text', 'why_text_en', 'why_ref', 'why_ref_en',
            'rules', 'rules_en', 'checkin_label', 'checkin_label_en', 'ends_on', 'window_start', 'window_end',
            'whatsapp_group_url', 'sort_order',
        ], null);
        unset($data['cover']);
        $data['is_worship'] = $request->boolean('is_worship');
        $data['is_published'] = $request->boolean('is_published');
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        if ($data['window_type'] !== 'custom') {
            $data['window_start'] = null;
            $data['window_end'] = null;
        }

        return $data;
    }

    private function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'challenge';
        $slug = $base;
        $i = 2;
        while (Challenge::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    private function deleteCover(Challenge $challenge): void
    {
        // Seeded covers live in public/images and are not ours to delete.
        if ($challenge->cover_path && ! str_starts_with($challenge->cover_path, 'images/')) {
            Storage::disk('public')->delete($challenge->cover_path);
        }
    }

    private function forgetCounters(Challenge $challenge): void
    {
        Cache::forget("challenge:{$challenge->id}:counters:".Challenge::today()->toDateString());
    }
}
