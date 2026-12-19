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
        'extra_branch_price' => [__('platform.plan_extra_branch'), 'decimal'], 'extra_company_price' => [__('platform.plan_extra_company'), 'decimal'], 'extra_storage_gb_price' => [__('platform.storage.extra_gb_price'), 'decimal'],
        'vat_percent' => [__('platform.plan_vat'), 'decimal'],
        'max_users' => [__('platform.col_people'), 'numeric'], 'max_branches' => [__('platform.col_branches'), 'numeric'],
        'max_companies' => [__('platform.col_companies'), 'numeric'],
        'storage_mb' => [__('platform.col_storage'), 'numeric'], 'trial_days' => [__('platform.col_trial'), 'numeric'],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.plans') }}</x-slot:title>
    @include('platform._nav')

    {{-- ⭐ মালিক, ১৬ ডিসেম্বর ২০২৬: বাক্সগুলো ছোট, "চালু রাখুন" আর সংরক্ষণ ⋮ অ্যাকশনে, উপরে এক-লাইনের বার আর তার ভিতরেই "+ নতুন প্ল্যান"।
         ⓘ সারিতে কেবল পড়া; বদলাতে ⋮ → সম্পাদনা — ঐ প্ল্যানের ছোট ঘরের প্যানেল খোলে --}}
    @php
        $money = fn ($v) => $v === null ? '—' : \App\Core\Support\Money::format((string) $v);
        $planColumns = [
            ['key' => 'plan', 'label' => __('platform.col_plan'), 'render' => fn ($p) => new \Illuminate\Support\HtmlString('<span class="font-medium">'.e($p->name()).'</span><span class="block text-xs text-(--color-ink-muted)">'.e($p->code).($p->for_bn ? ' · '.e($p->for_bn) : '').'</span>')],
        ];
        // ⓘ তালিকায় কেবল মূল ছয়টা ঘর — সেটআপ ফি, VAT, বাড়তি ব্যবহারকারী/শাখার দাম ⋮ → সম্পাদনায় (পাতা যেন চাপা না হয়)
        foreach (array_intersect_key($cols, array_flip(['monthly_price', 'yearly_price', 'max_users', 'max_branches', 'max_companies', 'storage_mb', 'trial_days'])) as $name => [$label, $mode]) {
            $planColumns[] = ['key' => $name, 'label' => $label, 'numeric' => true, 'width' => '7rem',
                'render' => fn ($p) => $mode === 'decimal' ? $money($p->getAttribute($name)) : ($p->getAttribute($name) ?? '—')];
        }
        // ⭐ সীমায় পৌঁছালে কী হয় — থামবে বা বিলে (CO, মালিকের OK ২০ ডিসেম্বর ২০২৬; [[PlatformLimits]])
        $planColumns[] = ['key' => 'limit_mode', 'label' => __('platform.limit_mode'), 'width' => '8rem',
            'render' => fn ($p) => __('platform.limit_modes.'.($p->limit_mode ?? 'block'))];
        $planColumns[] = ['key' => 'active', 'label' => __('platform.plan_active'), 'width' => '6rem', 'render' => fn ($p) => new \Illuminate\Support\HtmlString(view('platform.cells.plans-1', ['t' => $p->is_active ? 'success' : 'draft', 'l' => $p->is_active ? __('platform.plan_active') : __('platform.plan_hidden')])->render())];
        $mini = 'mt-1 h-8 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-right text-sm tabular-nums';
    @endphp

    @if ($canEdit)
        @component('platform._new-panel', ['id' => 'new-plan', 'title' => __('platform.plan_new'), 'open' => $errors->any() && old('code')])
            <form method="POST" action="{{ route('platform.plan.store') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <label class="w-28 text-xs">{{ __('platform.plan_code') }}<input name="code" required maxlength="32" pattern="[A-Za-z0-9_\-]+" value="{{ old('code') }}" class="{{ $mini }} text-left"></label>
                <label class="w-44 text-xs">{{ __('platform.plan_name_en') }}<input name="name_en" required maxlength="80" value="{{ old('name_en') }}" class="{{ $mini }} text-left"></label>
                <label class="w-44 text-xs">{{ __('platform.plan_name_bn') }}<input name="name_bn" maxlength="80" value="{{ old('name_bn') }}" class="{{ $mini }} text-left"></label>
                <label class="w-28 text-xs">{{ __('platform.col_price') }}<input name="monthly_price" required inputmode="decimal" value="{{ old('monthly_price') }}" class="{{ $mini }}"></label>
                <label class="w-28 text-xs">{{ __('platform.plan_yearly') }}<input name="yearly_price" inputmode="decimal" value="{{ old('yearly_price') }}" class="{{ $mini }}"></label>
                <label class="w-28 text-xs">{{ __('platform.col_people') }}<input name="max_users" required inputmode="numeric" value="{{ old('max_users', 3) }}" class="{{ $mini }}"></label>
                <label class="w-28 text-xs">{{ __('platform.col_branches') }}<input name="max_branches" required inputmode="numeric" value="{{ old('max_branches', 1) }}" class="{{ $mini }}"></label>
                <label class="w-28 text-xs">{{ __('platform.col_companies') }}<input name="max_companies" inputmode="numeric" value="{{ old('max_companies', 1) }}" class="{{ $mini }}"></label>
                <label class="w-36 text-xs">{{ __('platform.limit_mode') }}<select name="limit_mode" class="{{ $mini }} text-left">
                    @foreach (\App\Core\Platform\PlatformLimits::MODES as $mode)<option value="{{ $mode }}" @selected(old('limit_mode') === $mode)>{{ __('platform.limit_modes.'.$mode) }}</option>@endforeach</select></label>
                <label class="w-28 text-xs">{{ __('platform.col_storage') }}<input name="storage_mb" required inputmode="numeric" value="{{ old('storage_mb', 1024) }}" class="{{ $mini }}"></label>
                <label class="w-28 text-xs">{{ __('platform.col_trial') }}<input name="trial_days" required inputmode="numeric" value="{{ old('trial_days', 14) }}" class="{{ $mini }}"></label>
                <div><x-ui.button type="submit">{{ __('platform.plan_add') }}</x-ui.button></div>
            </form>
        @endcomponent

        @foreach ($plans as $p)
            @component('platform._new-panel', ['id' => 'edit-plan-'.$p->id, 'title' => __('platform.plan_edit', ['name' => $p->name()])])
                <form method="POST" action="{{ route('platform.plan.update', $p) }}" class="flex flex-wrap items-end gap-3" data-plan-edit="{{ $p->code }}">
                    @csrf @method('PUT')
                    <input type="hidden" name="description_bn" value="{{ $p->description_bn }}">
                    @foreach ($cols as $name => [$label, $mode])
                        <label class="w-28 text-xs">{{ $label }}<input name="{{ $name }}" inputmode="{{ $mode }}" value="{{ $p->getAttribute($name) }}" class="{{ $mini }}"></label>
                    @endforeach
                    <label class="w-36 text-xs">{{ __('platform.limit_mode') }}<select name="limit_mode" class="{{ $mini }} text-left">
                        @foreach (\App\Core\Platform\PlatformLimits::MODES as $mode)<option value="{{ $mode }}" @selected(($p->limit_mode ?? 'block') === $mode)>{{ __('platform.limit_modes.'.$mode) }}</option>@endforeach</select></label>
                    <label class="w-28 text-xs">{{ __('platform.plan_active') }}<select name="is_active" class="{{ $mini }} text-left">
                        <option value="1" @selected($p->is_active)>{{ __('platform.plan_active') }}</option><option value="0" @selected(! $p->is_active)>{{ __('platform.plan_hidden') }}</option></select></label>
                    <div class="col-span-2 flex items-end sm:col-span-5 xl:col-span-11"><x-ui.button type="submit">{{ __('platform.save') }}</x-ui.button></div>
                </form>
            @endcomponent
        @endforeach
    @endif

    <section data-platform-plans>
        <x-ui.filter-layout :filters="$filters" form="list-form">
        <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :sort="\App\Core\ListFilter\ListSort::labels(['code', 'amount_low', 'amount_high', 'newest'])" :facets="$filters" :columns="$planColumns">
                    <x-slot:start><h1 data-page-title class="text-base font-semibold whitespace-nowrap">{{ __('platform.plans') }}</h1></x-slot:start>
                    @if ($canEdit)
                        <x-slot:end><x-ui.button tone="primary" icon="plus" href="#new-plan">{{ __('platform.plan_new') }}</x-ui.button></x-slot:end>
                    @endif
                </x-ui.toolbar>
            </form>
            <x-ui.table :rows="$plans" :columns="$planColumns" :empty="__('platform.dash.none')"
                        :row-menu="fn ($p) => view('platform._plan-row-menu', ['p' => $p, 'canEdit' => $canEdit])" />
        </div>
        </x-ui.filter-layout>
        <div class="mt-3"><x-ui.pager :rows="$plans" /></div>
        <x-ui.list-totals :rows="$plans" :columns="$planColumns" />
    </section>

    {{-- ⭐ প্ল্যানের সুবিধা — কোন মডিউল কোন প্ল্যানে (১৫ ডিসেম্বর ২০২৬); সব টিক = সব মডিউল --}}
    <section class="{{ $card }} mt-4" data-platform-plan-modules>
        <h2 class="mb-1 font-semibold">{{ __('platform.plan_modules') }}</h2>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('platform.plan_modules_note') }}</p>
        <div class="grid gap-3 lg:grid-cols-2 2xl:grid-cols-4">
            @foreach ($plans as $p)
                @php $has = $p->modules === null ? null : (array) $p->modules; @endphp
                <form id="modules-{{ $p->id }}" method="POST" action="{{ route('platform.plan.modules', $p) }}" class="scroll-mt-24 rounded-(--radius-field) border border-(--color-border) p-3 target:ring-2 target:ring-(--color-brand-400)">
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

    @include('platform._audit', ['actions' => ['plan']])
</x-layouts.app>
