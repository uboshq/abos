{{-- ⭐ বিউটি — দলের বুকিং (বিয়ে/অনুষ্ঠান; [[GroupBookingController]]): কয়েকজন অতিথি এক বুকিংয়ে, জমার পে-লিংক, বিল একসাথে বা ভাগে --}}
@php
    use Carbon\CarbonImmutable;
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use App\Modules\Beauty\Support\Lists\GroupListFilters;
    use Illuminate\Support\HtmlString;

    $bn = app()->getLocale() === 'bn';
    $svcName = fn ($s) => $s === null ? '' : (string) ($bn && $s->name_bn ? $s->name_bn : $s->name_en);
    $payLinks = app(\App\Modules\Beauty\Services\Digital\PayLinks::class);
    $svc = $services->keyBy('id');
    $pros = $professionals->keyBy('id');
    $local = fn ($raw) => $raw ? CarbonImmutable::parse((string) $raw, 'UTC')->setTimezone($tz) : null;
    $columns = [
        ['key' => 'group', 'label' => __('beauty::foh.group.group_name'), 'width' => '12rem', 'render' => fn ($a) => (string) $a->group_name],
        ['key' => 'contact', 'label' => __('beauty::foh.group.contact'), 'width' => '12rem', 'render' => fn ($a) => $a->customer_id
            ? trim(($customers->get($a->customer_id)?->name() ?? '').' · '.($customers->get($a->customer_id)?->phone ?? ''), ' ·') : '—'],
        ['key' => 'start', 'label' => __('beauty::foh.group.start'), 'width' => '9rem', 'render' => fn ($a) => $local($a->getRawOriginal('starts_at'))?->format('d/m H:i')
            .' · '.__('beauty::foh.group.mode_is.'.($a->group_mode ?: 'sequential'))],
        ['key' => 'guests', 'label' => __('beauty::foh.group.guests'), 'width' => '18rem', 'render' => fn ($a) => new HtmlString(collect($lines->get($a->id, []))
            ->map(fn ($l) => '<span class="block" data-group-guest>'.e((string) $l->guest_name).' — '.e($svcName($svc->get($l->service_id)))
                .($l->professional_id ? ' · '.e((string) ($pros->get($l->professional_id)?->display_name ?? '')) : '')
                .($l->sales_invoice_id ? ' <span class="text-(--color-success)">✓ '.e(__('beauty::foh.group.billed')).'</span>' : '').'</span>')->implode(''))],
        // ⓘ ওয়েবের জমা এসেছে কিন্তু বুকিং নিশ্চিত হয়নি — কারণটা অবস্থার ঘরেই (আগে পে-লিংকের ফর্মের মাথায় ছিল)
        ['key' => 'state', 'label' => __('beauty::foh.group.state'), 'width' => '10rem', 'render' => function ($a) use ($payLinks) {
            $trouble = $payLinks->confirmTrouble((int) $a->id);

            return $trouble === null ? __('beauty::foh.today.state_is.'.$a->state) : new HtmlString(e(__('beauty::foh.today.state_is.'.$a->state))
                .'<span class="block text-xs text-(--color-danger)" role="alert" data-deposit-not-confirmed="'.$a->id.'">'
                .e(__('beauty::pay.desk.confirm_failed', ['reason' => $trouble === \App\Modules\Beauty\Services\Digital\PayLinks::HOLD_LAPSED ? __('beauty::pay.desk.hold_lapsed') : $trouble])).'</span>');
        }],
    ];
    // ⭐ সারির ⋮ (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে সারির ভেতরে বোতাম আর পে-লিংকের ফর্ম ছিল; এখন এক মেনুতে ([[foh.group._actions]])
    $rowMenu = fn ($a) => view('beauty::foh.group._actions', ['a' => $a]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.group') }}</x-slot:title>
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    <x-ui.errors />

    <section id="group-add" data-boxed data-group-add class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-1 font-semibold">{{ __('beauty::foh.group.add_title') }}</h2>
        <p class="mb-3 text-(--color-ink-muted)">{{ __('beauty::foh.group.add_hint') }}</p>
        <form method="POST" action="{{ route('beauty.group.store') }}" class="space-y-3">
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            <div class="grid items-end gap-3 sm:grid-cols-4">
                <x-ui.field name="group_name" :label="__('beauty::foh.group.group_name')" :value="old('group_name')" required />
                <x-ui.field name="phone" :label="__('beauty::foh.group.phone')" :value="old('phone')" inputmode="tel" required />
                <x-ui.field name="name" :label="__('beauty::foh.group.name')" :value="old('name')" />
                <x-ui.select name="mode" :label="__('beauty::foh.group.mode')" :options="collect(\App\Modules\Beauty\Http\Controllers\GroupBookingController::MODES)->mapWithKeys(fn ($m) => [$m => __('beauty::foh.group.mode_is.'.$m)])->all()" :selected="old('mode', 'together')" required />
                <label>{{ __('beauty::foh.group.date') }} <x-ui.date name="date" :value="old('date', now($tz)->toDateString())" required /></label>
                <x-ui.field name="time" type="time" :label="__('beauty::foh.group.time')" :value="old('time', '10:00')" required />
                <div class="sm:col-span-2"><x-ui.field name="notes" :label="__('beauty::foh.group.notes')" :value="old('notes')" /></div>
            </div>
            <div data-group-guests class="space-y-2">
                <h3 class="font-semibold">{{ __('beauty::foh.group.guests') }}</h3>
                @for ($i = 0; $i < \App\Modules\Beauty\Http\Controllers\GroupBookingController::MAX_GUESTS; $i++)
                    <div class="grid items-end gap-3 sm:grid-cols-3">
                        <x-ui.field :name="'guests['.$i.'][guest_name]'" :id="'guest-'.$i" :label="__('beauty::foh.group.guest')" :value="old('guests.'.$i.'.guest_name')" />
                        <x-ui.select :name="'guests['.$i.'][service_id]'" :id="'guest-svc-'.$i" :label="__('beauty::foh.group.service')"
                                     :options="$services->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$svcName($s)])->all()" :selected="old('guests.'.$i.'.service_id')" placeholder="—" />
                        <x-ui.select :name="'guests['.$i.'][professional_id]'" :id="'guest-pro-'.$i" :label="__('beauty::foh.group.professional')"
                                     :options="$professionals->pluck('display_name', 'id')->all()" :selected="old('guests.'.$i.'.professional_id')" :placeholder="__('beauty::foh.group.any_pro')" />
                    </div>
                @endfor
            </div>
            <x-ui.button type="submit" tone="primary" icon="plus">{{ __('beauty::foh.group.save') }}</x-ui.button>
        </form>
    </section>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::foh.group.list_title')">
    <div data-boxed data-group-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::foh.group.list_title')" :count="(string) $rows->total()" :columns="$columns"
                :search-placeholder="__('beauty::list.search.group')"
                :sort="\App\Core\ListFilter\ListSort::labels(array_keys(GroupListFilters::SORTS))"
                :facets="$filters" view>
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" href="#group-add">{{ __('beauty::foh.group.add_title') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::foh.group.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
            :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
