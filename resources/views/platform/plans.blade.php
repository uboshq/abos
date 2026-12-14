{{-- ⭐ প্ল্যাটফর্ম › প্ল্যান — মালিকের দাম সারিতে, কোডে নয়; ১৫ ডিসেম্বর ২০২৬: বাৎসরিক, সেটআপ, বাড়তি ব্যবহারকারী/শাখা, VAT, চালু/লুকানো, নতুন প্ল্যান --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $num = 'h-(--spacing-field) w-24 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-right tabular-nums';
    $field = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-2 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-2 py-2 text-sm';
    $canEdit = auth()->user()->can('platform.plans');
    $cols = [
        'monthly_price' => [__('platform.col_price'), 'decimal'], 'yearly_price' => [__('platform.plan_yearly'), 'decimal'],
        'setup_fee' => [__('platform.plan_setup'), 'decimal'], 'extra_user_price' => [__('platform.plan_extra_user'), 'decimal'],
        'extra_branch_price' => [__('platform.plan_extra_branch'), 'decimal'], 'vat_percent' => [__('platform.plan_vat'), 'decimal'],
        'max_users' => [__('platform.col_people'), 'numeric'], 'max_branches' => [__('platform.col_branches'), 'numeric'],
        'storage_mb' => [__('platform.col_storage'), 'numeric'], 'trial_days' => [__('platform.col_trial'), 'numeric'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.plans') }}</x-slot:title>
    @include('platform._nav')

    <section class="{{ $card }}" data-platform-plans>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.plans_note') }}</p>
        <div class="overflow-x-auto"><table class="ui-grid w-full">
            <thead><tr><th class="{{ $th }}">{{ __('platform.col_plan') }}</th>
                @foreach ($cols as [$label]) <th class="{{ $th }} text-right">{{ $label }}</th> @endforeach
                <th class="{{ $th }}">{{ __('platform.plan_active') }}</th><th class="{{ $th }}"></th></tr></thead>
            <tbody>
            @foreach ($plans as $p)
                <tr data-plan="{{ $p->code }}" @class(['opacity-60' => ! $p->is_active])>
                    <td class="{{ $td }} font-medium">{{ $p->name() }}<span class="block text-xs text-(--color-ink-muted)">{{ $p->code }}@if ($p->for_bn) · {{ $p->for_bn }}@endif</span></td>
                    @foreach ($cols as $name => [$label, $mode])
                        @if ($canEdit)
                            <td class="{{ $td }} text-right"><input form="plan-{{ $p->id }}" name="{{ $name }}" inputmode="{{ $mode }}" value="{{ $p->getAttribute($name) }}" aria-label="{{ $label }}" class="{{ $num }}"></td>
                        @else
                            <td class="{{ $td }} text-right tabular-nums">{{ $p->getAttribute($name) ?? '—' }}</td>
                        @endif
                    @endforeach
                    @if ($canEdit)
                        <td class="{{ $td }}"><select form="plan-{{ $p->id }}" name="is_active" aria-label="{{ __('platform.plan_active') }}" class="h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2">
                            <option value="1" @selected($p->is_active)>{{ __('platform.plan_active') }}</option><option value="0" @selected(! $p->is_active)>{{ __('platform.plan_hidden') }}</option></select></td>
                        <td class="{{ $td }} text-right"><form id="plan-{{ $p->id }}" method="POST" action="{{ route('platform.plan.update', $p) }}">@csrf @method('PUT')<input type="hidden" name="description_bn" value="{{ $p->description_bn }}"><x-ui.button tone="secondary" type="submit">{{ __('platform.save') }}</x-ui.button></form></td>
                    @else
                        <td class="{{ $td }}">{{ $p->is_active ? __('platform.plan_active') : __('platform.plan_hidden') }}</td><td class="{{ $td }}"></td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <x-ui.list-totals :rows="$plans" />
        <x-ui.pager :rows="$plans" />
    </section>

    {{-- ⭐ প্ল্যানের সুবিধা — কোন মডিউল কোন প্ল্যানে (১৫ ডিসেম্বর ২০২৬); সব টিক = সব মডিউল --}}
    <section class="{{ $card }} mt-4" data-platform-plan-modules>
        <h2 class="mb-1 font-semibold">{{ __('platform.plan_modules') }}</h2>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.plan_modules_note') }}</p>
        <div class="grid gap-3 lg:grid-cols-2 2xl:grid-cols-4">
            @foreach ($plans as $p)
                @php $has = $p->modules === null ? null : (array) $p->modules; @endphp
                <form method="POST" action="{{ route('platform.plan.modules', $p) }}" class="rounded-(--radius-field) border border-(--color-border) p-3">
                    @csrf @method('PUT')
                    <p class="mb-2 font-semibold">{{ $p->name() }} <span class="text-xs font-normal text-(--color-ink-muted)">{{ $has === null ? __('platform.plan_all_modules') : count($has).' / '.count($choosable) }}</span></p>
                    <div class="grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                        @foreach ($choosable as $m)
                            <label class="flex items-center gap-1.5"><input type="checkbox" name="modules[]" value="{{ $m['code'] }}" @checked($has === null || in_array($m['code'], $has, true)) @disabled(! $canEdit)> {{ $m['label'] }}</label>
                        @endforeach
                    </div>
                    @if ($canEdit)
                        <label class="mt-2 flex items-center gap-1.5 text-xs"><input type="checkbox" name="apply" value="1"> {{ __('platform.plan_modules_apply') }}</label>
                        <x-ui.button tone="secondary" type="submit" class="mt-2">{{ __('platform.save') }}</x-ui.button>
                    @endif
                </form>
            @endforeach
        </div>
    </section>

    @if ($canEdit)
        <section class="{{ $card }} mt-4" data-platform-plan-new>
            <h2 class="mb-3 font-semibold">{{ __('platform.plan_new') }}</h2>
            <form method="POST" action="{{ route('platform.plan.store') }}" class="grid gap-3 sm:grid-cols-3 xl:grid-cols-5">
                @csrf
                <label class="text-sm">{{ __('platform.plan_code') }}<input name="code" required maxlength="32" pattern="[A-Za-z0-9_\-]+" value="{{ old('code') }}" class="{{ $field }}"></label>
                <label class="text-sm">{{ __('platform.plan_name_en') }}<input name="name_en" required maxlength="80" value="{{ old('name_en') }}" class="{{ $field }}"></label>
                <label class="text-sm">{{ __('platform.plan_name_bn') }}<input name="name_bn" maxlength="80" value="{{ old('name_bn') }}" class="{{ $field }}"></label>
                <label class="text-sm">{{ __('platform.col_price') }}<input name="monthly_price" required inputmode="decimal" value="{{ old('monthly_price') }}" class="{{ $field }} text-right"></label>
                <label class="text-sm">{{ __('platform.plan_yearly') }}<input name="yearly_price" inputmode="decimal" value="{{ old('yearly_price') }}" class="{{ $field }} text-right"></label>
                <label class="text-sm">{{ __('platform.col_people') }}<input name="max_users" required inputmode="numeric" value="{{ old('max_users', 3) }}" class="{{ $field }} text-right"></label>
                <label class="text-sm">{{ __('platform.col_branches') }}<input name="max_branches" required inputmode="numeric" value="{{ old('max_branches', 1) }}" class="{{ $field }} text-right"></label>
                <label class="text-sm">{{ __('platform.col_storage') }}<input name="storage_mb" required inputmode="numeric" value="{{ old('storage_mb', 1024) }}" class="{{ $field }} text-right"></label>
                <label class="text-sm">{{ __('platform.col_trial') }}<input name="trial_days" required inputmode="numeric" value="{{ old('trial_days', 14) }}" class="{{ $field }} text-right"></label>
                <div class="flex items-end"><x-ui.button type="submit">{{ __('platform.plan_add') }}</x-ui.button></div>
            </form>
        </section>
    @endif
    @include('platform._audit', ['actions' => ['plan']])
</x-layouts.app>
