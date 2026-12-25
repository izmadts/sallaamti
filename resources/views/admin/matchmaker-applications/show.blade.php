<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ route('admin.matchmaker-applications.index') }}" class="text-gray-400 hover:text-gray-600">Nikah Counselor Applications</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">{{ $application->full_name }}</span>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
            <div class="p-4 bg-red-50 text-red-700 rounded-lg text-sm">
                <ul class="list-disc list-inside">
                    @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            @endif

            {{-- Header --}}
            <div class="bg-white rounded-xl shadow-sm p-6 flex flex-wrap justify-between items-start gap-4">
                <div>
                    <h2 class="text-xl font-bold text-gray-800">{{ $application->full_name }}</h2>
                    <p class="text-sm text-gray-500">{{ $application->guardian_name }} · {{ ucfirst($application->gender) }}, {{ $application->age }} yrs</p>
                    @if ($application->counselor_code)
                    <p class="text-sm font-semibold mt-1" style="color: #b8962e">ID: {{ $application->counselor_code }}</p>
                    @endif
                </div>
                <span class="text-xs px-3 py-1 rounded-full font-semibold
                    {{ match(true) {
                        $application->status === 'certified' => 'bg-green-100 text-green-800',
                        $application->isTerminal() => 'bg-red-100 text-red-800',
                        default => 'bg-amber-100 text-amber-800',
                    } }}">
                    {{ \App\Models\MatchmakerApplication::STEPS[$application->status] ?? ucfirst($application->status) }}
                </span>
            </div>

            {{-- Activity (owner, 21 Nov 2026): visible at every stage, unlike
                 $performance below which only computes once certified —
                 "kisi specific NC ki activity bhi show ho profile open per." --}}
            @if ($activity)
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h4 class="font-semibold text-gray-700 mb-3 border-b pb-2">Activity</h4>
                <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-center">
                    <div><dd class="text-xl font-bold text-gray-800">{{ $activity['leads'] }}</dd><dt class="text-xs text-gray-500">Leads Assigned</dt></div>
                    <div><dd class="text-xl font-bold text-gray-800">{{ $activity['touched'] }}</dd><dt class="text-xs text-gray-500">Leads Touched</dt></div>
                    <div><dd class="text-xl font-bold text-gray-800">{{ $activity['status_changes'] }}</dd><dt class="text-xs text-gray-500">Status Changes</dt></div>
                    <div><dd class="text-xl font-bold" style="color:#ca8a04">{{ $activity['paid'] }}</dd><dt class="text-xs text-gray-500">Paid Verified</dt></div>
                </dl>
                <p class="text-xs text-gray-400 mt-3">{{ $activity['contacted'] }} followed up · {{ $activity['registered'] }} registered
                    @if ($activity['last_activity']) · last activity {{ \Illuminate\Support\Carbon::parse($activity['last_activity'])->diffForHumans() }} @endif
                </p>

                {{-- Owner, 25 Dec 2026: every Call/WhatsApp tap, detail change
                     and close request by this NC, from the lead timeline. --}}
                <h5 class="font-semibold text-gray-700 mt-5 mb-2 text-sm">Last {{ $activity['days'] }} days</h5>
                <div class="grid grid-cols-3 sm:grid-cols-6 gap-2 text-center">
                    <div class="rounded-lg p-2 text-white" style="background:#0d6b6b"><div class="text-lg font-bold">{{ $activity['calls'] }}</div><div class="text-[11px]">📞 Calls</div></div>
                    <div class="rounded-lg p-2 text-white" style="background:#16a34a"><div class="text-lg font-bold">{{ $activity['whatsapps'] }}</div><div class="text-[11px]">💬 WhatsApp</div></div>
                    <div class="rounded-lg p-2 text-white" style="background:#ea580c"><div class="text-lg font-bold">{{ $activity['calls_due'] }}</div><div class="text-[11px]">⏰ Calls due</div></div>
                    <div class="rounded-lg p-2 text-white" style="background:#7c3aed"><div class="text-lg font-bold">{{ $activity['details_changed'] }}</div><div class="text-[11px]">✏️ Details changed</div></div>
                    <div class="rounded-lg p-2 text-white" style="background:#d97706"><div class="text-lg font-bold">{{ $activity['close_pending'] }}</div><div class="text-[11px]">🔒 Close pending</div></div>
                    <div class="rounded-lg p-2 text-white" style="background:#dc2626"><div class="text-lg font-bold">{{ $activity['close_approved'] }}/{{ $activity['close_rejected'] }}</div><div class="text-[11px]">Closes ok/rejected</div></div>
                </div>

                @if ($activity['recent']->isNotEmpty())
                <h5 class="font-semibold text-gray-700 mt-5 mb-2 text-sm">Latest actions</h5>
                <ul class="divide-y text-sm">
                    @foreach ($activity['recent'] as $event)
                    <li class="py-2 flex flex-col sm:flex-row sm:items-start sm:gap-3">
                        <span class="text-xs text-gray-400 sm:w-28 shrink-0">{{ $event->created_at?->diffForHumans() }}</span>
                        <span class="text-gray-700 leading-snug">
                            @if ($event->lead)
                                <a href="{{ route('admin.leads.show', $event->lead) }}" class="font-semibold hover:underline" style="color:#0d6b6b">#{{ $event->lead->id }} {{ $event->lead->name }}</a> ·
                            @endif
                            {{ $event->description }}
                        </span>
                    </li>
                    @endforeach
                </ul>
                @endif
            </div>
            @endif

            {{-- Pipeline progress — not shown once certified: "Move to Stage"/
                 Reject/Withdraw are onboarding-pipeline actions and don't
                 apply to someone already certified and working. Use
                 "Deactivate Counselor" below instead. --}}
            @unless ($application->isTerminal() || $application->isCertified())
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h4 class="font-semibold text-gray-700 mb-4 border-b pb-2">Onboarding Pipeline</h4>
                <div class="flex flex-wrap gap-2 mb-5">
                    @php $currentIndex = array_search($application->status, array_keys(\App\Models\MatchmakerApplication::STEPS)); @endphp
                    @foreach (\App\Models\MatchmakerApplication::STEPS as $value => $label)
                    @php $stepIndex = array_search($value, array_keys(\App\Models\MatchmakerApplication::STEPS)); @endphp
                    <span class="text-xs px-2.5 py-1 rounded-full {{ $stepIndex <= $currentIndex ? 'text-white' : 'bg-gray-100 text-gray-400' }}" @if($stepIndex <= $currentIndex) style="background: {{ $stepIndex === $currentIndex ? '#0d6b6b' : '#0d6b6b99' }}" @endif>
                        {{ $stepIndex + 1 }}. {{ $label }}
                    </span>
                    @endforeach
                </div>

                <form method="POST" action="{{ route('admin.matchmaker-applications.status', $application) }}" class="flex flex-wrap gap-2 items-end">
                    @csrf
                    <div>
                        <label class="text-xs text-gray-500 block mb-1">Move to Stage</label>
                        <select name="status" class="border-gray-300 rounded-md text-sm">
                            @foreach (\App\Models\MatchmakerApplication::STEPS as $value => $label)
                            <option value="{{ $value }}" {{ $application->status === $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90" style="background: #0d6b6b">Update Stage</button>
                </form>
                <p class="text-xs text-gray-400 mt-2">Moving to "Certified" creates their Sallaamti account, grants the matchmaker role, generates their Counselor ID, and issues their certificate — all automatically. This is blocked until they've accepted the Agreement/NDA below.</p>

                <form method="POST" action="{{ route('admin.matchmaker-applications.reject', $application) }}" class="mt-4 pt-4 border-t flex gap-2 items-end" onsubmit="return confirm('Reject this application?')">
                    @csrf
                    <div class="flex-1">
                        <label class="text-xs text-gray-500 block mb-1">Rejection Notes (optional)</label>
                        <input type="text" name="notes" class="border-gray-300 rounded-md text-sm w-full">
                    </div>
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg border border-red-300 text-red-600 hover:bg-red-50">Reject Application</button>
                </form>

                <form method="POST" action="{{ route('admin.matchmaker-applications.withdraw', $application) }}" class="mt-3 flex gap-2 items-end" onsubmit="return confirm('Mark this application as withdrawn? Use this only if the applicant themselves asked to withdraw — otherwise use Reject above.')">
                    @csrf
                    <div class="flex-1">
                        <label class="text-xs text-gray-500 block mb-1">Withdrawal Notes (optional)</label>
                        <input type="text" name="notes" class="border-gray-300 rounded-md text-sm w-full" placeholder="e.g. applicant asked to withdraw by phone">
                    </div>
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50">Mark as Withdrawn</button>
                </form>
            </div>
            @endunless

            {{-- Certified counselor's live-access switch — separate from the
                 onboarding pipeline above. 'status' stays 'certified' either
                 way (that's a historical fact); this controls whether they
                 can actually log in and act, on web and the NC mobile app. --}}
            @if ($application->isCertified() && $application->user)
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h4 class="font-semibold text-gray-700 mb-2 border-b pb-2">Counselor Access</h4>
                @if ($application->user->is_active)
                <p class="text-xs text-gray-500 mb-3">This counselor's account is active — they can log in and act on the website and the NC mobile app.</p>
                <form method="POST" action="{{ route('admin.matchmaker-applications.deactivate-counselor', $application) }}" onsubmit="return confirm('Deactivate this counselor? Their account and NC app access will be blocked immediately.')">
                    @csrf
                    <div class="mb-2">
                        <label class="text-xs text-gray-500 block mb-1">Reason (optional, kept on file)</label>
                        <input type="text" name="notes" class="border-gray-300 rounded-md text-sm w-full" placeholder="e.g. no longer active, policy violation">
                    </div>
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg border border-red-300 text-red-600 hover:bg-red-50">Deactivate Counselor</button>
                </form>
                @else
                <p class="text-xs text-red-600 mb-3 font-semibold">This counselor's account is deactivated — they cannot log in on the website or the NC mobile app.</p>
                <form method="POST" action="{{ route('admin.matchmaker-applications.reactivate-counselor', $application) }}" onsubmit="return confirm('Reactivate this counselor? Their account and NC app access will be restored.')">
                    @csrf
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90" style="background: #0d6b6b">Reactivate Counselor</button>
                </form>
                @endif
            </div>
            @endif

            {{-- Reactivate a rejected application — admin-only (reject()/withdraw()
                 have no side effects to undo, so this just clears the rejection
                 and drops it back to the first stage for admin to re-advance) --}}
            @if ($application->status === 'rejected' && auth()->user()->hasRole('admin'))
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h4 class="font-semibold text-gray-700 mb-2 border-b pb-2">Reactivate Application</h4>
                <p class="text-xs text-gray-500 mb-3">Undoes the rejection and moves this application back to "Application Received" — you can then move it forward through the pipeline again.</p>
                <form method="POST" action="{{ route('admin.matchmaker-applications.reactivate', $application) }}" onsubmit="return confirm('Reactivate this application? It will move back to \'Application Received.\'')">
                    @csrf
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg text-white hover:opacity-90" style="background: #0d6b6b">Reactivate Application</button>
                </form>
            </div>
            @endif

            {{-- Permanent delete — admin-only, unrecoverable. Meant for a
                 mistaken/test entry, not for offboarding a real counselor:
                 it erases their commission/payout history along with
                 everything else. --}}
            @if (auth()->user()->hasRole('admin'))
            <div class="bg-white rounded-xl shadow-sm p-6 border-2 border-red-200">
                <h4 class="font-semibold text-red-700 mb-2 border-b border-red-100 pb-2">⚠ Danger Zone — Permanent Delete</h4>
                <p class="text-xs text-gray-500 mb-2">Permanently deletes this application, their Sallaamti account, and everything tied to it — certificate, commission/payout history, and every Lead they created or were assigned. This cannot be undone.</p>
                @if ($commissionCount > 0)
                <p class="text-xs font-semibold text-red-700 mb-1">⚠ This counselor has {{ $commissionCount }} commission ledger {{ Str::plural('entry', $commissionCount) }} — deleting erases that payout history permanently. Consider deactivating the account instead unless this is genuinely a test entry.</p>
                @endif
                @if ($leadCount > 0)
                <p class="text-xs text-gray-500 mb-3">{{ $leadCount }} {{ Str::plural('lead', $leadCount) }} will be deleted along with their full history (shortlist, timeline, consents, proposal batches, messages).</p>
                @endif
                <form method="POST" action="{{ route('admin.matchmaker-applications.destroy', $application) }}" class="mt-2" onsubmit="return confirm('Permanently delete {{ $application->full_name }} and everything tied to their account? This cannot be undone.') &amp;&amp; confirm('Are you absolutely sure? This will also delete {{ $leadCount }} lead(s) and {{ $commissionCount }} commission record(s).')">
                    @csrf
                    @method('DELETE')
                    <button class="text-sm font-semibold px-4 py-2 rounded-lg border-2 border-red-600 text-red-700 hover:bg-red-50">Permanently Delete Nikah Counselor</button>
                </form>
            </div>
            @endif

            {{-- Agreement / NDA --}}
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h4 class="font-semibold text-gray-700 mb-1 border-b pb-2">📜 Nikah Counselor Agreement & NDA</h4>

                @if ($application->hasAcceptedAgreementAndNda())
                <p class="text-sm bg-green-50 text-green-700 rounded-lg p-3 mt-3">✅ Accepted {{ $application->agreement_accepted_at->format('d M Y, h:i A') }} (IP: {{ $application->agreement_ip }})</p>
                @else
                <p class="text-xs text-gray-500 mt-3 mb-3">They haven't accepted the Agreement/NDA themselves yet — required before certification.</p>

                <form method="POST" action="{{ route('admin.matchmaker-applications.agreement-link', $application) }}">
                    @csrf
                    <button class="text-xs font-semibold px-3 py-1.5 rounded-lg text-white hover:opacity-90" style="background: #0d6b6b">{{ $application->agreement_link_token ? '↻ Regenerate Link' : '+ Generate Agreement Link' }}</button>
                </form>

                @if ($application->agreement_link_token)
                <div class="flex flex-wrap items-center gap-2 mt-3">
                    <input type="text" readonly value="{{ \App\Http\Controllers\Admin\MatchmakerApplicationController::agreementLink($application) }}" class="text-xs border-gray-200 rounded-lg flex-1 min-w-[16rem] bg-gray-50" onclick="this.select()" id="agreement-link">
                    <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('agreement-link').value); this.textContent = 'Copied!'; setTimeout(() => this.textContent = 'Copy Link', 1500);" class="text-xs font-semibold px-2 py-1.5 rounded-lg text-white hover:opacity-90" style="background: #0d6b6b">Copy Link</button>
                </div>
                <p class="text-xs text-amber-700 mt-2">They'll need the last 7 digits of their mobile number ({{ $application->mobile_number }}) to open it, every time.</p>
                @endif
                @endif
            </div>

            {{-- Certified: level + referral --}}
            @if ($application->isCertified())
            <div class="bg-white rounded-xl shadow-sm p-6" style="border-top: 3px solid #b8962e">
                <h4 class="font-semibold text-gray-700 mb-3 border-b pb-2">🎖️ Certified Nikah Counselor</h4>

                <form method="POST" action="{{ route('admin.matchmaker-applications.level', $application) }}" class="flex flex-wrap gap-2 items-end mb-4">
                    @csrf
                    <div>
                        <label class="text-xs text-gray-500 block mb-1">Public Level</label>
                        <select name="level" class="border-gray-300 rounded-md text-sm">
                            @foreach (\App\Models\MatchmakerApplication::LEVELS as $value => $label)
                            <option value="{{ $value }}" {{ $application->level === $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="text-xs font-semibold px-3 py-1.5 rounded-lg border" style="border-color: #b8962e; color: #b8962e;">Update Level</button>
                </form>

                {{-- Certifying creates the counselor's account with a random, never-shown password (RegistersMinimalUsers::createMinimalUser()) and no reset link is sent — this is the only way they get real login credentials. Same pattern as admin.leads.show's client password setter. --}}
                @if ($application->user)
                <div class="mb-4 pb-4 border-b">
                    <p class="text-xs font-semibold text-gray-500 uppercase mb-1">🔑 Counselor Login Password</p>
                    <p class="text-xs text-gray-500 mb-2">Set a temporary password so {{ $application->full_name }} can log into the Nikah Counselor app. They'll be prompted to choose their own on first login.</p>
                    <form method="POST" action="{{ route('admin.matchmaker-applications.set-password', $application) }}" class="flex flex-wrap items-center gap-2"
                        onsubmit="document.getElementById('mm-set-password-confirm-{{ $application->id }}').value = document.getElementById('mm-set-password-input-{{ $application->id }}').value; return confirm('Set this as the counselor\'s new login password?')">
                        @csrf
                        <input type="text" name="password" id="mm-set-password-input-{{ $application->id }}" required minlength="8"
                            placeholder="Temporary password" class="border-gray-300 rounded-lg text-sm">
                        <input type="hidden" name="password_confirmation" id="mm-set-password-confirm-{{ $application->id }}">
                        <button type="button"
                            onclick="const chars='ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789'; let v=''; for(let i=0;i<10;i++){v+=chars[Math.floor(Math.random()*chars.length)];} document.getElementById('mm-set-password-input-{{ $application->id }}').value=v;"
                            class="text-xs font-semibold px-2 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50">🎲 Generate</button>
                        <button type="button"
                            onclick="navigator.clipboard.writeText(document.getElementById('mm-set-password-input-{{ $application->id }}').value); this.textContent = '✅ Copied!'; setTimeout(() => this.textContent = '📋 Copy', 1500);"
                            class="text-xs font-semibold px-2 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50">📋 Copy</button>
                        <button type="submit" class="text-xs font-semibold px-3 py-1.5 rounded-lg bg-gray-800 text-white hover:opacity-90">Set Password</button>
                    </form>
                </div>
                @endif

                <div class="grid sm:grid-cols-3 gap-4 text-sm">
                    <div class="bg-gray-50 rounded-lg p-3">
                        <p class="text-xs text-gray-400 mb-1">Referral Link</p>
                        <input type="text" readonly value="{{ url('/register?ref=' . $application->counselor_code) }}" class="text-xs border-gray-200 rounded-lg w-full bg-white" onclick="this.select()">
                        <img src="{{ $application->referralQrCodeBase64() }}" class="w-16 h-16 rounded border border-gray-200 p-1 bg-white mt-2">
                    </div>
                    <div class="bg-gray-50 rounded-lg p-3">
                        <p class="text-xs text-gray-400 mb-1">Referred Registrations</p>
                        <p class="text-lg font-bold" style="color: #0d6b6b">{{ \App\Models\MatchmakerReferral::where('counselor_user_id', $application->user_id)->count() }}</p>
                    </div>
                    <div class="bg-gray-50 rounded-lg p-3">
                        <p class="text-xs text-gray-400 mb-1">Certificate</p>
                        @php $certificate = \App\Models\Certificate::where('user_id', $application->user_id)->where('type', 'nikah_counselor_id')->first(); @endphp
                        @if ($certificate)
                        <a href="{{ route('certificate.download', $certificate) }}" class="text-sm font-semibold hover:underline" style="color: #0d6b6b">⬇ Download ID Card PDF</a>
                        @else
                        <span class="text-xs text-gray-400">Not yet generated</span>
                        @endif
                    </div>
                    <div class="bg-gray-50 rounded-lg p-3">
                        <p class="text-xs text-gray-400 mb-1">Physical Card</p>
                        @if ($application->card_dispatched_at)
                        <p class="text-sm font-semibold text-green-700">✓ Dispatched {{ $application->card_dispatched_at->format('d M Y') }}</p>
                        @elseif ($application->card_requested_at)
                        <p class="text-xs text-amber-700 mb-1">Requested {{ $application->card_requested_at->format('d M Y') }}</p>
                        <form method="POST" action="{{ route('admin.matchmaker-applications.card-dispatched', $application) }}">
                            @csrf
                            <button class="text-xs font-semibold px-2 py-1 rounded-lg border" style="border-color: #0d6b6b; color: #0d6b6b">Mark Dispatched</button>
                        </form>
                        @else
                        <span class="text-xs text-gray-400">Not requested yet</span>
                        @endif
                        @if ($application->address)
                        <p class="text-xs text-gray-400 mt-2">{{ collect([$application->address, $application->area, $application->country])->filter()->implode(', ') }}</p>
                        @endif
                    </div>
                </div>

                {{-- Same numbers the counselor's own Performance page shows them — previously invisible to admin, so a manual level override or judging an auto-promotion (Console\Commands\PromoteEligibleCounselors) had nothing to go on. --}}
                @if ($performance)
                <div class="mt-4 pt-4 border-t">
                    <p class="text-xs font-semibold text-gray-500 uppercase mb-2">Performance</p>
                    <div class="grid sm:grid-cols-4 gap-3 text-sm mb-3">
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <p class="text-lg font-bold text-gray-800">{{ $performance['stats']['verified'] }}</p>
                            <p class="text-xs text-gray-400">Verified Profiles</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <p class="text-lg font-bold text-gray-800">{{ $performance['score']['overall'] ?? '—' }}{{ $performance['score']['overall'] !== null ? '%' : '' }}</p>
                            <p class="text-xs text-gray-400">Quality Score</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <p class="text-lg font-bold text-gray-800">{{ $application->tenureDays() ?? '—' }}</p>
                            <p class="text-xs text-gray-400">Days Certified</p>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-3 text-center">
                            <p class="text-lg font-bold text-gray-800">Rs. {{ number_format($performance['commission_earned'], 0) }}</p>
                            <p class="text-xs text-gray-400">Commission Earned</p>
                        </div>
                    </div>

                    @if ($levelProgress)
                    <p class="text-xs text-gray-500 mb-2">Progress toward auto-promotion to <strong>{{ $levelProgress['next_level_label'] }}</strong>:</p>
                    <div class="space-y-2">
                        @foreach ([
                            ['Packages Sold', $levelProgress['packages'], ''],
                            ['Quality Score', $levelProgress['quality_score'], '%'],
                            ['Days Certified', $levelProgress['tenure_days'], ' days'],
                        ] as $req)
                        <div class="flex items-center gap-2 text-xs">
                            <span class="w-32 text-gray-500 shrink-0">{{ $req[0] }}</span>
                            <div class="flex-1 bg-gray-100 rounded-full h-1.5">
                                <div class="h-1.5 rounded-full {{ $req[1]['met'] ? 'bg-green-500' : '' }}" style="width: {{ min(100, $req[1]['needed'] > 0 ? round($req[1]['current'] / $req[1]['needed'] * 100) : 100) }}%; {{ $req[1]['met'] ? '' : 'background: #b8962e' }}"></div>
                            </div>
                            <span class="{{ $req[1]['met'] ? 'text-green-600 font-semibold' : 'text-gray-600' }} shrink-0">{{ $req[1]['current'] }}{{ $req[2] }} / {{ $req[1]['needed'] }}{{ $req[2] }}</span>
                        </div>
                        @endforeach
                    </div>
                    @else
                    <p class="text-xs text-gray-400">Already at the highest level.</p>
                    @endif
                </div>
                @endif
            </div>
            @endif

            {{-- Application details --}}
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h4 class="font-semibold text-gray-700 mb-3 border-b pb-2">Application Details</h4>
                <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                    <div><dt class="text-gray-400">Mobile</dt><dd><x-phone-actions :phone="$application->mobile_number" /></dd></div>
                    <div><dt class="text-gray-400">WhatsApp</dt><dd>{{ $application->whatsapp_number ? '' : 'Same as mobile' }}@if ($application->whatsapp_number)<x-phone-actions :phone="$application->whatsapp_number" />@endif</dd></div>
                    <div><dt class="text-gray-400">Marital Status</dt><dd>{{ ucfirst(str_replace('_', ' ', $application->marital_status)) }}</dd></div>
                    <div><dt class="text-gray-400">Qualification</dt><dd>{{ $application->qualification === 'other' ? $application->qualification_other : (\App\Models\MatchmakerApplication::QUALIFICATIONS[$application->qualification] ?? '—') }}</dd></div>
                    <div><dt class="text-gray-400">City</dt><dd>{{ $application->area ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">Country</dt><dd>{{ $application->country ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">Address</dt><dd>{{ $application->address ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">CNIC Number</dt><dd>{{ $application->cnic_number }}</dd></div>
                    <div><dt class="text-gray-400">Linked Account</dt><dd>{{ $application->user?->name ?? '— not created yet —' }}</dd></div>
                </dl>

                <div class="mt-5 pt-4 border-t">
                    <a href="{{ route('admin.matchmaker-applications.file', [$application, 'selfie_photo']) }}" target="_blank" class="inline-block text-center bg-gray-50 rounded-lg p-3 text-xs text-gray-600 hover:bg-gray-100">📷 Selfie Photo</a>
                </div>
            </div>

            {{-- Payout details --}}
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h4 class="font-semibold text-gray-700 mb-3 border-b pb-2">Commission Payout Details</h4>
                @if ($application->payout_method)
                <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
                    <div><dt class="text-gray-400">Method</dt><dd>{{ ucfirst(str_replace('_', ' ', $application->payout_method)) }}</dd></div>
                    <div><dt class="text-gray-400">Account Title</dt><dd>{{ $application->payout_account_title ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">Account / Mobile Number</dt><dd>{{ $application->payout_account_number ?: '—' }}</dd></div>
                    @if ($application->payout_method === 'bank_transfer')
                    <div><dt class="text-gray-400">Bank</dt><dd>{{ $application->payout_bank_name ?: '—' }}</dd></div>
                    @endif
                </dl>
                @else
                <p class="text-sm text-gray-400">Not provided yet.</p>
                @endif
            </div>

            {{-- Audit / fraud signals --}}
            <div class="bg-white rounded-xl shadow-sm p-6">
                <h4 class="font-semibold text-gray-700 mb-3 border-b pb-2">Application Metadata</h4>
                <dl class="grid sm:grid-cols-3 gap-x-6 gap-y-3 text-sm">
                    <div><dt class="text-gray-400">Submitted</dt><dd>{{ $application->created_at->format('d M Y, h:i A') }}</dd></div>
                    <div><dt class="text-gray-400">IP Address</dt><dd>{{ $application->ip_address ?: '—' }}</dd></div>
                    <div><dt class="text-gray-400">Approx. Location</dt><dd>{{ $application->device_city ?: '—' }}</dd></div>
                </dl>
                @if ($application->reviewedBy)
                <p class="text-xs text-gray-400 mt-3">Last reviewed by {{ $application->reviewedBy->name }}</p>
                @endif
            </div>

        </div>
    </div>
</x-admin-layout>
