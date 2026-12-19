{{-- ⓘ ছাত্রের টাকা — কিস্তি আদায়, নয়তো ছেড়ে যাওয়া ছাত্রের অগ্রিম ফেরত; অঙ্ক লেখার ঘর লাগে, তাই সারিতেই ([[AcademyController]]).
     আয়ে রেখে দেওয়া, সার্টিফিকেট আর ছেড়ে দেওয়া সারির ⋮ মেনুতে ([[BeautyRowMenu::enrolment()]]) --}}
@php($field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm')
@php($due = bcsub(bcsub((string) $e->fee, (string) $e->discount, 4), (string) ($e->paid ?? '0'), 4))
@if ($e->state !== 'dropped' && bccomp($due, '0', 4) > 0)
    <form id="pay-{{ $e->public_id }}" method="POST" action="{{ route('beauty.academy.pay', ['batch' => $batch->public_id, 'enrolment' => $e->public_id]) }}" class="flex flex-wrap items-end gap-1">
        @csrf
        <input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
        <input name="amount" inputmode="decimal" required value="{{ bcadd($due, '0', 2) }}" aria-label="{{ __('beauty::academy.pay') }} — {{ $e->student?->name }}" class="{{ $field }} w-28">
        <x-ui.money-account name="money_account_id" :accounts="$accounts" compact required />
        <x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.pay') }}</x-ui.button>
    </form>
@elseif ($e->state === 'dropped' && bccomp((string) ($e->held ?? '0'), '0', 4) > 0)
    {{-- ছেড়ে যাওয়া ছাত্রের অগ্রিম: ফেরত, নয়তো রেখে দেওয়া (আয়ে) — আপনা-আপনি আয়ে যায় না --}}
    <div data-academy-held class="flex flex-col gap-1">
        <span class="text-(--color-ink-muted)">{{ __('beauty::academy.held', ['amount' => \App\Core\Support\Money::format((string) $e->held)]) }}</span>
        <form method="POST" action="{{ route('beauty.academy.refund', ['batch' => $batch->public_id, 'enrolment' => $e->public_id]) }}" class="flex flex-wrap items-end gap-1">
            @csrf
            <input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
            <input name="amount" inputmode="decimal" required value="{{ bcadd((string) $e->held, '0', 2) }}" aria-label="{{ __('beauty::academy.refund') }} — {{ $e->student?->name }}" class="{{ $field }} w-28">
            <x-ui.money-account name="money_account_id" :accounts="$accounts" compact required />
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.refund') }}</x-ui.button>
        </form>
    </div>
@endif
