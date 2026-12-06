<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2 text-sm">
                <a href="{{ route('admin.dashboard') }}" class="text-gray-400 hover:text-gray-600">Dashboard</a>
                <span class="text-gray-300">›</span>
                <span class="text-gray-700 font-semibold">Funds &amp; Expenses</span>
            </div>
            <a href="{{ route('transparency') }}" target="_blank" class="text-sm text-teal-700 underline">Open the public page</a>
        </div>
    </x-slot>

    <div class="max-w-6xl space-y-6">
        @if (session('status'))<div class="rounded-lg bg-green-50 text-green-800 px-4 py-3 text-sm">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="rounded-lg bg-red-50 text-red-700 px-4 py-3 text-sm">{{ $errors->first() }}</div>@endif

        <p class="text-sm text-gray-500">Each confirmed donation goes into the fund the donor chose. An expense is paid from that fund's donations in the order they were confirmed (first in, first used), and those donors get a notification. The public page shows fund totals and expenses with receipts; never a donor, and never the people helped. Do not upload photos with faces or names.</p>

        {{-- Fund totals --}}
        <div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3">
            @foreach ($totals as $t)
            <a href="{{ route('admin.transparency.index', ['fund' => $t['fund']->id]) }}" class="bg-white rounded-lg shadow-sm p-4 hover:bg-gray-50 {{ request('fund') == $t['fund']->id ? 'ring-2 ring-teal-600' : '' }} {{ $t['fund']->is_active ? '' : 'opacity-60' }}">
                <p class="font-semibold text-gray-800">{{ $t['fund']->name_en }}</p>
                <p class="text-xs text-gray-400" dir="rtl">{{ $t['fund']->name_ur }}</p>
                <p class="text-xs text-gray-500 mt-2">In: <b>Rs {{ number_format($t['received']) }}</b></p>
                <p class="text-xs text-gray-500">Spent: <b>Rs {{ number_format($t['spent']) }}</b></p>
                <p class="text-xs {{ $t['left'] < 0 ? 'text-red-600' : 'text-teal-700' }}">Left: <b>Rs {{ number_format($t['left']) }}</b></p>
            </a>
            @endforeach
        </div>

        {{-- Record an expense --}}
        <div class="bg-white rounded-lg shadow-sm p-6">
            <h3 class="font-semibold text-gray-800 mb-4">Record an expense</h3>
            <form method="POST" action="{{ route('admin.transparency.expenses.store') }}" enctype="multipart/form-data" class="grid sm:grid-cols-3 gap-4">
                @csrf
                <div>
                    <x-input-label value="Fund" />
                    <select name="fund_id" class="w-full mt-1 rounded-md border-gray-300" required>
                        @foreach ($funds as $f)<option value="{{ $f->id }}" @selected(old('fund_id', request('fund')) == $f->id)>{{ $f->name_en }}</option>@endforeach
                    </select>
                </div>
                <div><x-input-label value="Amount (Rs)" /><x-text-input type="number" step="1" min="1" name="amount" class="w-full mt-1" :value="old('amount')" required /></div>
                <div><x-input-label value="Date spent" /><x-text-input type="date" name="spent_on" class="w-full mt-1" :value="old('spent_on', now()->toDateString())" required /></div>
                <div class="sm:col-span-3 grid sm:grid-cols-2 gap-4">
                    <div><x-input-label value="What it was for (Urdu)" /><x-text-input name="title_ur" dir="rtl" class="w-full mt-1" :value="old('title_ur')" placeholder="مثلاً: 12 بچوں کی ماہانہ فیس" required /></div>
                    <div><x-input-label value="What it was for (English)" /><x-text-input name="title_en" class="w-full mt-1" :value="old('title_en')" placeholder="e.g. Monthly fees for 12 students" /></div>
                </div>
                <div><x-input-label value="Receipt or bill (photo)" /><input type="file" name="receipt" accept="image/*" required class="mt-1 text-sm"></div>
                <div><x-input-label value="Photo of the work (optional, no faces)" /><input type="file" name="work_photo" accept="image/*" class="mt-1 text-sm"></div>
                <div class="flex items-end"><x-primary-button>Save expense</x-primary-button></div>
            </form>
        </div>

        {{-- Expenses --}}
        <div class="bg-white rounded-lg shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-500 text-xs uppercase"><tr>
                    <th class="text-left px-4 py-2">Date</th><th class="text-left px-4 py-2">Fund</th><th class="text-left px-4 py-2">For</th>
                    <th class="text-right px-4 py-2">Amount</th><th class="text-right px-4 py-2">Paid by donations</th><th class="px-4 py-2">Receipt</th><th></th>
                </tr></thead>
                <tbody>
                @forelse ($expenses as $e)
                    <tr class="border-t">
                        <td class="px-4 py-2 whitespace-nowrap">{{ $e->spent_on->format('d M Y') }}</td>
                        <td class="px-4 py-2">{{ $e->fund?->name_en }}</td>
                        <td class="px-4 py-2">{{ $e->title_en ?: $e->title_ur }}<div class="text-xs text-gray-400" dir="rtl">{{ $e->title_en ? $e->title_ur : '' }}</div></td>
                        <td class="px-4 py-2 text-right">Rs {{ number_format($e->amount) }}</td>
                        @php($paid = (float) ($e->allocations_sum_amount ?? 0))
                        <td class="px-4 py-2 text-right {{ $paid + 0.01 < (float) $e->amount ? 'text-amber-600' : 'text-teal-700' }}">Rs {{ number_format($paid) }}</td>
                        <td class="px-4 py-2 text-center">
                            @if ($e->receiptUrl())<a href="{{ $e->receiptUrl() }}" target="_blank" class="text-teal-700 underline">Receipt</a>@endif
                            @if ($e->workPhotoUrl()) · <a href="{{ $e->workPhotoUrl() }}" target="_blank" class="text-teal-700 underline">Photo</a>@endif
                        </td>
                        <td class="px-4 py-2 text-right">
                            <form method="POST" action="{{ route('admin.transparency.expenses.destroy', $e) }}" onsubmit="return confirm('Remove this expense? The fund will be recalculated.')">@csrf @method('DELETE')
                                <button class="text-xs text-red-600 hover:underline">Remove</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-6 text-center text-gray-400">No expenses recorded yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $expenses->links() }}
        <p class="text-xs text-gray-400">"Paid by donations" in amber means the fund did not have enough confirmed donations yet; it fills in as new donations are confirmed.</p>

        {{-- Funds --}}
        <div class="bg-white rounded-lg shadow-sm p-6 space-y-4">
            <h3 class="font-semibold text-gray-800">Funds</h3>
            @foreach ($funds as $f)
            <form method="POST" action="{{ route('admin.transparency.funds.update', $f) }}" class="grid sm:grid-cols-5 gap-3 items-end border-b pb-3">
                @csrf @method('PATCH')
                <div><x-input-label value="Name (English)" /><x-text-input name="name_en" class="w-full mt-1" :value="$f->name_en" required /></div>
                <div><x-input-label value="Name (Urdu)" /><x-text-input name="name_ur" dir="rtl" class="w-full mt-1" :value="$f->name_ur" required /></div>
                <div><x-input-label value="About (English)" /><x-text-input name="description_en" class="w-full mt-1" :value="$f->description_en" /></div>
                <div><x-input-label value="About (Urdu)" /><x-text-input name="description_ur" dir="rtl" class="w-full mt-1" :value="$f->description_ur" /></div>
                <div class="flex items-center gap-3">
                    <label class="text-sm flex items-center gap-1"><input type="checkbox" name="is_active" value="1" @checked($f->is_active) class="rounded border-gray-300"> Open for donations</label>
                    <x-secondary-button type="submit">Save</x-secondary-button>
                </div>
            </form>
            @endforeach
            <form method="POST" action="{{ route('admin.transparency.funds.store') }}" class="grid sm:grid-cols-5 gap-3 items-end">
                @csrf
                <div><x-input-label value="New fund (English)" /><x-text-input name="name_en" class="w-full mt-1" required /></div>
                <div><x-input-label value="New fund (Urdu)" /><x-text-input name="name_ur" dir="rtl" class="w-full mt-1" required /></div>
                <div><x-input-label value="About (English)" /><x-text-input name="description_en" class="w-full mt-1" /></div>
                <div><x-input-label value="About (Urdu)" /><x-text-input name="description_ur" dir="rtl" class="w-full mt-1" /></div>
                <div><x-primary-button>Add fund</x-primary-button></div>
            </form>
        </div>
    </div>
</x-admin-layout>
