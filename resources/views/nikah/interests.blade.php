<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('db.My Interests') }}</h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-8">
            @include('nikah.partials.requirements-reminder')


            <div>

                <h3 class="font-semibold text-gray-700 mb-3">{{ __('db.Received Interests') }}</h3>
                {{-- Owner, 1 Jan 2027: two tabs, those who meet my requirements first. --}}
                @php
                    $me = auth()->user()->nikahProfile;
                    $reportedIds = \App\Models\NikahInterestReport::where('reporter_profile_id', $me->id)->pluck('interest_id')->all();
                    $failsOf = fn ($i) => $i->sender ? \App\Support\NikahRequirements::failsFor($i->sender, $me) : [];
                    $groups = $received->partition(fn ($i) => $failsOf($i) === []);
                @endphp
                <div x-data="{ tab: 'match' }">
                <div class="flex flex-wrap gap-2 mb-3">
                    <button type="button" @click="tab = 'match'" class="px-4 py-2 rounded-full text-sm font-semibold shadow-sm transition hover:-translate-y-0.5" :class="tab === 'match' ? 'text-white' : 'bg-white text-gray-700 border border-gray-200'" :style="tab === 'match' ? 'background:#0d6b6b' : ''">✅ {{ __('db.Meet my requirements') }} ({{ $groups[0]->count() }})</button>
                    <button type="button" @click="tab = 'other'" class="px-4 py-2 rounded-full text-sm font-semibold shadow-sm transition hover:-translate-y-0.5" :class="tab === 'other' ? 'text-white' : 'bg-white text-gray-700 border border-gray-200'" :style="tab === 'other' ? 'background:#b45309' : ''">📋 {{ __('db.Others') }} ({{ $groups[1]->count() }})</button>
                </div>
                @foreach (['match' => $groups[0], 'other' => $groups[1]] as $tabKey => $tabItems)
                <div class="space-y-3" x-show="tab === '{{ $tabKey }}'" @if ($tabKey !== 'match') x-cloak @endif>
                    @forelse ($tabItems as $interest)
                    <div class="bg-white rounded-lg shadow-sm p-4 flex flex-wrap justify-between items-center gap-3">
                        @if (!$interest->sender)
                        {{-- Found live (16 Nov 2026): the sender's NikahProfile can be deleted
                             (account deletion, admin cleanup) while this interest row survives —
                             sender()/receiver() are plain belongsTo with no cascade, so this is a
                             real, reachable state, not a theoretical one. Shown instead of crashing
                             the whole page on a null ->age access. --}}
                        <p class="text-gray-400 italic">{{ __('db.This profile is no longer available.') }}</p>
                        @else
                        <div class="flex flex-wrap items-center gap-4">
                            @if ($interest->status === 'accepted' && $interest->sender->photo)
                            <img src="{{ route('nikah.file', [$interest->sender, 'photo']) }}" alt="{{ __('db.:age yrs, :city', ['age' => $interest->sender->age, 'city' => $interest->sender->city]) }}" class="w-16 h-20 object-cover rounded-full">
                            @endif
                            <div>
                                <p class="font-medium">{{ $interest->sender->age }} yrs, {{ $interest->sender->city }}</p>
                                <p class="text-sm text-gray-500">{{ $interest->sender->profession }}</p>
                                @php $failed = $failsOf($interest); @endphp
                                @if ($failed)
                                <p class="text-xs mt-1 font-semibold" style="color:#b45309">⚠️ {{ __('db.Does not meet your requirements') }}: {{ implode(', ', \App\Support\NikahRequirements::labels($failed)) }}</p>
                                @endif
                                @if ($interest->status === 'accepted')
                                <p class="text-sm text-green-600 mt-1">
                                    {{ __('db.Guardian Contact: :contact (:name)', ['contact' => $interest->sender->guardian_contact, 'name' => $interest->sender->guardian_name]) }}
                                </p>
                                @endif
                                <a href="{{ route('nikah.profile.view', $interest->sender) }}" class="text-xs font-semibold mt-1 inline-block" style="color: var(--teal)">{{ __('db.View Full Profile') }} →</a>
                            </div>
                            <div>
                                @if ($interest->status === 'pending')
                                <form method="POST" action="{{ route('nikah.interest.accept', $interest) }}" class="inline"
                                    onsubmit="return confirm('{{ __('db.Accepting will share your guardian\'s contact details with this person. Please check their verification badges on their full profile first. Accept this interest?') }}')">
                                    @csrf
                                    <button class="bg-green-600 text-white text-sm px-3 py-1.5 rounded">{{ __('db.Accept') }}</button>
                                </form>
                                <form method="POST" action="{{ route('nikah.interest.decline', $interest) }}" class="inline">
                                    @csrf
                                    <button class="bg-gray-300 text-gray-700 text-sm px-3 py-1.5 rounded">{{ __('db.Decline') }}</button>
                                </form>
                                @if (! in_array($interest->id, $reportedIds))
                                <form method="POST" action="{{ route('nikah.interest.report', $interest) }}" class="inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(__('db.Report that this person does not meet your requirements? The interest will be declined.')) }})">
                                    @csrf
                                    <button class="text-white text-sm px-3 py-1.5 rounded hover:-translate-y-0.5 transition" style="background:#b45309">🚩 {{ __('db.Requirements not met') }}</button>
                                </form>
                                @endif
                                @else
                                <span class="text-xs px-2 py-1 rounded-full {{ $interest->status === 'accepted' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                                    {{ ucfirst($interest->status) }}
                                </span>
                                @endif
                            </div>
                            <div>
                                @if ($interest->status === 'accepted')
                                <a href="{{ route('nikah.messages.show', $interest) }}" class="text-sm text-blue-600 hover:underline">💬 {{ __('db.Messages') }}</a>
                                @endif
                            </div>
                        </div>
                        @endif
                    </div>
                    @empty
                    <p class="text-gray-500">{{ __('db.No interests received yet.') }}</p>
                    @endforelse
                </div>
                @endforeach
                </div>

                <div class="mt-8">
                    <div>
                        <h3 class="font-semibold text-gray-700 mb-3">{{ __('db.Sent Interests') }}</h3>
                        <div class="space-y-3">
                                    @forelse ($sent as $interest)
                                    <div class="bg-white rounded-lg shadow-sm p-4 flex flex-wrap justify-between items-center gap-3">
                                        @if (!$interest->receiver)
                                        <p class="text-gray-400 italic">{{ __('db.This profile is no longer available.') }}</p>
                                        @else
                                        <div class="flex flex-wrap items-center gap-4">
                                            @if ($interest->status === 'accepted' && $interest->receiver->photo)
                                            <img src="{{ route('nikah.file', [$interest->receiver, 'photo']) }}" alt="{{ __('db.:age yrs, :city', ['age' => $interest->receiver->age, 'city' => $interest->receiver->city]) }}" class="w-20 h-20 object-cover rounded-full">
                                            @endif
                                            <div>
                                                <p class="font-medium">{{ $interest->receiver->age }} yrs, {{ $interest->receiver->city }}</p>
                                                @if ($interest->status === 'accepted')
                                                <p class="text-sm text-green-600 mt-1">
                                                    {{ __('db.Guardian Contact: :contact (:name)', ['contact' => $interest->receiver->guardian_contact, 'name' => $interest->receiver->guardian_name]) }}
                                                </p>
                                                @endif
                                                <a href="{{ route('nikah.profile.view', $interest->receiver) }}" class="text-xs font-semibold mt-1 inline-block" style="color: var(--teal)">{{ __('db.View Full Profile') }} →</a>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs px-2 py-1 rounded-full {{ $interest->status === 'accepted' ? 'bg-green-100 text-green-800' : ($interest->status === 'declined' ? 'bg-red-100 text-red-800' : 'bg-yellow-100 text-yellow-800') }}">
                                                {{ ucfirst($interest->status) }}
                                            </span>
                                            @if ($interest->status === 'pending')
                                            <form method="POST" action="{{ route('nikah.interest.cancel', $interest) }}" class="inline"
                                                onsubmit="return confirm('{{ __('db.Cancel this interest request?') }}')">
                                                @csrf @method('DELETE')
                                                <button class="text-xs text-gray-500 hover:text-red-600 hover:underline">{{ __('db.Cancel') }}</button>
                                            </form>
                                            @endif
                                        </div>
                                        @endif
                                    </div>
                                    @empty
                                    <p class="text-gray-500">{{ __('db.No interests sent yet.') }}</p>
                                    @endforelse
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
    </div>
</x-app-layout>