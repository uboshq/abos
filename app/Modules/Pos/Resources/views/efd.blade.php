{{--
    ⭐ EFD / SDC সংযোগ (NBR) — উপরে যন্ত্র (শাখা/কাউন্টার ধরে), নিচে প্রতিটা বিলের পাঠানোর লগ (মালিক, ১৭ ডিসেম্বর ২০২৬; [[EfdController]])।
    ⓘ Alpine নেই — সাধারণ ফর্ম, তাই CSP-নিরাপদ।
    ⭐ ২০ ডিসেম্বর ২০২৬ (CO): তালিকা নিয়মের ছাঁচে — যন্ত্র আর লগ দুটোই x-ui.table, ⋮ (চালু/বন্ধ; বিল, আবার পাঠানো, ইতিহাস),
      লগে অবস্থার ছাঁকনি, খোঁজা, সাজানো, সর্বমোট টাকা, পাতা।
--}}
@php
    use Illuminate\Support\HtmlString;

    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 2);
    $field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal';
    $deviceColumns = [
        ['key' => 'device_no', 'label' => __('pos::efd.device_no'), 'render' => fn ($d) => new HtmlString('<span class="font-semibold tabular-nums">'.e($d->device_no).'</span>')],
        ['key' => 'name', 'label' => __('pos::efd.name'), 'render' => fn ($d) => (string) $d->name],
        ['key' => 'branch', 'label' => __('pos::efd.branch'), 'render' => fn ($d) => (string) $d->branch?->name()],
        ['key' => 'till', 'label' => __('pos::efd.till'), 'render' => fn ($d) => $d->till?->name() ?? __('pos::efd.whole_branch')],
        ['key' => 'driver', 'label' => __('pos::efd.driver'), 'render' => fn ($d) => __('pos::efd.driver_'.$d->driver)],
        ['key' => 'active', 'label' => __('pos::efd.active'), 'render' => fn ($d) => $d->is_active ? '✓' : '—'],
    ];
    $deviceMenu = fn ($d): array => [
        \App\Core\Support\RowMenu::head($d->device_no, $d->is_active ? '✓' : '—'), \App\Core\Support\RowMenu::group('work'),
        ['label' => __($d->is_active ? 'pos::efd.turn_off' : 'pos::efd.turn_on'), 'icon' => $d->is_active ? 'close' : 'star', 'url' => route('pos.efd_link.toggle', $d->id), 'method' => 'POST', 'tone' => $d->is_active ? 'danger' : 'success'],
    ];
    $sendColumns = [
        ['key' => 'bill', 'label' => __('pos::efd.bill'), 'render' => fn ($s) => $s->invoice
            ? new HtmlString('<a href="'.e(route('sales.invoice.show', $s->sales_invoice_id)).'" class="font-medium tabular-nums text-(--color-link) hover:underline">'.e($s->invoice->document_no).'</a>') : '—'],
        ['key' => 'date', 'label' => __('pos::efd.date'), 'render' => fn ($s) => $s->invoice?->trx_date?->format('d-m-Y')],
        ['key' => 'amount', 'label' => __('pos::efd.amount'), 'numeric' => true, 'total' => 'money', 'render' => fn ($s) => $money($s->invoice?->total ?? 0)],
        ['key' => 'device', 'label' => __('pos::efd.device'), 'render' => fn ($s) => (string) $s->device?->device_no],
        ['key' => 'status', 'label' => __('pos::efd.status'), 'render' => fn ($s) => new HtmlString('<span class="'.($s->status === 'failed' ? 'text-(--color-danger)' : '').'">'.e(__('pos::efd.status_'.$s->status)).'</span>'
            .($s->error ? '<br><span class="text-xs">'.e($s->error).'</span>' : ''))],
        ['key' => 'attempts', 'label' => __('pos::efd.attempts'), 'numeric' => true, 'render' => fn ($s) => $s->attempts],
        ['key' => 'efd_no', 'label' => __('pos::efd.efd_no'), 'render' => fn ($s) => view('pos::partials.efd-record', ['send' => $s, 'canManage' => $canManage])],
    ];
    $sendMenu = function ($s) use ($canManage): array {
        $items = [\App\Core\Support\RowMenu::head((string) $s->invoice?->document_no, __('pos::efd.status_'.$s->status)), \App\Core\Support\RowMenu::group('look')];
        if ($s->invoice) {
            $items[] = ['label' => __('pos::efd.open_bill'), 'icon' => 'eye', 'url' => route('sales.invoice.show', $s->sales_invoice_id), 'peek' => false];
        }
        if (auth()->user()?->can('governance.audit.view') && \Illuminate\Support\Facades\Route::has('governance.audit.index') && $s->invoice) {
            $items[] = ['label' => __('core.row_menu.history'), 'icon' => 'clock', 'url' => route('governance.audit.index', ['q' => $s->invoice->document_no]), 'peek' => false];
        }
        if ($canManage && in_array($s->status, ['failed', 'pending'], true)) {
            $items[] = \App\Core\Support\RowMenu::group('work');
            $items[] = ['label' => __('pos::efd.retry'), 'icon' => 'refresh', 'url' => route('pos.efd_link.retry', $s->id), 'method' => 'POST'];
        }

        return $items;
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::menu.efd_link') }}</x-slot:title>

    <div class="space-y-4" data-efd-link>
        <div>
            <h1 data-page-title class="text-xl font-semibold">{{ __('pos::menu.efd_link') }}</h1>
            <p class="text-sm text-(--color-ink-muted)">{{ __('pos::efd.lead') }}</p>
        </div>

        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <p class="rounded-(--radius-card) border border-(--color-warning) bg-(--color-surface-card) p-3 text-sm" data-efd-manual-note>{{ __('pos::efd.manual_note') }}</p>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-efd-devices>
            <h2 class="mb-3 font-semibold">{{ __('pos::efd.devices_h') }}</h2>
            <x-ui.table :empty="__('pos::efd.no_devices')" :rows="$devices" :columns="$deviceColumns"
                :row-attributes="fn ($d) => ['data-efd-device' => $d->device_no]"
                :row-menu="$canManage ? fn ($d) => view('pos::partials.row-menu', ['items' => $deviceMenu($d)]) : null" />
            <x-ui.list-totals :rows="$devices" :columns="$deviceColumns" />

            @if ($canManage)
                <form method="POST" action="{{ route('pos.efd_link.devices.store') }}" class="mt-4 grid gap-3 border-t border-(--color-border) pt-4 sm:grid-cols-6" data-efd-add>
                    @csrf
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.branch') }}
                        <select name="branch_id" required class="{{ $field }}">
                            @foreach ($branches as $b)
                                <option value="{{ $b->id }}" @selected((int) old('branch_id') === $b->id)>{{ $b->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.till') }}
                        <select name="cash_till_id" class="{{ $field }}">
                            <option value="">{{ __('pos::efd.whole_branch') }}</option>
                            @foreach ($tills as $t)
                                <option value="{{ $t->id }}" @selected((int) old('cash_till_id') === $t->id)>{{ $t->code }} · {{ $t->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.device_no') }}
                        <input name="device_no" value="{{ old('device_no') }}" required maxlength="40" autocomplete="off" class="{{ $field }} tabular-nums">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.name') }}
                        <input name="name" value="{{ old('name') }}" maxlength="80" class="{{ $field }}">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::efd.driver') }}
                        <select name="driver" class="{{ $field }}">
                            @foreach ($drivers as $key)
                                <option value="{{ $key }}">{{ __('pos::efd.driver_'.$key) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('pos::efd.add') }}</x-ui.button></div>
                </form>
            @endif
        </section>

        <div data-efd-log>
            <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('pos::efd.noun')">
                <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                    <form id="list-form" method="GET" class="contents">
                        <x-ui.toolbar :title="__('pos::efd.log_h')" :count="(string) $sends->total()" :columns="$sendColumns" :search-placeholder="__('pos::efd.search')" :facets="$filters"
                            :sort="\App\Core\ListFilter\ListSort::labels(['newest', 'oldest'])" />
                    </form>
                    <x-ui.table :empty="__('pos::efd.none')" :rows="$sends" :columns="$sendColumns" :compact="\App\Core\Support\Ui::compact()" :grand="$grand"
                        :row-attributes="fn ($s) => ['data-efd-send' => $s->status]"
                        :row-menu="fn ($s) => view('pos::partials.row-menu', ['items' => $sendMenu($s)])" />
                    <x-ui.list-totals :rows="$sends" :grand="$grand" :columns="$sendColumns" />
                    <x-ui.pager :rows="$sends" />
                </div>
            </x-ui.filter-layout>
        </div>
    </div>
</x-layouts.app>
