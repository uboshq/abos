{{-- ⭐ প্ল্যাটফর্ম › আইনি কাগজ — শর্তাবলি, গোপনীয়তা, DPA, SLA; সংস্করণ আর কতজন মেনেছে (১৫ ডিসেম্বর ২০২৬, ধাপ B) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.legal.title') }}</x-slot:title>
    @include('platform._nav')
    @php
        $legalColumns = [
            ['key' => 'kind', 'label' => __('platform.legal.kind'), 'width' => '10rem', 'render' => fn ($d) => __('platform.legal.kinds.'.$d->kind)],
            ['key' => 'version', 'label' => __('platform.legal.version'), 'width' => '6rem', 'render' => fn ($d) => $d->version],
            ['key' => 'title', 'label' => __('platform.legal.doc_title'), 'wrap' => true, 'render' => fn ($d) => new \Illuminate\Support\HtmlString('<details><summary class="cursor-pointer">'.e($d->title).'</summary><div class="mt-2 whitespace-pre-line text-xs">'.e($d->body).'</div></details>')],
            ['key' => 'effective_on', 'label' => __('platform.legal.effective_on'), 'width' => '9rem', 'render' => fn ($d) => \Illuminate\Support\Carbon::parse($d->effective_on)->translatedFormat('j M Y')],
            ['key' => 'accepted', 'label' => __('platform.legal.accepted'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($d) => (int) ($accepted[$d->id] ?? 0)],
        ];
        $canPlans = auth()->user()->can('platform.plans');
    @endphp
    @if ($canPlans)
        @component('platform._new-panel', ['id' => 'new-doc', 'title' => __('platform.legal.add'), 'open' => $errors->any()])
            <form method="POST" action="{{ route('platform.legal.store') }}" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4 items-end">
                    @csrf
                    <label class="block text-sm">{{ __('platform.legal.kind') }}<select name="kind" class="{{ $field }}">@foreach ($kinds as $k)<option value="{{ $k }}">{{ __('platform.legal.kinds.'.$k) }}</option>@endforeach</select></label>
                    <label class="block text-sm">{{ __('platform.legal.version') }}<input name="version" required maxlength="24" placeholder="1.0" class="{{ $field }}"></label>
                    <label class="block text-sm">{{ __('platform.legal.doc_title') }}<input name="title" required maxlength="191" class="{{ $field }}"></label>
                    <label class="block text-sm">{{ __('platform.legal.effective_on') }}<input type="date" name="effective_on" required value="{{ today()->toDateString() }}" class="{{ $field }}"></label>
                    <label class="block text-sm sm:col-span-2 xl:col-span-4">{{ __('platform.legal.body') }}<textarea name="body" required rows="5" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2"></textarea></label>
                    <x-ui.button type="submit">{{ __('platform.legal.add') }}</x-ui.button>
                </form>
        @endcomponent
    @endif
    @include('platform._listpage', ['barTitle' => __('platform.legal.title'), 'columns' => $legalColumns, 'rows' => $docs, 'sortKeys' => ['newest', 'oldest', 'name_az'],
        'empty' => __('platform.legal.none'), 'new' => $canPlans ? [__('platform.legal.add'), '#new-doc'] : null])
    @include('platform._audit', ['actions' => ['legal']])
</x-layouts.app>
