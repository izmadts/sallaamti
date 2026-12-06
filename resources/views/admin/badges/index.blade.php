<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.dashboard') }}" class="text-gray-400 hover:text-gray-600">Dashboard</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">Badges</span>
        </div>
    </x-slot>

    <div class="max-w-5xl space-y-6">
        @if (session('status'))<div class="rounded-lg bg-green-50 text-green-800 px-4 py-3 text-sm">{{ session('status') }}</div>@endif

        <div class="bg-white rounded-lg shadow-sm p-6">
            <h3 class="font-semibold text-gray-800 mb-1">Give a badge</h3>
            <p class="text-xs text-gray-500 mb-4">Shown at the top of the member's profile, "from the Sallaamti administration". The member gets a notification, and a congratulations post goes on the Wall unless they turned automatic posts off.</p>
            <form method="POST" action="{{ route('admin.badges.store') }}" class="grid sm:grid-cols-2 gap-4" x-data="{ badge: '{{ old('badge', 'khadim') }}' }">
                @csrf
                <div>
                    <x-input-label value="Member email or ID" />
                    <x-text-input name="member" class="w-full mt-1" :value="old('member')" required />
                    <x-input-error :messages="$errors->get('member')" class="mt-1" />
                </div>
                <div>
                    <x-input-label value="Badge" />
                    <select name="badge" x-model="badge" class="w-full mt-1 rounded-md border-gray-300">
                        @foreach (\App\Services\Badges::ADMIN as $code => [$ur, $en])<option value="{{ $code }}">{{ $en }} · {{ $ur }}</option>@endforeach
                        <option value="custom">Other (type the name)</option>
                    </select>
                </div>
                <template x-if="badge === 'custom'">
                    <div class="sm:col-span-2 grid sm:grid-cols-2 gap-4">
                        <div><x-input-label value="Name in Urdu" /><x-text-input name="title_ur" class="w-full mt-1" dir="rtl" :value="old('title_ur')" /></div>
                        <div><x-input-label value="Name in English" /><x-text-input name="title_en" class="w-full mt-1" :value="old('title_en')" /></div>
                    </div>
                </template>
                <div class="sm:col-span-2">
                    <x-input-label value="Why (shown on the profile)" />
                    <textarea name="reason" rows="2" required class="w-full mt-1 rounded-md border-gray-300">{{ old('reason') }}</textarea>
                    <x-input-error :messages="$errors->get('reason')" class="mt-1" />
                </div>
                <div>
                    <x-input-label value="Date" />
                    <x-text-input type="date" name="awarded_on" class="w-full mt-1" :value="old('awarded_on', now()->toDateString())" required />
                </div>
                <div class="flex items-end"><x-primary-button>Give badge</x-primary-button></div>
            </form>
        </div>

        <div class="bg-white rounded-lg shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                    <th class="text-left px-4 py-2">Member</th><th class="text-left px-4 py-2">Badge</th><th class="text-left px-4 py-2">Why</th><th class="text-left px-4 py-2">Date</th><th></th>
                </tr></thead>
                <tbody>
                @forelse ($badges as $b)
                    <tr class="border-t">
                        <td class="px-4 py-2"><a href="{{ route('members.show', $b->user_id) }}" target="_blank" class="text-teal-700 hover:underline">{{ $b->member_name }}</a><div class="text-xs text-gray-400">{{ $b->member_email }}</div></td>
                        <td class="px-4 py-2">{{ $b->title_en }} <span class="text-gray-500" dir="rtl">· {{ $b->title_ur }}</span>
                            <div class="text-xs {{ $b->kind === 'donor' ? 'text-amber-600' : 'text-gray-400' }}">{{ $b->kind === 'donor' ? 'Donor badge (automatic)' : 'By ' . ($b->giver_name ?? 'admin') }}</div></td>
                        <td class="px-4 py-2 text-gray-600">{{ $b->reason }}</td>
                        <td class="px-4 py-2 text-gray-600 whitespace-nowrap">{{ substr($b->awarded_on, 0, 10) }}</td>
                        <td class="px-4 py-2 text-right">
                            @if ($b->kind === 'admin')
                            <form method="POST" action="{{ route('admin.badges.destroy', $b->id) }}" onsubmit="return confirm('Remove this badge?')">@csrf @method('DELETE')
                                <button class="text-xs text-red-600 hover:underline">Remove</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">No badges given yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $badges->links() }}
    </div>
</x-admin-layout>
