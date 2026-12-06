{{-- Invisible reCAPTCHA v3 for one form (6 Dec 2026, fake Quran admissions).
     Usage inside a <form>: @include('partials.recaptcha-field', ['action' => 'quran_admission'])
     The token is fetched when the form is submitted (tokens expire after two minutes).
     Renders nothing while the keys are not set in Admin > Settings. --}}
@if (\App\Support\Recaptcha::enabled())
    @php($rcId = 'rc_' . \Illuminate\Support\Str::random(8))
    <input type="hidden" name="recaptcha_token" id="{{ $rcId }}">
    @once
        <script src="https://www.google.com/recaptcha/api.js?render={{ \App\Support\Recaptcha::siteKey() }}"></script>
    @endonce
    <script>
        (function () {
            var input = document.getElementById('{{ $rcId }}');
            var form = input && input.form;
            if (!form) return;
            form.addEventListener('submit', function (e) {
                if (input.value || typeof grecaptcha === 'undefined') return;
                e.preventDefault();
                grecaptcha.ready(function () {
                    grecaptcha.execute('{{ \App\Support\Recaptcha::siteKey() }}', { action: '{{ $action }}' }).then(function (token) {
                        input.value = token;
                        form.submit();
                    });
                });
            });
        })();
    </script>
@endif
