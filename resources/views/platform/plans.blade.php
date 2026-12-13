{{-- ⭐ প্ল্যাটফর্ম › প্ল্যান — নমুনা ৮; মালিকের দাম (১৩ ডিসেম্বর ২০২৬) সারিতে, কোডে নয় --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $num = 'h-(--spacing-field) w-28 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-right tabular-nums';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
    $canEdit = auth()->user()->can('platform.plans');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.plans') }}</x-slot:title>
    @include('platform._nav')

    <section class="{{ $card }}" data-platform-plans>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.plans_note') }}</p>
        <div class="overflow-x-auto"><table class="ui-grid w-full">
            <thead><tr><th class="{{ $th }}">{{ __('platform.col_plan') }}</th><th class="{{ $th }} text-right">{{ __('platform.col_price') }}</th><th class="{{ $th }} text-right">{{ __('platform.col_people') }}</th><th class="{{ $th }} text-right">{{ __('platform.col_branches') }}</th><th class="{{ $th }} text-right">{{ __('platform.col_storage') }}</th><th class="{{ $th }} text-right">{{ __('platform.col_trial') }}</th><th class="{{ $th }}"></th></tr></thead>
            <tbody>
            @foreach ($plans as $p)
                <tr data-plan="{{ $p->code }}">
                    <td class="{{ $td }} font-medium">{{ $p->name() }}@if ($p->for_bn)<span class="block text-xs text-(--color-ink-muted)">{{ $p->for_bn }}</span>@endif</td>
                    @if ($canEdit)
                        <td class="{{ $td }} text-right"><input form="plan-{{ $p->id }}" name="monthly_price" inputmode="decimal" value="{{ $p->monthly_price }}" aria-label="{{ __('platform.col_price') }}" class="{{ $num }}"></td>
                        <td class="{{ $td }} text-right"><input form="plan-{{ $p->id }}" name="max_users" inputmode="numeric" value="{{ $p->max_users }}" aria-label="{{ __('platform.col_people') }}" class="{{ $num }}"></td>
                        <td class="{{ $td }} text-right"><input form="plan-{{ $p->id }}" name="max_branches" inputmode="numeric" value="{{ $p->max_branches }}" aria-label="{{ __('platform.col_branches') }}" class="{{ $num }}"></td>
                        <td class="{{ $td }} text-right"><input form="plan-{{ $p->id }}" name="storage_mb" inputmode="numeric" value="{{ $p->storage_mb }}" aria-label="{{ __('platform.col_storage') }}" class="{{ $num }}"></td>
                        <td class="{{ $td }} text-right"><input form="plan-{{ $p->id }}" name="trial_days" inputmode="numeric" value="{{ $p->trial_days }}" aria-label="{{ __('platform.col_trial') }}" class="{{ $num }}"></td>
                        <td class="{{ $td }} text-right"><form id="plan-{{ $p->id }}" method="POST" action="{{ route('platform.plan.update', $p) }}">@csrf @method('PUT')<x-ui.button tone="secondary" type="submit">{{ __('platform.save') }}</x-ui.button></form></td>
                    @else
                        <td class="{{ $td }} text-right"><x-ui.amount :value="$p->monthly_price" /></td>
                        <td class="{{ $td }} text-right tabular-nums">{{ $p->max_users }}</td><td class="{{ $td }} text-right tabular-nums">{{ $p->max_branches }}</td>
                        <td class="{{ $td }} text-right tabular-nums">{{ $p->storage_mb }}</td><td class="{{ $td }} text-right tabular-nums">{{ $p->trial_days }}</td><td class="{{ $td }}"></td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <x-ui.list-totals :rows="$plans" />
            <x-ui.pager :rows="$plans" />
    </section>
</x-layouts.app>
