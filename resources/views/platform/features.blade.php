{{-- ⭐ প্ল্যাটফর্ম › ফিচার চালু-বন্ধ — নতুন জিনিস আগে কয়েকটা কোম্পানিতে, তারপর সবাই (১৬ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.feat.title') }}</x-slot:title>
    @include('platform._nav')
    @php
        $featColumns = [
            ['key' => 'key', 'label' => __('platform.feat.key'), 'width' => '12rem', 'render' => fn ($f) => new \Illuminate\Support\HtmlString('<span class="font-mono text-xs">'.e($f->key).'</span>')],
            ['key' => 'name', 'label' => __('platform.feat.name'), 'wrap' => true, 'render' => fn ($f) => new \Illuminate\Support\HtmlString(e($f->name).($f->description ? '<span class="block text-xs text-(--color-ink-muted)">'.e($f->description).'</span>' : ''))],
            ['key' => 'default', 'label' => __('platform.feat.default'), 'width' => '9rem', 'render' => fn ($f) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render(
                '<x-ui.badge :tone="$t">{{ $l }}</x-ui.badge>', ['t' => $f->default_on ? 'success' : 'draft', 'l' => $f->default_on ? __('platform.feat.on_all') : __('platform.feat.off_all')]))],
            ['key' => 'own', 'label' => __('platform.feat.own'), 'width' => '12rem', 'render' => fn ($f) => __('platform.feat.own_n', ['on' => (int) ($counts[$f->id]->on_n ?? 0), 'n' => (int) ($counts[$f->id]->n ?? 0)])],
        ];
        $canPlans = auth()->user()->can('platform.plans');
    @endphp
    @if ($canPlans)
        @component('platform._new-panel', ['id' => 'new-feature', 'title' => __('platform.feat.new'), 'open' => $errors->any()])
            <form method="POST" action="{{ route('platform.features.store') }}" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5 items-end">@csrf
                <label class="block text-sm">{{ __('platform.feat.key') }}<input name="key" required maxlength="48" pattern="[A-Za-z0-9_\-]+" placeholder="new_pos_screen" class="{{ $field }} font-mono"></label>
                <label class="block text-sm">{{ __('platform.feat.name') }}<input name="name" required maxlength="191" class="{{ $field }}"></label>
                <label class="block text-sm">{{ __('platform.legal.body') }}<input name="description" maxlength="500" class="{{ $field }}"></label>
                <label class="block text-sm">{{ __('platform.feat.default') }}<select name="default_on" class="{{ $field }}"><option value="0">{{ __('platform.feat.off_all') }}</option><option value="1">{{ __('platform.feat.on_all') }}</option></select></label>
                <x-ui.button type="submit">{{ __('platform.feat.add') }}</x-ui.button>
            </form>
        @endcomponent
    @endif
    @include('platform._listpage', ['barTitle' => __('platform.feat.title'), 'columns' => $featColumns, 'rows' => $features, 'sortKeys' => ['code', 'name_az', 'newest'],
        'new' => $canPlans ? [__('platform.feat.new'), '#new-feature'] : null,
        'rowMenu' => $canPlans ? fn ($f) => view('platform._row-post', ['items' => [[$f->default_on ? __('platform.feat.off_all') : __('platform.feat.on_all'), route('platform.features.default', $f->id), 'refresh']]]) : null])
    @include('platform._audit', ['actions' => ['feature']])
</x-layouts.app>
