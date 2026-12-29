@props(['name' => 'search', 'value' => null, 'class' => 'w-56'])
{{-- Smart search box (owner, 29 Dec 2026). It searches only when the
     Filter button or Enter is pressed: searching by itself while typing
     reloaded the page under the counselor's fingers (owner, 29 Dec: urgent).
     The server side is App\Support\LeadSearch: any way of typing a number,
     #123, name, email or city. --}}
<input type="search" name="{{ $name }}" value="{{ $value ?? request($name) }}" autocomplete="off" inputmode="search" enterkeyhint="search"
    placeholder="{{ __('db.0300 1234567, name, city or #123') }}"
    {{ $attributes->merge(['class' => 'border-gray-300 rounded text-sm block ' . $class]) }}>
