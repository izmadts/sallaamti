<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.dashboard') }}" class="text-gray-400 hover:text-gray-600">Dashboard</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">Engagement</span>
        </div>
    </x-slot>

    @php
        $pct = fn ($x) => ($x && $x['percent'] !== null) ? $x['percent'] . '%' : '–';
        $tiles = [
            ['Active today', $s['dau'], 'Opened the app or dashboard today'],
            ['Active, 7-day average', $s['dau_avg_7'], 'Average of the last 7 days'],
            ['Active this week', $s['wau'], 'Last 7 days'],
            ['Active this month', $s['mau'], 'Last 30 days'],
            ['Came back next day (D1)', $pct($s['retention']['d1']), 'Of ' . ($s['retention']['d1']['of'] ?? 0) . ' new members'],
            ['Came back on day 7 (D7)', $pct($s['retention']['d7']), 'Of ' . ($s['retention']['d7']['of'] ?? 0) . ' new members'],
            ['Came back on day 30 (D30)', $pct($s['retention']['d30']), 'Of ' . ($s['retention']['d30']['of'] ?? 0) . ' new members'],
            ['Wall posts a day', $s['posts_per_day'], 'Approved, last 7 days'],
            ['Comments per post', $s['comments_per_post'] ?? '–', 'Posts of the last 30 days'],
            ['Notifications opened', $pct($s['notification_open_rate']), 'Of ' . ($s['notification_open_rate']['of'] ?? 0) . ' in the last 30 days'],
            ['Finished all daily tasks', $pct($s['daily_tasks_rate']), ($s['daily_tasks_rate']['done'] ?? 0) . ' of ' . ($s['daily_tasks_rate']['of'] ?? 0) . ' active members yesterday'],
            ['Donors who gave again', ($s['repeat_donors']['again'] ?? 0) . ' / ' . ($s['repeat_donors']['this_month'] ?? 0), 'This month, who also gave last month'],
        ];
        $max = max(1, max($s['dau_week']));
    @endphp

    <div class="max-w-5xl space-y-6">
        <p class="text-sm text-gray-500">How the levels plan is doing. A member counts as active on a day they open the app or their website dashboard.</p>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            @foreach ($tiles as [$label, $value, $hint])
            <div class="bg-white rounded-lg shadow-sm p-4">
                <p class="text-xs text-gray-500">{{ $label }}</p>
                <p class="text-2xl font-bold text-gray-900 mt-1">{{ $value }}</p>
                <p class="text-xs text-gray-400 mt-1">{{ $hint }}</p>
            </div>
            @endforeach
        </div>

        <div class="bg-white rounded-lg shadow-sm p-5">
            <p class="font-semibold text-gray-800 mb-4">Active members, last 7 days</p>
            <div class="flex items-end gap-3 h-40">
                @foreach ($s['dau_week'] as $day => $n)
                <div class="flex-1 flex flex-col items-center justify-end h-full">
                    <span class="text-xs text-gray-600 mb-1">{{ $n }}</span>
                    <div class="w-full rounded-t" style="height: {{ max(2, round(100 * $n / $max)) }}%; background:#0D6B6B"></div>
                    <span class="text-xs text-gray-400 mt-1">{{ \Illuminate\Support\Carbon::parse($day)->format('D j') }}</span>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</x-admin-layout>
