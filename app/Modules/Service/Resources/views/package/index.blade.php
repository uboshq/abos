{{-- ⭐ সার্ভিসের ফাঁক ১০৯ — আগে কেনা সার্ভিস প্যাকেজ: বিক্রি, গ্রাহকের প্যাকেজ, প্যাকেজের তালিকা ([[PackageController]]) --}}
@php
    use App\Core\Support\Money;
    use App\Modules\Service\Support\ServiceRowMenu;

    $stateTone = fn (string $st) => match ($st) { 'active' => 'success', 'waiting' => 'pending', 'cancelled', 'expired' => 'danger', default => 'info' };
    $saleColumns = [
        ['key' => 'no', 'label' => __('service::field.package_no'), 'width' => '9rem', 'render' => fn ($s) => $s->drillDocumentNo()],
        ['key' => 'customer', 'label' => __('service::field.package_customer'), 'width' => '13rem', 'render' => fn ($s) => $s->customer?->nameWithPoint()],
        ['key' => 'package', 'label' => __('service::field.package'), 'width' => '12rem', 'render' => fn ($s) => $s->package?->name()],
        ['key' => 'left', 'label' => __('service::field.package_left'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($s) => $s->uses_left.'/'.$s->uses_total],
        ['key' => 'price', 'label' => __('service::field.package_price'), 'width' => '8rem', 'align' => 'end', 'total' => 'money',
         // ⓘ বাতিল বিক্রি যোগে নয় — সর্বমোটও একই নিয়মে ([[PackageController::index()]])
         'raw' => fn ($s) => $s->status === 'cancelled' ? '0' : (string) $s->price, 'render' => fn ($s) => Money::format($s->price)],
        ['key' => 'until', 'label' => __('service::field.package_until'), 'width' => '8rem', 'render' => fn ($s) => $s->expires_on?->format('d M Y') ?? '—'],
        ['key' => 'state', 'label' => __('service::field.package_state'), 'width' => '8rem',
         'render' => fn ($s) => \Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>', ['tone' => $stateTone($s->status), 'text' => __('service::field.package_state_is.'.$s->status)])],
    ];
    $packageColumns = [
        ['key' => 'code', 'label' => __('service::field.package_code'), 'width' => '7rem'],
        ['key' => 'name', 'label' => __('service::field.package'), 'width' => '13rem',
         'render' => fn ($p) => $p->is_active ? $p->name() : $p->name().' · '.__('service::field.package_off')],
        ['key' => 'covers', 'label' => __('service::field.package_covers'), 'width' => '13rem', 'render' => fn ($p) => $p->priceItem?->name ?? __('service::field.package_any_labour')],
        ['key' => 'uses', 'label' => __('service::field.package_uses'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($p) => (string) $p->uses],
        ['key' => 'price', 'label' => __('service::field.package_list_price'), 'width' => '8rem', 'align' => 'end', 'render' => fn ($p) => Money::format($p->price)],
        ['key' => 'valid_days', 'label' => __('service::field.package_days'), 'width' => '6rem', 'align' => 'end', 'render' => fn ($p) => $p->valid_days ?? '—'],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([]);
    $saleMenu = fn ($s) => ServiceRowMenu::render(ServiceRowMenu::build($s->drillDocumentNo(), __('service::field.package_state_is.'.$s->status), null, $s->drillDocumentNo(), [
            $s->customer ? ['label' => __('service::field.package_customer'), 'icon' => 'eye', 'url' => route('service.package.index', ['customer' => $s->customer->id])] : null,
        ]));
    $packageMenu = fn ($p) => ServiceRowMenu::render(ServiceRowMenu::build((string) $p->code, $p->is_active ? __('service::field.active') : __('service::field.package_off'), null, (string) $p->code));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.packages') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('service::field.packages')" :subtitle="__('service::field.packages_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    <x-ui.errors />

    @can('service.package.sell')
        <section data-package-sell class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('service::field.package_sell') }}</h2>
            @if ($customer)
                <form method="POST" action="{{ route('service.package.sell') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                    <p class="basis-full text-sm">{{ __('service::field.package_customer') }}: <span class="font-medium">{{ $customer->nameWithPoint() }}</span> · {{ $customer->code }}</p>
                    <div class="w-64"><x-ui.select name="package_id" :label="__('service::field.package')" required
                        :options="$packages->where('is_active', true)->mapWithKeys(fn ($p) => [$p->id => $p->name() . ' · ' . $p->uses . '× · ' . \App\Core\Support\Money::format($p->price)])->all()" /></div>
                    <div class="w-32"><x-ui.field name="discount" type="number" step="0.01" min="0" :label="__('service::field.package_discount')" :hint="__('service::field.package_discount_hint')" /></div>
                    <div class="w-64"><x-ui.select name="money_account_id" :label="__('service::field.package_money')" :options="$moneyAccounts" placeholder="—" /></div>
                    <div class="w-56"><x-ui.field name="note" :label="__('service::field.package_note')" /></div>
                    <x-ui.button type="submit" tone="primary">{{ __('service::field.package_sell') }}</x-ui.button>
                </form>
            @else
                {{-- ⓘ খোঁজা শেয়ার্ড টুলবারের ঘরে (ToolbarTest; look19, ১৯ ডিসেম্বর ২০২৬) — `q` একই, টুলবার পাতার GET ফর্মের ভেতরে (টাইপ করলে ফর্মটাই জমা) --}}
                <form method="GET" action="{{ route('service.package.index') }}"><x-ui.toolbar :search-placeholder="__('service::field.package_find_customer')" :filter="false" :export="false" :share="false" :print="false" :refresh="false" :density="false" /></form>
                @if ($found->isNotEmpty())
                    <ul class="mt-2 space-y-1 text-sm" data-package-found>
                        @foreach ($found as $c)
                            <li><a class="text-(--color-link) hover:underline" href="{{ route('service.package.index', ['customer' => $c->id]) }}">{{ $c->name() }}</a> · {{ $c->code }} · {{ $c->phone }}</li>
                        @endforeach
                    </ul>
                @endif
            @endif
        </section>
    @endcan

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed data-package-sales class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            @if ($customer)<input type="hidden" name="customer" value="{{ $customer->id }}">@endif
            <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::field.package_sold_list')" :count="(string) $sales->total()" :columns="$saleColumns" />
        </form>
        <x-ui.table :row-menu="$saleMenu" :empty="__('service::field.package_none_sold')" :rows="$sales" :grand="$grand ?? []" :compact="\App\Core\Support\Ui::compact()" :columns="$saleColumns"
                    :row-attributes="fn ($s) => ['data-package-sale' => $s->id]" />
        <x-ui.list-totals :rows="$sales" />
        <x-ui.pager :rows="$sales" />
    </div>

    <div data-boxed data-package-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :facets="$facetPanel" :search="false" :title="__('service::field.package_list')" :count="(string) $packages->count()" :columns="$packageColumns" />
        <x-ui.table :row-menu="$packageMenu" :empty="__('service::field.package_none')" :rows="$packages" :compact="\App\Core\Support\Ui::compact()" :columns="$packageColumns" />
        <x-ui.list-totals :rows="$packages" />
        @can('service.package.manage')
            <form method="POST" action="{{ route('service.package.store') }}" class="flex flex-wrap items-end gap-3 p-4" data-package-new>
                @csrf
                <div class="w-28"><x-ui.field name="code" :label="__('service::field.package_code')" required /></div>
                <div class="w-56"><x-ui.field name="name_en" :label="__('service::field.package_name_en')" required /></div>
                <div class="w-56"><x-ui.field name="name_bn" :label="__('service::field.package_name_bn')" /></div>
                <div class="w-64"><x-ui.select name="price_item_id" :label="__('service::field.package_covers')" :options="$priceItems" :placeholder="__('service::field.package_any_labour')" /></div>
                <div class="w-24"><x-ui.field name="uses" type="number" min="1" max="100" :label="__('service::field.package_uses')" required /></div>
                <div class="w-32"><x-ui.field name="price" type="number" step="0.01" min="0" :label="__('service::field.package_list_price')" required /></div>
                <div class="w-28"><x-ui.field name="valid_days" type="number" min="1" max="3650" :label="__('service::field.package_days')" /></div>
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.package_add') }}</x-ui.button>
            </form>
        @endcan
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
