{{-- ⭐ বিউটি B2 — অপেক্ষার তালিকা ([[WaitlistController]]): যোগ, "অপেক্ষায়" তালিকা, এক ক্লিকে বুকিং --}}
@php
    use Carbon\CarbonImmutable;
    use App\Modules\Beauty\Support\Lists\WaitlistListFilters;
    use Illuminate\Support\HtmlString;

    $bn = app()->getLocale() === 'bn';
    $svcName = fn ($s) => $s === null ? '' : (string) ($bn && $s->name_bn ? $s->name_bn : $s->name_en);
    $svc = $services->keyBy('id');
    $pros = $professionals->keyBy('id');
    $local = fn ($raw) => $raw ? CarbonImmutable::parse((string) $raw, 'UTC')->setTimezone($tz) : null;
    $columns = [
        ['key' => 'customer', 'label' => __('beauty::foh.waitlist.customer'), 'width' => '12rem', 'render' => fn ($w) => $w->customer_id
            ? trim(($customers->get($w->customer_id)?->name() ?? '').' · '.($customers->get($w->customer_id)?->phone ?? ''), ' ·') : '—'],
        ['key' => 'service', 'label' => __('beauty::foh.waitlist.service'), 'width' => '12rem', 'render' => fn ($w) => $svcName($svc->get($w->service_id))
            .($w->professional_id ? ' · '.($pros->get($w->professional_id)?->display_name ?? '') : '')],
        ['key' => 'range', 'label' => __('beauty::foh.waitlist.range'), 'width' => '14rem', 'render' => fn ($w) => $local($w->getRawOriginal('wanted_from'))?->format('d/m H:i')
            .' – '.$local($w->getRawOriginal('wanted_to'))?->format('d/m H:i')],
        ['key' => 'state', 'label' => __('beauty::foh.waitlist.state'), 'width' => '12rem', 'render' => fn ($w) => new HtmlString(
            '<span data-waitlist-state="'.e($w->state).'">'.e(__('beauty::foh.waitlist.state_is.'.$w->state)).'</span>'
            .($offers->has($w->id) ? ' <span class="text-(--color-ink-muted)">'.e(__('beauty::foh.waitlist.offered', ['at' => $local($offers->get($w->id)->getRawOriginal('slot_from'))?->format('d/m H:i')])).'</span>' : ''))],
    ];
    // ⭐ সারির ⋮ (মালিকের আদেশ, 19 ডিসেম্বর 2026) — প্রস্তাবিত সময় থাকলে সেটাই, নইলে চাওয়া সময়ের শুরু
    $rowMenu = function ($w) use ($offers, $local, $customers) {
        $at = $offers->has($w->id) ? $local($offers->get($w->id)->getRawOriginal('slot_from')) : $local($w->getRawOriginal('wanted_from'));

        return view('beauty::foh.waitlist._actions', ['w' => $w, 'at' => $at, 'pro' => $offers->get($w->id)?->professional_id,
            'name' => (string) ($customers->get($w->customer_id)?->name() ?? '—')]);
    };
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.waitlist') }}</x-slot:title>
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    <x-ui.errors />

    <section id="waitlist-add" data-boxed data-waitlist-add class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::foh.waitlist.add_title') }}</h2>
        <form method="POST" action="{{ route('beauty.waitlist.store') }}" class="grid items-end gap-3 sm:grid-cols-4">
            @csrf
            <x-ui.field name="phone" :label="__('beauty::foh.waitlist.phone')" :value="old('phone')" inputmode="tel" required />
            <x-ui.field name="name" :label="__('beauty::foh.waitlist.name')" :value="old('name')" />
            <x-ui.select name="service_id" :label="__('beauty::foh.waitlist.service')" :options="$services->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$svcName($s)])->all()" :selected="old('service_id')" placeholder="—" required />
            <x-ui.select name="professional_id" :label="__('beauty::foh.waitlist.professional')" :options="$professionals->pluck('display_name', 'id')->all()" :selected="old('professional_id')" :placeholder="__('beauty::foh.waitlist.any_pro')" />
            <label>{{ __('beauty::foh.waitlist.date') }} <x-ui.date name="date" :value="old('date', now($tz)->toDateString())" required /></label>
            <label>{{ __('beauty::foh.waitlist.date_to') }} <x-ui.date name="date_to" :value="old('date_to')" /></label>
            <x-ui.field name="from" type="time" :label="__('beauty::foh.waitlist.from')" :value="old('from', '10:00')" required />
            <x-ui.field name="to" type="time" :label="__('beauty::foh.waitlist.to')" :value="old('to', '20:00')" required />
            <div class="sm:col-span-3"><x-ui.field name="note" :label="__('beauty::foh.waitlist.note')" :value="old('note')" /></div>
            <x-ui.button type="submit" tone="primary" icon="plus">{{ __('beauty::foh.waitlist.add') }}</x-ui.button>
        </form>
    </section>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::menu.waitlist')">
    <div data-boxed data-waitlist-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::menu.waitlist')" :count="(string) $rows->total()" :columns="$columns"
                :search-placeholder="__('beauty::guest.search')"
                :sort="\App\Core\ListFilter\ListSort::labels(array_keys(WaitlistListFilters::SORTS))"
                :facets="$filters" view>
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" href="#waitlist-add">{{ __('beauty::foh.waitlist.add_title') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::foh.waitlist.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
            :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
