{{-- Shown while a parent is inside a son/daughter account (FamilyController::switch). --}}
@if (session(\App\Http\Controllers\FamilyController::SESSION_KEY))
<div class="text-white" style="background:#C8962E">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm font-semibold">👨‍👩‍👧 {{ __('db.You are managing :name\'s account.', ['name' => auth()->user()->name]) }}</p>
        <form method="POST" action="{{ route('family.switch-back') }}">
            @csrf
            <button type="submit" class="px-3 py-1 rounded-md bg-white text-sm font-semibold transition hover:-translate-y-0.5" style="color:#8a6418">
                ↩ {{ __('db.Switch back to my account') }}
            </button>
        </form>
    </div>
</div>
@endif
