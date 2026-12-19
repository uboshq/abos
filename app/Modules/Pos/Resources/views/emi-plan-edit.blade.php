{{--
    ⭐ EMI প্ল্যানের বদল — তালিকার ⋮ থেকে (CO, ২০ ডিসেম্বর ২০২৬; [[EmiPlanController::edit()]])।
    ⓘ কার্ড আর মেয়াদ বদলায় না — অন্য কার্ড বা মেয়াদ মানে নতুন প্ল্যান; এখানে কেবল চার্জ, ন্যূনতম বিল আর চালু/বন্ধ।
--}}
@php
    $plain = fn ($v) => $v === null ? '' : rtrim(rtrim((string) $v, '0'), '.');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::emi.edit') }}</x-slot:title>

    <x-ui.page-header :title="__('pos::emi.edit')" :subtitle="$plan->label()" />

    <div class="space-y-4" data-emi-edit>
        <x-ui.errors />
        <a href="{{ route('pos.emi_plans') }}" class="text-sm font-medium text-(--color-link) hover:underline">← {{ __('pos::emi.back') }}</a>

        <form method="POST" action="{{ route('pos.emi_plans.update', $plan) }}" class="grid max-w-2xl gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
            @csrf
            @method('PUT')
            <p class="text-sm sm:col-span-2">{{ __('pos::emi.method') }}: <b>{{ $plan->paymentMethod?->name() }}</b> · {{ __('pos::emi.months') }}: <b class="tabular-nums">{{ $plan->months }}</b></p>
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.rate') }}
                <input name="merchant_rate" value="{{ old('merchant_rate', $plain($plan->merchant_rate)) }}" required inputmode="decimal" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::emi.min') }}
                <input name="min_amount" value="{{ old('min_amount', $plain($plan->min_amount)) }}" inputmode="decimal" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
            </label>
            <label class="inline-flex items-center gap-2 text-sm font-medium sm:col-span-2">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $plan->is_active)) class="size-5">{{ __('pos::emi.active') }}
            </label>
            <div class="sm:col-span-2"><x-ui.button type="submit" tone="primary">{{ __('pos::emi.save') }}</x-ui.button></div>
        </form>
    </div>
</x-layouts.app>
