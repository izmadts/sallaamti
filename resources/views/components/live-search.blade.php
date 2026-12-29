@props(['name' => 'search', 'value' => null, 'class' => 'w-56'])
{{-- Smart search box (owner, 29 Dec 2026): the list searches by itself
     600 ms after the counselor stops typing (3+ letters, or cleared), and
     the cursor comes back to the box after the page reloads. The server side
     is App\Support\LeadSearch: any way of typing a number, #123, name,
     email or city. --}}
<input type="search" name="{{ $name }}" value="{{ $value ?? request($name) }}" autocomplete="off" inputmode="search"
    placeholder="{{ __('db.0300 1234567, name, city or #123') }}"
    x-data="{ timer: null }"
    x-init="if ($el.value) { $el.focus(); $el.setSelectionRange($el.value.length, $el.value.length) }"
    @input="clearTimeout(timer); timer = setTimeout(() => { const v = $el.value.trim(); if (v.length === 0 || v.length >= 3) $el.form.requestSubmit() }, 600)"
    {{ $attributes->merge(['class' => 'border-gray-300 rounded text-sm block ' . $class]) }}>
