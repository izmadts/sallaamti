@php
    // Shared with the matchmaker desk (audit M1, 25 Dec 2026): the counselor edits
    // their client's profile on the website like in the NC app.
    $editLayout = $editLayout ?? 'admin-layout';
    $updateUrl = $updateUrl ?? route('admin.nikah.update', $profile);
    $backUrl = $backUrl ?? route('admin.nikah.show', $profile);
@endphp
<x-dynamic-component :component="$editLayout">
    <x-slot name="header">
        <div class="flex items-center gap-2 text-sm">
            <a href="{{ $backUrl }}" class="text-gray-400 hover:text-gray-600">{{ $profile->user?->name ?? 'Deleted account' }}</a>
            <span class="text-gray-300">›</span>
            <span class="text-gray-700 font-semibold">{{ __('db.Edit Nikah Profile') }}</span>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">

                <p class="text-sm text-gray-500 mb-6">{{ __('db.Editing this profile on behalf of') }} {{ $profile->user?->name ?? 'this client' }}.</p>

                <div id="verification-errors" class="mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg {{ $errors->any() ? '' : 'hidden' }}">
                    <p class="font-medium text-sm mb-1">{{ __('db.Please fix the following before saving:') }}</p>
                    <ul class="list-disc list-inside text-sm">
                        @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>

                <form id="verification-form" method="POST" action="{{ $updateUrl }}" enctype="multipart/form-data" class="space-y-6">
                    @csrf
                    @method('PUT')

                    @include('nikah.partials.profile-form-sections', ['profile' => $profile, 'countryStates' => $countryStates, 'staffMode' => true])

                    <div class="flex justify-end gap-3 pt-2">
                        <a href="{{ $backUrl }}" class="px-4 py-2 text-sm text-gray-600">{{ __('db.Cancel') }}</a>
                        <x-primary-button id="verification-submit">{{ __('db.Save Changes') }}</x-primary-button>
                    </div>
                </form>

            </div>
        </div>
    </div>

    {{-- Same fetch()-based submit as the member's own edit page, and for the
         same reason — see nikah/edit.blade.php's script comment. --}}
    @php
        $uploadChangedMessageText = __("db.We couldn't upload the file. This can happen if a selected photo was moved, renamed, or changed since it was picked. Please choose the CNIC/photo files again and submit.");
        $uploadingLabelText = __('db.Saving…');
        $errorHeadingText = __('db.Please fix the following before saving:');
    @endphp
    <script>
        (function () {
            const form = document.getElementById('verification-form');
            const errorsBox = document.getElementById('verification-errors');
            const submitBtn = document.getElementById('verification-submit');
            if (!form || !errorsBox || !submitBtn) return;

            const uploadChangedMessage = @json($uploadChangedMessageText);
            const uploadingLabel = @json($uploadingLabelText);
            const errorHeading = @json($errorHeadingText);
            const originalLabel = submitBtn.innerHTML;

            function showErrors(html) {
                errorsBox.innerHTML = '<p class="font-medium text-sm mb-1">' + errorHeading + '</p>' + html;
                errorsBox.classList.remove('hidden');
                errorsBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            form.addEventListener('submit', async function (e) {
                e.preventDefault();

                errorsBox.classList.add('hidden');
                errorsBox.innerHTML = '';
                submitBtn.disabled = true;
                submitBtn.innerHTML = uploadingLabel;

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        body: new FormData(form),
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                    });

                    if (response.ok) {
                        const data = await response.json();
                        window.location.href = data.redirect;
                        return;
                    }

                    if (response.status === 422) {
                        const data = await response.json();
                        const messages = Object.values(data.errors || {}).flat();
                        showErrors('<ul class="list-disc list-inside text-sm">' +
                            messages.map((m) => '<li>' + m + '</li>').join('') + '</ul>');
                    } else {
                        throw new Error('Unexpected response status ' + response.status);
                    }
                } catch (err) {
                    showErrors('<p>' + uploadChangedMessage + '</p>');
                } finally {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalLabel;
                }
            });
        })();
    </script>
</x-dynamic-component>
