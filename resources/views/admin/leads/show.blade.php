<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.leads.index') }}" class="text-gray-400 hover:text-gray-600">Leads</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">{{ $lead->name }}</span>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">

            {{-- Next/Previous (owner, 21 Nov 2026): walks whatever filtered/
                 sorted list the admin/lead-manager came from (status, search,
                 assigned_to, sort, etc. — carried in the query string), so
                 there's no need to go back to the list to open the next lead. --}}
            <div class="bg-white rounded-xl shadow-sm px-4 py-2.5 flex items-center justify-between">
                @if ($nav['prev_id'])
                <a href="{{ route('admin.leads.show', ['lead' => $nav['prev_id']] + request()->query()) }}"
                    class="text-sm font-semibold px-3 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50">← Previous</a>
                @else
                <span class="text-sm font-semibold px-3 py-1.5 rounded-lg border border-gray-200 text-gray-300">← Previous</span>
                @endif

                <span class="text-xs text-gray-400">
                    @if ($nav['position'])
                    Lead {{ $nav['position'] }} of {{ $nav['total'] }}
                    @endif
                </span>

                @if ($nav['next_id'])
                <a href="{{ route('admin.leads.show', ['lead' => $nav['next_id']] + request()->query()) }}"
                    class="text-sm font-semibold px-3 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50">Next →</a>
                @else
                <span class="text-sm font-semibold px-3 py-1.5 rounded-lg border border-gray-200 text-gray-300">Next →</span>
                @endif
            </div>

            {{-- Owner, 30 Dec 2026: who held or worked on this lead (App\Support\LeadHolders),
                 so an unassigned lead whose client paid later goes back to the right
                 counselor / CR and their commission is made. --}}
            @php
                $holders = \App\Support\LeadHolders::for($lead);
                $suggested = \App\Support\LeadHolders::suggested($holders);
                $receiptWaiting = $lead->nikahProfile?->payment_status === 'submitted';
            @endphp
            @if ($holders->isNotEmpty() || ! $lead->assigned_to)
            <div class="bg-white rounded-xl shadow-sm border-l-4 p-4 space-y-3" style="border-color:{{ ! $lead->assigned_to ? '#d97706' : '#0d9488' }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-bold text-gray-800">👥 Who worked on this lead</h3>
                    @if (! $lead->assigned_to)
                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold" style="background:#fef3c7;color:#92400e">Nobody has it now</span>
                    @endif
                </div>

                @if (! $lead->assigned_to && $suggested)
                <div class="rounded-lg p-3 flex flex-col sm:flex-row sm:items-center gap-3" style="background:{{ $receiptWaiting ? '#fff7ed' : '#f0fdfa' }}">
                    <p class="flex-1 text-sm text-gray-800">
                        @if ($receiptWaiting)
                        ⚠️ <strong>A fee receipt is waiting</strong> and nobody holds this lead. It was last with <strong>{{ $suggested['user']->name }}</strong>: give it back before you confirm the receipt, so the commission goes to them.
                        @else
                        It was last with <strong>{{ $suggested['user']->name }}</strong>{{ $suggested['is_cr'] ? ' (CR)' : '' }}.
                        @endif
                    </p>
                    <form method="POST" action="{{ route('admin.leads.assign-back', $lead) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Give this lead back to ' . $suggested['user']->name . '?') }})">
                        @csrf
                        <input type="hidden" name="counselor_id" value="{{ $suggested['user']->id }}">
                        <button class="px-4 py-2 rounded-lg text-white text-sm font-semibold shadow-sm hover:-translate-y-0.5 transition whitespace-nowrap" style="background:#0d9488">↩️ Give back to {{ $suggested['user']->name }}</button>
                    </form>
                </div>
                @endif

                @forelse ($holders as $h)
                <div class="rounded-lg border border-gray-100 p-3 flex flex-col sm:flex-row sm:items-center gap-2">
                    <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-gray-800">{{ $h['user']->name }}</span>
                            @if ($h['is_cr'])<span class="px-2 py-0.5 rounded-full text-xs font-semibold" style="background:#e0e7ff;color:#3730a3">CR</span>@endif
                            @if ($h['holds_now'])<span class="px-2 py-0.5 rounded-full text-xs font-semibold text-white" style="background:#059669">Has it now</span>@endif
                            @if ($h['created'])<span class="px-2 py-0.5 rounded-full text-xs font-semibold" style="background:#fef9c3;color:#854d0e">Added this lead</span>@endif
                            @if ($h['receipt'])<span class="px-2 py-0.5 rounded-full text-xs font-semibold" style="background:#ffedd5;color:#9a3412">Uploaded the receipt</span>@endif
                            @if (! $h['user']->is_active)<span class="px-2 py-0.5 rounded-full text-xs font-semibold" style="background:#fee2e2;color:#991b1b">Inactive</span>@endif
                        </div>
                        <div class="text-xs text-gray-500 mt-1 space-x-2">
                            @foreach ($h['periods'] as [$from, $to])
                            <span>🗂 Held {{ $from ? $from->format('d M Y') : 'from the start' }} → {{ $to ? $to->format('d M Y') : 'now' }}</span>
                            @endforeach
                            @if ($h['contacts'])<span>📞 {{ $h['contacts'] }} call / WhatsApp</span>@endif
                            @if ($h['notes'])<span>📝 {{ $h['notes'] }} other actions</span>@endif
                            @if ($h['last_at'])<span>· last {{ $h['last_at']->format('d M Y, h:i A') }}</span>@endif
                        </div>
                    </div>
                    @if (! $h['holds_now'] && $h['user']->is_active && (! $suggested || $suggested['user']->id !== $h['user']->id || $lead->assigned_to))
                    <form method="POST" action="{{ route('admin.leads.assign-back', $lead) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Give this lead to ' . $h['user']->name . '?') }})">
                        @csrf
                        <input type="hidden" name="counselor_id" value="{{ $h['user']->id }}">
                        <button class="px-3 py-1.5 rounded-lg text-white text-xs font-semibold shadow-sm hover:-translate-y-0.5 transition" style="background:#0d6b6b">↩️ Give to {{ $h['user']->name }}</button>
                    </form>
                    @endif
                </div>
                @empty
                <p class="text-sm text-gray-500">No counselor or CR has held or worked on this lead yet (for example, the member made their own profile). Pick someone under <strong>Assigned To</strong> below.</p>
                @endforelse
            </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                {{-- Lead details + editable status/package --}}
                <div class="lg:col-span-2 bg-white rounded-xl shadow-sm p-6">
                    <div class="flex justify-between items-start mb-4">
                        <div>
                            <h2 class="text-xl font-bold text-gray-800">{{ $lead->name }}</h2>
                            <p class="text-sm text-gray-500">@if ($lead->phone)<x-phone-actions :phone="$lead->phone" :lead="$lead" />@else — no phone — @endif · {{ $lead->email ?: '— no email —' }}</p>
                            <x-lead-close-status :lead="$lead" :full="true" />
                            @if ($lead->latestCloseRequest?->state === 'pending')
                            <a href="{{ route('admin.leads.close-requests.index') }}" class="inline-block mt-1 text-xs font-semibold hover:underline" style="color:#d97706">Review close requests →</a>
                            @endif
                        </div>
                        @if ($lead->isConverted() && $lead->nikahProfile)
                        {{-- The profile card below has "Full profile" --}}
                        @elseif ($lead->isConverted())
                        <a href="{{ route('admin.nikah.show', $lead->nikah_profile_id) }}" class="text-sm font-semibold px-3 py-1.5 rounded-lg text-white hover:opacity-90" style="background: #0d6b6b">View Nikah Profile →</a>
                        @else
                        <form method="POST" action="{{ route('admin.leads.convert', $lead) }}">
                            @csrf
                            <button class="text-sm font-semibold px-3 py-1.5 rounded-lg text-white hover:opacity-90" style="background: #be185d"
                                onclick="return confirm({{ \Illuminate\Support\Js::from('Start registering ' . ($lead->name) . ' as a real Sallaamti account? You\'ll continue in the walk-in wizard with their details pre-filled.') }})">
                                Convert to Client →
                            </button>
                        </form>
                        @endif
                    </div>

                    @if ($lead->isConverted() && $lead->nikahProfile)
                        <x-admin-profile-summary :profile="$lead->nikahProfile" class="mb-4" />
                    @endif

                    @if (!$lead->isConverted() && $profileSuggestions->isNotEmpty())
                    {{-- Found automatically: profiles with this lead's phone/email (owner, 26 Dec 2026) --}}
                    <div class="mb-3 p-3 bg-teal-50 border border-teal-200 rounded-lg">
                        <p class="text-sm font-semibold text-teal-900 mb-2">🔎 {{ $profileSuggestions->count() === 1 ? 'This profile looks like theirs' : 'These profiles look like theirs' }}</p>
                        <div class="space-y-2">
                            @foreach ($profileSuggestions as $sg)
                                @php $sp = $sg['profile']; @endphp
                                <div class="flex flex-wrap items-center justify-between gap-2 bg-white rounded-lg p-2">
                                    <div class="text-sm min-w-0">
                                        <a href="{{ route('admin.nikah.show', $sp) }}" target="_blank" class="font-semibold text-gray-800 hover:underline">#{{ $sp->id }} · {{ $sp->user?->name ?? '—' }}</a>
                                        <span class="text-xs text-gray-500">{{ $sp->age ? $sp->age . ' yrs · ' : '' }}{{ $sp->city }} · {{ ucfirst((string) $sp->verification_status) }}</span>
                                        <span class="ml-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-teal-100 text-teal-800">{{ $sg['why'] }}</span>
                                        @if ($sg['linked_lead_id'])
                                            <a href="{{ route('admin.leads.show', $sg['linked_lead_id']) }}" class="ml-1 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">already on lead L{{ $sg['linked_lead_id'] }}</a>
                                        @endif
                                    </div>
                                    <form method="POST" action="{{ route('admin.leads.link-profile', $lead) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Link profile #' . $sp->id . ' to this lead?' . ($sg['linked_lead_id'] ? ' It will leave lead L' . $sg['linked_lead_id'] . '.' : '')) }})">
                                        @csrf
                                        <input type="hidden" name="nikah_profile_id" value="{{ $sp->id }}">
                                        <button class="text-xs font-semibold text-white bg-teal-700 hover:bg-teal-800 px-3 py-1.5 rounded-lg">🔗 Link this profile</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @endif

                    @if (!$lead->isConverted())
                    <div class="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-800">
                        {{ $profileSuggestions->isNotEmpty() ? 'Not the right one? Type another profile ID:' : 'Not registered yet, and no profile with this phone/email was found. Already have a profile for them (started separately)?' }}
                        <form method="POST" action="{{ route('admin.leads.link-profile', $lead) }}" class="inline-flex items-center gap-2 mt-1">
                            @csrf
                            <input type="number" name="nikah_profile_id" placeholder="Profile ID" class="border-gray-300 rounded text-xs w-24 py-1" required>
                            <button class="text-xs bg-amber-600 text-white px-2 py-1 rounded">Link it</button>
                        </form>
                    </div>
                    @endif

                    <x-duplicate-lead />

                    <form method="POST" action="{{ route('admin.leads.update', $lead) }}" class="space-y-4" x-data="{ status: @js(old('status', $lead->status)), current: @js($lead->status), closing: @js(\App\Models\Lead::NO_FOLLOW_UP_STATUSES), closeStatuses: @js(\App\Support\LeadGuard::CLOSING_STATUSES) }">
                        @csrf
                        @method('PUT')
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="name" value="Name" />
                                <x-text-input id="name" name="name" type="text" class="w-full mt-1" :value="$lead->name" required />
                            </div>
                            <div>
                                <x-input-label for="status" value="Status" />
                                <select id="status" name="status" required x-model="status" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                    {{-- Audit L8 (25 Dec 2026): system statuses can't contradict the profile.
                                         "Verified" only once the profile is verified; Account / Payment Pending only with a profile. --}}
                                    @php
                                        $profileOk = (bool) $lead->nikah_profile_id;
                                        $verifiedOk = (bool) $lead->nikahProfile?->canInteract();
                                    @endphp
                                    @foreach (\App\Models\Lead::statusOptions() as $value => $label)
                                    @php
                                        $blocked = $lead->status !== $value && (
                                            ($value === 'verified' && ! $verifiedOk) ||
                                            (in_array($value, ['account_registered', 'pending_payment'], true) && ! $profileOk && ! auth()->user()->hasRole('admin'))
                                        );
                                        $auto = \App\Models\Lead::STATUSES[$value]['auto'] ?? false;
                                    @endphp
                                    <option value="{{ $value }}" {{ $lead->status === $value ? 'selected' : '' }} @disabled($blocked)>{{ $label }}{{ $auto ? ' (auto)' : '' }}{{ $blocked ? ' (profile not ready)' : '' }}</option>
                                    @endforeach
                                </select>
                                <x-input-error :messages="$errors->get('status')" class="mt-1" />
                            </div>
                        </div>
                        @php $closeNeedsApproval = !\App\Support\LeadGuard::trusted($lead); @endphp
                        <div x-show="closeStatuses.includes(status) && status !== current" x-cloak class="rounded-lg p-3 bg-amber-50 text-amber-800 text-sm space-y-1">
                            <p class="font-semibold">{{ $closeNeedsApproval ? '🔒 This is your own lead: closing it goes to the admin for approval. Write why (at least 10 letters).' : 'Reason for closing (optional, saved on the timeline)' }}</p>
                            <x-close-reason-picks />
                            <textarea x-ref="reason" name="close_reason" rows="2" maxlength="1000" class="border-gray-300 rounded-md shadow-sm w-full text-gray-800">{{ old('close_reason') }}</textarea>
                            <x-input-error :messages="$errors->get('close_reason')" class="mt-1" />
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="phone" value="Phone / WhatsApp" />
                                <x-text-input id="phone" name="phone" type="text" class="w-full mt-1" :value="$lead->phone" />
                            </div>
                            <div>
                                <x-input-label for="email" value="Email" />
                                <x-text-input id="email" name="email" type="email" class="w-full mt-1" :value="$lead->email" />
                            </div>
                        </div>
                        <x-lead-city-field :value="$lead->city" />
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <x-input-label for="gender" value="Gender" />
                                <select id="gender" name="gender" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                    <option value="">Unknown</option>
                                    <option value="male" {{ $lead->gender === 'male' ? 'selected' : '' }}>Male</option>
                                    <option value="female" {{ $lead->gender === 'female' ? 'selected' : '' }}>Female</option>
                                </select>
                            </div>
                            <div>
                                <x-input-label for="interest" value="Lead for" />
                                <select id="interest" name="interest" required class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                    @foreach (\App\Models\Lead::INTERESTS as $value => $i)
                                    <option value="{{ $value }}" {{ ($lead->interest ?? 'nikah') === $value ? 'selected' : '' }}>{{ $i[0] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label for="source" value="Source" />
                                <select id="source" name="source" required class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                    @foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'whatsapp' => 'WhatsApp', 'website' => 'Website', 'phone' => 'Phone', 'referral' => 'Referral', 'manual' => 'Manual', 'other' => 'Other'] as $value => $label)
                                    <option value="{{ $value }}" {{ $lead->source === $value ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label for="assigned_to" value="Assigned To" />
                                @if ($lockedToCreator)
                                <div class="border border-gray-200 bg-gray-50 rounded-md shadow-sm w-full mt-1 px-3 py-2 text-sm text-gray-700">
                                    {{ $lead->createdBy?->name ?? 'Unknown' }}
                                </div>
                                <p class="text-xs text-gray-400 mt-1">Locked — this lead was created by this counselor, so it can't be reassigned to anyone else.</p>
                                @else
                                <select id="assigned_to" name="assigned_to" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                    <option value="">Unassigned</option>
                                    @foreach ($matchmakers as $mm)
                                    <option value="{{ $mm->id }}" {{ (int) $lead->assigned_to === (int) $mm->id ? 'selected' : '' }}>{{ $mm->name }}</option>
                                    @endforeach
                                </select>
                                @endif
                            </div>
                        </div>
                        <div>
                            <x-input-label for="meta_lead_id" value="Meta Lead ID (Facebook form leads only)" />
                            <x-text-input id="meta_lead_id" name="meta_lead_id" type="text" inputmode="numeric" class="w-full mt-1" :value="old('meta_lead_id', $lead->meta_lead_id)" placeholder="e.g. 1234567890123456" />
                            @if (!empty($lead->meta_crm_sent))
                            <p class="text-xs text-emerald-700 mt-1">Sent to Meta: {{ implode(', ', array_keys($lead->meta_crm_sent)) }}</p>
                            @endif
                            <x-input-error :messages="$errors->get('meta_lead_id')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="next_follow_up_at" value="Next Follow-up (required when status is Follow-up)" />
                            {{-- Owner, 24 Dec 2026: a closed lead has no next call; the date is cleared on save. --}}
                            <div x-show="!closing.includes(status)">
                                <x-text-input id="next_follow_up_at" name="next_follow_up_at" type="date" class="w-full mt-1" :value="old('next_follow_up_at', $lead->next_follow_up_at?->toDateString())" x-bind:disabled="closing.includes(status)" />
                            </div>
                            <p x-show="closing.includes(status)" x-cloak class="text-sm text-gray-500 mt-1">✅ No next call for this status. The follow-up date is removed and the lead leaves "Calls Due Today".</p>
                            <x-input-error :messages="$errors->get('next_follow_up_at')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="notes" value="Notes" />
                            <textarea id="notes" name="notes" rows="3" class="border-gray-300 rounded-md shadow-sm w-full mt-1">{{ $lead->notes }}</textarea>
                        </div>

                        <div class="pt-3 border-t border-gray-100">
                            <p class="text-xs font-semibold text-gray-500 uppercase mb-2">Matchmaking Package</p>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                                <div class="col-span-2">
                                    <x-input-label for="nikah_package_id" value="Package" />
                                    <select id="nikah_package_id" name="nikah_package_id" class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                                        <option value="">None</option>
                                        @foreach ($packages as $p)
                                        <option value="{{ $p->id }}" {{ $lead->nikah_package_id === $p->id ? 'selected' : '' }}>{{ $loop->iteration }}. {{ $p->name }} (Rs. {{ number_format($p->price) }}{{ $p->duration_days ? ' / ' . $p->duration_days . 'd' : '' }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="package_price" value="Price (Rs.)" />
                                    <x-text-input id="package_price" name="package_price" type="number" step="0.01" class="w-full mt-1" :value="$lead->package_price" placeholder="Defaults to package price" />
                                </div>
                                <div>
                                    <x-input-label for="package_started_at" value="Started" />
                                    <x-text-input id="package_started_at" name="package_started_at" type="date" class="w-full mt-1" :value="$lead->package_started_at?->toDateString()" placeholder="Defaults to today" />
                                </div>
                            </div>
                            @if ($lead->nikah_package_id)
                            <p class="text-xs text-gray-500 mt-2">
                                Expires: {{ $lead->package_expires_at?->format('d M Y') ?? 'Never (one-time package)' }}
                                @if ($lead->packageExpired()) <span class="text-red-600 font-semibold">— expired</span> @endif
                                @if ($lead->nikahPackage?->proposal_limit)
                                · {{ $lead->remainingProposalAllowance() }} of {{ $lead->nikahPackage->proposal_limit }} proposals remaining
                                @endif
                            </p>
                            @endif
                        </div>

                        <div class="flex justify-end pt-2">
                            <x-primary-button>Save Changes</x-primary-button>
                        </div>
                    </form>
                </div>

                {{-- Side info (sticky on desktop; audit L7/L9: last activity beside the form) --}}
                <div class="space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <div class="bg-white rounded-xl shadow-sm p-4 text-sm text-gray-500">
                        <p>Added {{ $lead->created_at->format('d M Y, g:i a') }} by {{ $lead->createdBy?->name ?? '—' }}</p>
                        <p class="mt-1">Lead for: <span class="text-xs font-semibold px-2 py-0.5 rounded-full" style="{{ \App\Models\Lead::interestStyle($lead->interest) }}">{{ \App\Models\Lead::interestLabel($lead->interest) }}</span></p>
                        <p class="mt-1">Created in: {{ \App\Models\Lead::originLabel($lead->origin) ?? 'Not recorded' }} · Source: {{ ucfirst($lead->source ?? '—') }}</p>
                        <p class="mt-1">Looking for: {{ $lead->looking_for ? str_replace('_', ' ', $lead->looking_for) : 'Unknown' }}</p>
                    </div>
                    <div class="bg-white rounded-xl shadow-sm p-4">
                        <div class="flex justify-between items-center mb-2">
                            <p class="font-semibold text-gray-700 text-sm">🕓 Recent activity</p>
                            @if ($lead->timelineEvents->count() > 5)<a href="#timeline" class="text-xs text-teal-700 hover:underline">All {{ $lead->timelineEvents->count() }} ↓</a>@endif
                        </div>
                        @forelse ($lead->timelineEvents->take(5) as $event)
                            <div class="py-1.5 border-b last:border-0">
                                <p class="text-xs text-gray-800">{{ \Illuminate\Support\Str::limit($event->description, 110) }}</p>
                                <p class="text-[11px] text-gray-400">{{ $event->created_at->diffForHumans() }}{{ $event->matchmaker ? ' · ' . $event->matchmaker->name : '' }}</p>
                            </div>
                        @empty
                            <p class="text-xs text-gray-400">No activity yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            {{-- Package payment awaiting review — client submitted this themselves (self-service package selection, if they hired a counselor through the app) or the counselor submitted it on their behalf; confirming is what actually activates the package and fires commission. --}}
            @if ($lead->package_payment_status === 'submitted')
            <div class="bg-white rounded-xl shadow-sm p-6" style="border-left: 4px solid #b8962e">
                <h3 class="font-semibold text-gray-700 mb-3 border-b pb-2">⏳ Package Payment Awaiting Review</h3>
                <div class="grid sm:grid-cols-2 gap-4">
                    <div class="text-sm space-y-1">
                        <p><span class="text-gray-500">Package:</span> <strong>{{ $lead->pendingPackage?->name }}</strong> (Rs. {{ number_format($lead->pendingPackage?->price ?? 0) }})</p>
                        <p><span class="text-gray-500">Method:</span> {{ ucfirst(str_replace('_', ' ', $lead->package_payment_method)) }}</p>
                        @if ($lead->package_payment_reference)
                        <p><span class="text-gray-500">Reference:</span> {{ $lead->package_payment_reference }}</p>
                        @endif
                        @if ($lead->package_payment_screenshot)
                        <a href="{{ route('admin.leads.file', [$lead, 'package_payment_screenshot']) }}" target="_blank" class="inline-block text-sm font-semibold mt-1" style="color: #0d6b6b">📎 View Payment Screenshot →</a>
                        @endif
                    </div>
                    <div class="flex flex-col gap-2 justify-center">
                        <form method="POST" action="{{ route('admin.leads.package-payment.confirm', $lead) }}" onsubmit="return confirm('Confirm this package payment? The package will activate and commission will fire immediately.')">
                            @csrf
                            <button class="w-full text-white text-sm font-semibold px-4 py-2.5 rounded-lg hover:opacity-90" style="background: #16a34a">✅ Confirm — Activate Package</button>
                        </form>
                        <form method="POST" action="{{ route('admin.leads.package-payment.reject', $lead) }}" onsubmit="return confirm('Reject this package payment?')" class="flex gap-2">
                            @csrf
                            <input type="text" name="reason" required placeholder="Reason for rejection" class="border-gray-300 rounded-lg text-sm flex-1">
                            <button class="text-sm font-semibold px-4 py-2.5 rounded-lg border border-red-300 text-red-600 hover:bg-red-50">❌ Reject</button>
                        </form>
                    </div>
                </div>
            </div>
            @endif

            {{-- Confirmed package payment — lets admin undo a mistaken Confirm click. Deliberately a collapsed <details>, not a prominent button, since this is a rare correction, not a normal next step. --}}
            @if ($lead->package_payment_status === 'confirmed')
            <div class="bg-white rounded-xl shadow-sm p-4" style="border-left: 4px solid #16a34a">
                <details>
                    <summary class="text-xs text-red-600 hover:underline cursor-pointer">↩️ Package payment confirmed by mistake? Undo it</summary>
                    <form method="POST" action="{{ route('admin.leads.package-payment.reject', $lead) }}" class="mt-2 flex gap-2"
                        onsubmit="return confirm('Undo this package payment confirmation? The package will be deactivated and any commission already recorded for it will be voided.')">
                        @csrf
                        <input type="text" name="reason" required placeholder="Reason (e.g. confirmed by mistake)" class="border-gray-300 rounded-lg text-sm flex-1">
                        <button class="text-sm font-semibold px-4 py-2 rounded-lg border border-red-300 text-red-600 hover:bg-red-50 whitespace-nowrap">Undo Confirmation</button>
                    </form>
                </details>
            </div>
            @endif

            {{-- Rejected package payment — the review card above only shows while status is 'submitted', so a rejection otherwise vanishes from this page entirely except a buried timeline line. This keeps it visible until the client resubmits (package_payment_status flips back to 'submitted') or a new package activates. --}}
            @if ($lead->package_payment_status === 'rejected')
            <div class="bg-white rounded-xl shadow-sm p-6" style="border-left: 4px solid #dc2626">
                <h3 class="font-semibold text-gray-700 mb-2 border-b pb-2">❌ Package Payment Rejected</h3>
                <p class="text-sm text-gray-600"><span class="text-gray-500">Package:</span> {{ $lead->pendingPackage?->name }}</p>
                <p class="text-sm text-gray-600 mt-1"><span class="text-gray-500">Reason:</span> {{ $lead->package_payment_rejection_reason }}</p>
                <p class="text-xs text-gray-400 mt-2">Waiting on the client to resubmit from their own progress link — nothing for admin to do until they do.</p>
            </div>
            @endif

            {{-- Consent — mirrors what the client's own progress link already shows them; without this, admin had no visibility into consent at all. --}}
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h3 class="font-semibold text-gray-700 mb-3 border-b pb-2">✅ Consent ({{ $lead->consents->count() }})</h3>

                @if ($lead->consentRequests->where('status', 'pending')->isNotEmpty())
                <div class="space-y-1.5 mb-3">
                    @foreach ($lead->consentRequests->where('status', 'pending') as $req)
                    <div class="text-xs bg-blue-50 text-blue-800 rounded-lg px-3 py-2">
                        ⏳ Waiting on {{ $lead->name }} to confirm: <strong>{{ explode(' — ', \App\Models\MatchmakingConsent::TYPES[$req->consent_type])[0] }}</strong>
                        <span class="text-blue-500"> · requested by {{ $req->requestedBy?->name ?? '—' }}, {{ $req->requested_at->diffForHumans() }}</span>
                    </div>
                    @endforeach
                </div>
                @endif

                @forelse ($lead->consents as $consent)
                <div class="flex items-center justify-between text-sm border-b last:border-0 py-2">
                    <div>
                        <p class="font-medium text-gray-800">{{ explode(' — ', \App\Models\MatchmakingConsent::TYPES[$consent->consent_type] ?? $consent->consent_type)[0] }}</p>
                        <p class="text-xs text-gray-400">
                            {{ ucfirst($consent->method ?? 'unknown') }} · recorded by {{ $consent->recordedBy?->name ?? '—' }}, {{ $consent->granted_at?->format('d M Y') }}
                            @if ($consent->revoked_at)
                            · revoked by {{ $consent->revokedBy?->name ?? '—' }}, {{ $consent->revoked_at->format('d M Y') }}
                            @endif
                        </p>
                    </div>
                    <span class="text-xs px-2 py-0.5 rounded-full {{ $consent->revoked_at ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-800' }}">
                        {{ $consent->revoked_at ? 'Revoked' : 'Active' }}
                    </span>
                </div>
                @empty
                @if ($lead->consentRequests->where('status', 'pending')->isEmpty())
                <p class="text-sm text-gray-400">No consent on file yet.</p>
                @endif
                @endforelse
            </div>

            {{-- Proposal Batches — candidates the matchmaker has proposed and how the client responded (or hasn't yet). Previously invisible to admin entirely. --}}
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h3 class="font-semibold text-gray-700 mb-3 border-b pb-2">💌 Proposal Batches ({{ $lead->proposalBatches->count() }})</h3>

                @forelse ($lead->proposalBatches as $batch)
                <div class="mb-3 last:mb-0 border border-gray-100 rounded-lg overflow-hidden">
                    <div class="flex justify-between items-center px-3 py-2 bg-gray-50 text-xs font-semibold text-gray-600">
                        <span>Batch #{{ $batch->batch_number }} @if($batch->sent_at) — sent {{ $batch->sent_at->format('d M Y') }} @endif</span>
                        <span class="px-2 py-0.5 rounded-full
                            {{ match($batch->status) {
                                'draft' => 'bg-gray-100 text-gray-600',
                                'ready' => 'bg-blue-100 text-blue-800',
                                'sent' => 'bg-amber-100 text-amber-800',
                                'partially_responded' => 'bg-purple-100 text-purple-800',
                                'completed' => 'bg-green-100 text-green-800',
                                'expired' => 'bg-gray-100 text-gray-500',
                                'cancelled' => 'bg-red-100 text-red-700',
                                default => 'bg-gray-100 text-gray-600',
                            } }}">
                            {{ ucfirst(str_replace('_', ' ', $batch->status)) }}
                        </span>
                    </div>
                    <div class="p-3 space-y-1.5">
                        @foreach ($batch->proposals as $proposal)
                        <div class="flex items-center justify-between text-sm border-b last:border-0 pb-1.5 last:pb-0">
                            <span class="text-gray-700">{{ $proposal->candidate->user?->name ?? 'Deleted account' }} <span class="text-xs text-gray-400">({{ $proposal->candidate->age }} yrs, {{ $proposal->candidate->city }})</span></span>
                            <span class="text-xs px-2 py-0.5 rounded-full
                                {{ match($proposal->response) {
                                    'interested' => 'bg-green-100 text-green-800',
                                    'not_interested' => 'bg-red-100 text-red-700',
                                    'maybe' => 'bg-amber-100 text-amber-800',
                                    default => 'bg-gray-100 text-gray-600',
                                } }}">
                                {{ $proposal->response ? ucfirst(str_replace('_', ' ', $proposal->response)) : ucfirst($proposal->status) }}
                            </span>
                        </div>
                        @endforeach
                    </div>
                </div>
                @empty
                <p class="text-sm text-gray-400">No proposal batches yet.</p>
                @endforelse
            </div>

            {{-- Shortlist --}}
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h3 class="font-semibold text-gray-700 mb-3 border-b pb-2">💌 Shortlist ({{ $lead->shortlistItems->count() }})</h3>

                @if ($lead->shortlistItems->isEmpty())
                <p class="text-sm text-gray-400 mb-4">Nothing shortlisted yet — search below to add candidates.</p>
                @else
                <div class="space-y-2 mb-4">
                    @foreach ($lead->shortlistItems as $item)
                    <div class="flex items-center justify-between bg-gray-50 rounded-lg p-3">
                        <div>
                            <p class="font-medium text-gray-800">
                                <a href="{{ route('admin.nikah.show', $item->nikah_profile_id) }}" class="hover:underline">{{ $item->nikahProfile->user?->name ?? 'Deleted account' }}</a>
                                <span class="text-xs text-gray-400 ml-1">{{ $item->nikahProfile->age }} yrs, {{ $item->nikahProfile->city }}</span>
                            </p>
                            @if ($item->note)
                            <p class="text-xs text-gray-500 mt-0.5">{{ $item->note }}</p>
                            @endif
                            <p class="text-xs mt-0.5 {{ $item->sent_at ? 'text-green-600' : 'text-gray-400' }}">
                                {{ $item->sent_at ? '✓ Shared ' . $item->sent_at->diffForHumans() : 'Not shared yet' }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            @unless ($item->sent_at)
                            <form method="POST" action="{{ route('admin.leads.shortlist.sent', [$lead, $item]) }}">
                                @csrf
                                <button class="text-xs bg-teal-600 text-white px-2 py-1 rounded">Mark Shared</button>
                            </form>
                            @endunless
                            <form method="POST" action="{{ route('admin.leads.shortlist.remove', [$lead, $item]) }}" onsubmit="return confirm('Remove from shortlist?')">
                                @csrf
                                @method('DELETE')
                                <button class="text-xs text-red-500 px-2 py-1">Remove</button>
                            </form>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif

                <details class="mt-2">
                    <summary class="text-sm font-medium cursor-pointer" style="color: var(--teal, #0d6b6b)">+ Search verified profiles to add</summary>
                    <form method="GET" class="flex flex-wrap gap-3 items-end mt-3 mb-3">
                        <div>
                            <label class="text-xs text-gray-500">Gender</label>
                            <select name="search_gender" class="border-gray-300 rounded text-sm block">
                                <option value="">Any</option>
                                <option value="male" {{ request('search_gender') === 'male' ? 'selected' : '' }}>Male</option>
                                <option value="female" {{ request('search_gender') === 'female' ? 'selected' : '' }}>Female</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs text-gray-500">City</label>
                            <input type="text" name="search_city" value="{{ request('search_city') }}" class="border-gray-300 rounded text-sm block w-40">
                        </div>
                        <div>
                            <label class="text-xs text-gray-500">Sect</label>
                            <input type="text" name="search_sect" value="{{ request('search_sect') }}" class="border-gray-300 rounded text-sm block w-40">
                        </div>
                        <button class="bg-gray-800 text-white text-sm px-4 py-2 rounded">Search</button>
                    </form>

                    @if ($searchResults->isNotEmpty())
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach ($searchResults as $profile)
                        <div class="flex items-center justify-between border border-gray-100 rounded-lg p-3">
                            <div>
                                <p class="text-sm font-medium text-gray-800">{{ $profile->user?->name ?? 'Deleted account' }}</p>
                                <p class="text-xs text-gray-500">{{ $profile->age }} yrs, {{ $profile->city }} @if($profile->sect) · {{ $profile->sect }} @endif</p>
                            </div>
                            <form method="POST" action="{{ route('admin.leads.shortlist.add', $lead) }}">
                                @csrf
                                <input type="hidden" name="nikah_profile_id" value="{{ $profile->id }}">
                                <button class="text-xs bg-teal-600 text-white px-2 py-1 rounded">+ Add</button>
                            </form>
                        </div>
                        @endforeach
                    </div>
                    @elseif (request()->hasAny(['search_city', 'search_gender', 'search_sect']))
                    <p class="text-sm text-gray-400">No matching profiles found.</p>
                    @endif
                </details>
            </div>

            {{-- New client credentials — one-time display (session flash, gone on
                 the next page load) right after NikahProfileWizardController::
                 finalize() creates a brand-new account, so there's something
                 real to copy-paste the moment this page loads instead of a
                 random unknown password. --}}
            @if (session('new_client_credentials'))
            @php $newCreds = session('new_client_credentials'); @endphp
            <div class="bg-white rounded-xl shadow-sm p-6 border-2" style="border-color: var(--gold, #d4af37)">
                <h3 class="font-semibold text-gray-700 mb-1 border-b pb-2">🔑 New Client Credentials — Send This Now</h3>
                <p class="text-xs text-gray-500 mt-2 mb-3">Shown once — copy and send it to {{ $lead->name }} now. If you miss it, set a new password from "Client Login Password" below.</p>
                <div class="flex flex-wrap items-center gap-2 text-sm mb-3">
                    <span class="px-2 py-1 bg-gray-50 rounded-lg border">{{ $newCreds['is_email'] ? 'Email' : 'Phone' }}: <strong>{{ $newCreds['identifier'] }}</strong></span>
                    <span class="px-2 py-1 bg-gray-50 rounded-lg border">Password: <strong>{{ $newCreds['password'] }}</strong></span>
                </div>
                <button type="button" id="copy-new-creds"
                    onclick="navigator.clipboard.writeText({{ Js::from("Assalamu Alaikum {$lead->name}! Here's your Sallaamti login:\nUsername: {$newCreds['identifier']}\nPassword: {$newCreds['password']}\nDownload the app: {$newCreds['app_url']}\nLog in and you'll be asked to set your own password.") }}); this.textContent = '✅ Copied!'; setTimeout(() => this.textContent = '📋 Copy Credentials', 1500);"
                    class="text-xs font-semibold px-3 py-1.5 rounded-lg text-white hover:opacity-90" style="background: var(--gold, #d4af37)">📋 Copy Credentials</button>
                <a href="{{ $newCreds['app_url'] }}" target="_blank" rel="noopener" class="text-xs font-semibold px-3 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50 ml-2">📲 Open Play Store Link</a>
            </div>
            @endif

            {{-- Status — the client now sees/responds to proposals and consent
                 requests inside the Sallaamti app itself (see "New Client
                 Credentials" above and "Client Login Password" below) rather
                 than through a separate progress-page link. --}}
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h3 class="font-semibold text-gray-700 mb-1 border-b pb-2">Status</h3>
                <p class="mt-2">
                    <span class="text-xs font-semibold px-2.5 py-1 rounded-full {{ $lead->isMatched() ? 'bg-green-100 text-green-800' : 'bg-amber-50 text-amber-700' }}">
                        Current status: {{ $lead->progressStageLabel() }}
                    </span>
                </p>
            </div>

            {{-- Login password — a walk-in-registered client's account otherwise only ever gets a random, never-shown password, so this is the only way they get real (cross-device) login credentials --}}
            @if ($lead->nikahProfile?->user)
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h3 class="font-semibold text-gray-700 mb-1 border-b pb-2">🔑 Client Login Password</h3>
                <p class="text-xs text-gray-500 mt-2 mb-3">Set a temporary password so {{ $lead->name }} can log into the Sallaamti app/website themselves. They'll be prompted to choose their own on first login.</p>
                <form method="POST" action="{{ route('admin.leads.set-password', $lead) }}" class="flex flex-wrap items-center gap-2"
                    onsubmit="document.getElementById('admin-set-password-confirm-{{ $lead->id }}').value = document.getElementById('admin-set-password-input-{{ $lead->id }}').value; return confirm('Set this as the client\'s new login password?')">
                    @csrf
                    <input type="text" name="password" id="admin-set-password-input-{{ $lead->id }}" required minlength="8"
                        placeholder="Temporary password" class="border-gray-300 rounded-lg text-sm">
                    <input type="hidden" name="password_confirmation" id="admin-set-password-confirm-{{ $lead->id }}">
                    <button type="button"
                        onclick="const chars='ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789'; let v=''; for(let i=0;i<10;i++){v+=chars[Math.floor(Math.random()*chars.length)];} document.getElementById('admin-set-password-input-{{ $lead->id }}').value=v;"
                        class="text-xs font-semibold px-2 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50">🎲 Generate</button>
                    <button type="button"
                        onclick="navigator.clipboard.writeText(document.getElementById('admin-set-password-input-{{ $lead->id }}').value); this.textContent = '✅ Copied!'; setTimeout(() => this.textContent = '📋 Copy', 1500);"
                        class="text-xs font-semibold px-2 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50">📋 Copy</button>
                    <button type="submit" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-gray-800 text-white hover:opacity-90">Set Password</button>
                </form>
            </div>
            @endif

            {{-- Timeline --}}
            <div id="timeline" class="bg-white rounded-xl shadow-sm p-6 scroll-mt-4">
                <h3 class="font-semibold text-gray-700 mb-3 border-b pb-2">🕓 Activity Timeline ({{ $lead->timelineEvents->count() }})</h3>
                @forelse ($lead->timelineEvents as $event)
                <div class="flex gap-3 py-2.5 border-b last:border-0">
                    <span class="text-lg leading-none">{{ match(true) {
                        str_contains($event->event_type, 'proposal') => '💌',
                        str_contains($event->event_type, 'shortlist') || str_contains($event->event_type, 'shared') => '⭐',
                        str_contains($event->event_type, 'requirement') => '📋',
                        str_contains($event->event_type, 'consent') => '✅',
                        str_contains($event->event_type, 'package') => '💳',
                        str_contains($event->event_type, 'registration') || str_contains($event->event_type, 'profile') => '📝',
                        str_contains($event->event_type, 'status') || str_contains($event->event_type, 'reassigned') => '🔄',
                        default => '🕓',
                    } }}</span>
                    <div>
                        <p class="text-sm text-gray-800">{{ $event->description }}</p>
                        <p class="text-xs text-gray-400 mt-0.5">{{ $event->created_at->format('d M Y, g:i A') }} @if($event->matchmaker) · {{ $event->matchmaker->name }} @endif</p>
                    </div>
                </div>
                @empty
                <p class="text-sm text-gray-400">No activity logged yet.</p>
                @endforelse
            </div>

        </div>
    </div>
</x-admin-layout>
