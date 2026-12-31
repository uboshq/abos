{{--
    ⭐ পর্দা-লকের ঢাকনা — Ctrl+L (মালিক, ৩১ ডিসেম্বর ২০২৬); কোড resources/js/counter/lock.js, তালা সেশনে ([[CounterLockController]])।
    ⓘ [data-pos-sale]-এর বাইরে, যাতে নিচের পর্দা `inert` হলেও ঘরটা চলে।
--}}
<x-page-js name="counter" />
<div x-data="counterLock({ locked: @js(session()->has(\App\Http\Middleware\ScreenLock::KEY)), lockUrl: @js(route('sales.pos.lock', [], false)), unlockUrl: @js(route('sales.pos.unlock', [], false)), texts: { failed: @js(__('sales::counter.lock_failed')) } })"
     @counter-lock.window="lock()" data-counter-lock>
    <div x-show="note !== ''" x-cloak role="alert" class="fixed inset-x-0 top-4 z-[95] mx-auto flex w-fit max-w-lg items-center gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm shadow-lg">
        <span x-text="note"></span>
        <a href="{{ route('profile') }}#counter-pin" target="_blank" rel="noopener" class="font-medium text-(--color-link) underline">{{ __('sales::counter.me_pin_change') }}</a>
        <button type="button" class="font-medium underline" @click="note = ''">{{ __('core.counter.close') }}</button>
    </div>
    <div x-show="locked" x-cloak role="dialog" aria-modal="true" aria-labelledby="counter-lock-h"
         class="fixed inset-0 z-[96] grid place-items-center bg-(--color-surface-app) p-4">
        <div class="grid w-full max-w-sm gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-6 text-center shadow-lg">
            <h2 id="counter-lock-h" class="text-xl font-semibold">{{ __('sales::counter.lock_title') }}</h2>
            <p class="text-sm text-(--color-ink-muted)">{{ auth()->user()?->name }}</p>
            <label class="grid gap-1 text-start text-sm font-medium">{{ __('sales::counter.lock_pin') }}
                <input x-ref="pin" x-model="pin" type="password" inputmode="numeric" autocomplete="off" maxlength="6"
                       class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-center text-lg tabular-nums">
            </label>
            <p role="alert" class="text-sm text-(--color-danger)" x-show="msg !== ''" x-text="msg"></p>
            <x-ui.button type="button" tone="primary" @click="unlock()" x-bind:disabled="busy">{{ __('sales::counter.lock_open') }}</x-ui.button>
            <button type="submit" form="counter-lock-logout" class="text-sm font-medium underline">{{ __('sales::counter.me_logout') }}</button>
        </div>
    </div>
    <form id="counter-lock-logout" method="POST" action="{{ route('logout') }}" hidden>@csrf</form>
</div>
