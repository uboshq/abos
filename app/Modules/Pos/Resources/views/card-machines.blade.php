{{--
    ⭐ কার্ড মেশিন (ECR) — রিটেইল › সেটিং (মালিক, ৩১ ডিসেম্বর ২০২৬; [[CardMachineController]])। EMI প্ল্যানের পাতার একই ছাঁচ।
    ⛔ গোপন চাবি এই তালিকায় নেই; বানানোর পরে একবার, বদলের পাতায়।
--}}
@php
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'name', 'label' => __('pos::card_machine.name'), 'render' => fn ($m) => new HtmlString('<a href="'.e(route('pos.card_machines.edit', $m)).'" class="font-medium text-(--color-link) hover:underline">'.e((string) $m->name).'</a>')],
        ['key' => 'method', 'label' => __('pos::card_machine.method'), 'render' => fn ($m) => (string) $m->paymentMethod?->name()],
        ['key' => 'driver', 'label' => __('pos::card_machine.driver'), 'render' => fn ($m) => __('pos::card_machine.driver_'.$m->driver)],
        ['key' => 'ref', 'label' => __('pos::card_machine.ref'), 'render' => fn ($m) => $m->terminal_ref ?? '—'],
        ['key' => 'state', 'label' => __('pos::card_machine.state'), 'render' => fn ($m) => new HtmlString($m->is_active
            ? '<span class="rounded-full bg-(--color-badge-success-bg) px-2 py-0.5 text-xs font-semibold text-(--color-badge-success-ink)">'.e(__('pos::card_machine.on')).'</span>'
            : '<span class="rounded-full bg-(--color-badge-draft-bg) px-2 py-0.5 text-xs font-semibold text-(--color-badge-draft-ink)">'.e(__('pos::card_machine.off')).'</span>')],
    ];
    $menuOf = function ($m): array {
        $items = [\App\Core\Support\RowMenu::head($m->name, __($m->is_active ? 'pos::card_machine.on' : 'pos::card_machine.off')), \App\Core\Support\RowMenu::group('work')];
        $items[] = ['label' => __('pos::card_machine.edit'), 'icon' => 'edit', 'url' => route('pos.card_machines.edit', $m), 'peek' => false];
        $items[] = $m->is_active
            ? ['label' => __('pos::card_machine.turn_off'), 'icon' => 'x', 'url' => route('pos.card_machines.toggle', $m), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('pos::card_machine.turn_off')]
            : ['label' => __('pos::card_machine.turn_on'), 'icon' => 'star', 'url' => route('pos.card_machines.toggle', $m), 'method' => 'POST', 'tone' => 'success'];
        if (auth()->user()?->can('governance.audit.view') && \Illuminate\Support\Facades\Route::has('governance.audit.index')) {
            $items[] = \App\Core\Support\RowMenu::group('look');
            $items[] = ['label' => __('core.row_menu.history'), 'icon' => 'clock', 'url' => route('governance.audit.index', ['q' => $m->name]), 'peek' => false];
        }

        return $items;
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::card_machine.title') }}</x-slot:title>

    <x-ui.page-header :title="__('pos::card_machine.title')" :subtitle="__('pos::card_machine.lead')" />

    <div class="space-y-4" data-card-machines>
        <x-ui.errors />
        <x-ui.saved flush />

        <section id="machine-add" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-base font-semibold">{{ __('pos::card_machine.add') }}</h2>
            @if ($methods->isEmpty())
                <p class="text-sm text-(--color-ink-muted)" data-machine-no-card>{{ __('pos::emi.no_card') }}</p>
            @else
                <form method="POST" action="{{ route('pos.card_machines.store') }}" class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-5" data-machine-add>
                    @csrf
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::card_machine.name') }}
                <input name="name" value="{{ old('name') }}" required maxlength="60" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::card_machine.method') }}
                <select name="payment_method_id" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    @foreach ($methods as $method)
                        <option value="{{ $method->id }}" @selected((int) old('payment_method_id') === $method->id)>{{ $method->name() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::card_machine.driver') }}
                <select name="driver" required class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                    @foreach ($drivers as $driver)
                        <option value="{{ $driver }}" @selected(old('driver') === $driver)>{{ __('pos::card_machine.driver_'.$driver) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::card_machine.ref') }}
                <input name="terminal_ref" value="{{ old('terminal_ref') }}" maxlength="40" autocomplete="off" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal tabular-nums">
            </label>
            <x-ui.button type="submit" tone="primary">{{ __('pos::card_machine.add') }}</x-ui.button>
                </form>
                <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('pos::card_machine.binds') }}</p>
            @endif
        </section>

        <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('pos::card_machine.noun')">
            <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <form id="list-form" method="GET" class="contents">
                    <x-ui.toolbar :title="__('pos::card_machine.title')" :count="(string) $machines->total()" :columns="$columns" :search-placeholder="__('pos::card_machine.search')" :facets="$filters"
                        :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'newest', 'oldest'])">
                        @if ($methods->isNotEmpty())
                            <x-slot:actions>
                                <x-ui.button href="#machine-add" tone="primary" icon="plus" data-machine-new>{{ __('pos::card_machine.add') }}</x-ui.button>
                            </x-slot:actions>
                        @endif
                    </x-ui.toolbar>
                </form>
                <x-ui.table :empty="__('pos::card_machine.none')" :rows="$machines" :columns="$columns" :compact="\App\Core\Support\Ui::compact()"
                    :view-url="fn ($m) => route('pos.card_machines.edit', $m)"
                    :row-attributes="fn ($m) => ['data-card-machine' => $m->id]"
                    :row-menu="fn ($m) => view('pos::partials.row-menu', ['items' => $menuOf($m)])" />
                <x-ui.list-totals :rows="$machines" :columns="$columns" />
                <x-ui.pager :rows="$machines" />
            </div>
        </x-ui.filter-layout>
    </div>
</x-layouts.app>
