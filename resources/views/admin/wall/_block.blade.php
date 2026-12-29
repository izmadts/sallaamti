{{-- Stop a member posting and commenting on the Wall (W1, 29 Dec 2026). --}}
<form method="POST" action="{{ route('admin.wall.members.block', $member) }}" class="flex gap-1">
    @csrf
    <select name="days" class="border-gray-300 rounded-lg text-xs py-1.5" aria-label="Block from the Wall">
        <option value="3">Block 3 days</option>
        <option value="7">Block 7 days</option>
        <option value="30">Block 30 days</option>
        <option value="365">Block 1 year</option>
        @if ($member->wall_blocked_until && $member->wall_blocked_until->isFuture())
            <option value="0">Allow again</option>
        @endif
    </select>
    <button class="bg-gray-800 hover:bg-gray-900 text-white text-xs font-semibold px-3 py-1.5 rounded-lg transition hover:-translate-y-0.5">⛔ Apply</button>
</form>
