<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            👨‍👩‍👧 {{ __('db.Son / Daughter Profiles') }}
        </h2>
    </x-slot>

    <div class="py-10">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="rounded-2xl p-5 text-white shadow-md" style="background: linear-gradient(135deg, #0D6B6B, #14919B)">
                <p class="text-lg font-bold">{{ __('db.Make a nikah profile for your son or daughter') }}</p>
                <p class="text-sm mt-1 text-white/90">{{ __('db.Each son or daughter gets their own account. You manage it from here: tap "Open" to fill in their profile, browse and reply to interests on their behalf, then switch back to your own account.') }}</p>
            </div>

            {{-- Existing children --}}
            <div class="bg-white shadow-sm rounded-2xl p-5">
                <h3 class="font-semibold text-gray-800 mb-3">{{ __('db.Your son/daughter accounts') }}</h3>
                @forelse ($children as $child)
                    @php
                        $profile = $child->nikahProfile;
                        $status = ! $profile
                            ? ['text' => __('db.No nikah profile yet'), 'class' => 'bg-gray-100 text-gray-700']
                            : ($profile->verification_status === 'verified'
                                ? ['text' => __('db.Verified'), 'class' => 'bg-green-100 text-green-800']
                                : ['text' => __('db.Profile started'), 'class' => 'bg-amber-100 text-amber-800']);
                    @endphp
                    <div class="flex items-center justify-between gap-3 py-3 border-b last:border-0">
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-900 truncate">{{ $child->gender === 'female' ? '👧' : '👦' }} {{ $child->name }}</p>
                            <span class="inline-block mt-1 text-xs font-medium px-2 py-0.5 rounded-full {{ $status['class'] }}">{{ $status['text'] }}</span>
                        </div>
                        <form method="POST" action="{{ route('family.children.switch', $child) }}">
                            @csrf
                            <button type="submit" class="px-4 py-2 rounded-lg text-white text-sm font-semibold shadow-sm transition hover:-translate-y-0.5" style="background:#0D6B6B">
                                {{ __('db.Open') }} →
                            </button>
                        </form>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">{{ __('db.You have not added a son or daughter yet.') }}</p>
                @endforelse
            </div>

            {{-- Add a child --}}
            @if ($children->count() < $maxChildren)
            <div class="bg-white shadow-sm rounded-2xl p-5">
                <h3 class="font-semibold text-gray-800 mb-3">➕ {{ __('db.Add a son or daughter') }}</h3>
                <form method="POST" action="{{ route('family.children.store') }}" class="space-y-4">
                    @csrf
                    <div>
                        <x-input-label for="name" :value="__('db.Their full name') . ' *'" />
                        <x-text-input id="name" name="name" class="w-full mt-1" :value="old('name')" required maxlength="255" />
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="gender" :value="__('db.Son or daughter?') . ' *'" />
                        <select id="gender" name="gender" required class="border-gray-300 rounded-md shadow-sm w-full mt-1">
                            <option value="">{{ __('db.Select') }}</option>
                            <option value="male" @selected(old('gender') === 'male')>{{ __('db.Son') }}</option>
                            <option value="female" @selected(old('gender') === 'female')>{{ __('db.Daughter') }}</option>
                        </select>
                        <x-input-error :messages="$errors->get('gender')" class="mt-1" />
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="email" :value="__('db.Their email (optional)')" />
                            <x-text-input id="email" name="email" type="email" class="w-full mt-1" :value="old('email')" />
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="phone" :value="__('db.Their phone (optional)')" />
                            <x-text-input id="phone" name="phone" class="w-full mt-1" :value="old('phone')" placeholder="03XXXXXXXXX" />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                    </div>
                    <p class="text-xs text-gray-500">{{ __('db.Their own email or phone is only needed if they will also log in themselves one day. It must not already be used by another account (yours included).') }}</p>
                    <button type="submit" class="w-full sm:w-auto px-5 py-2.5 rounded-lg text-white font-semibold shadow-sm transition hover:-translate-y-0.5" style="background:#C8962E">
                        {{ __('db.Create account') }}
                    </button>
                </form>
            </div>
            @endif
        </div>
    </div>
</x-app-layout>
