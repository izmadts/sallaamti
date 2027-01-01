@php
    // Owner, 1 Jan 2027: a gentle reminder (once every 3 days, dismissible)
    // to fill the partner requirements that aren't set yet. "Any" counts.
    $reqProfile = auth()->user()?->nikahProfile;
    $reqMissing = $reqProfile ? \App\Support\NikahRequirements::missing($reqProfile) : [];
@endphp
@if ($reqMissing)
<div x-data="{ show: false }"
     x-init="show = Date.now() - Number(localStorage.getItem('nikahReqReminder') || 0) > 3 * 86400000"
     x-show="show" x-cloak
     style="background: linear-gradient(135deg, #fef3c7, #fde68a); border: 1px solid #f59e0b; border-radius: 14px; padding: 14px 16px; margin-bottom: 16px; box-shadow: 0 4px 14px rgba(245, 158, 11, .18);">
    <div style="display: flex; gap: 12px; align-items: flex-start;">
        <div style="font-size: 26px; line-height: 1;">📝</div>
        <div style="flex: 1;">
            <p style="font-weight: 700; color: #78350f; margin: 0 0 4px;">{{ __('db.Fill in your requirements so only suitable proposals reach you.') }}</p>
            <p style="color: #92400e; font-size: 14px; margin: 0 0 10px;">
                {{ __('db.Not set yet') }}: {{ implode('، ', \App\Support\NikahRequirements::labels($reqMissing)) }}.
                {{ __('db.Choose Any if something doesn\'t matter to you.') }}
            </p>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="{{ route('nikah.edit') }}#pref_education"
                   style="background: #b45309; color: #fff; font-weight: 600; font-size: 14px; padding: 8px 14px; border-radius: 10px; text-decoration: none;">
                    {{ __('db.Fill now') }}
                </a>
                <button type="button" @click="localStorage.setItem('nikahReqReminder', Date.now()); show = false"
                        style="background: #fff; color: #92400e; font-weight: 600; font-size: 14px; padding: 8px 14px; border-radius: 10px; border: 1px solid #f59e0b;">
                    {{ __('db.Later') }}
                </button>
            </div>
        </div>
    </div>
</div>
@endif
