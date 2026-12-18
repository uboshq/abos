{{-- ⭐ সার্ভিসের ফাঁক ১০৯ — আগে কেনা সার্ভিস প্যাকেজ: বিক্রি, গ্রাহকের প্যাকেজ, প্যাকেজের তালিকা ([[PackageController]]) --}}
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

    <section data-package-sales class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('service::field.package_sold_list') }}</h2>
        @if ($sales->isEmpty())
            <x-ui.empty-state :message="__('service::field.package_none_sold')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('service::field.package_no') }}</th>
                        <th scope="col" class="text-left">{{ __('service::field.package_customer') }}</th>
                        <th scope="col" class="text-left">{{ __('service::field.package') }}</th>
                        <th scope="col" class="text-right">{{ __('service::field.package_left') }}</th>
                        <th scope="col" class="text-right">{{ __('service::field.package_price') }}</th>
                        <th scope="col" class="text-left">{{ __('service::field.package_until') }}</th>
                        <th scope="col" class="text-left">{{ __('service::field.package_state') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sales as $s)
                        <tr data-package-sale="{{ $s->id }}">
                            <td class="tabular-nums">{{ $s->drillDocumentNo() }}</td>
                            <td>{{ $s->customer?->nameWithPoint() }}</td>
                            <td>{{ $s->package?->name() }}</td>
                            <td class="text-right tabular-nums">{{ $s->uses_left }}/{{ $s->uses_total }}</td>
                            <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($s->price) }}</td>
                            <td class="tabular-nums">{{ $s->expires_on?->format('d M Y') ?? '—' }}</td>
                            <td><x-ui.badge :tone="match ($s->status) { 'active' => 'success', 'waiting' => 'pending', 'cancelled', 'expired' => 'danger', default => 'info' }">{{ __('service::field.package_state_is.' . $s->status) }}</x-ui.badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.list-totals :rows="$sales" />
            <x-ui.pager :rows="$sales" />
        @endif
    </section>

    <section data-package-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('service::field.package_list') }}</h2>
        @if ($packages->isEmpty())
            <x-ui.empty-state :message="__('service::field.package_none')" />
        @else
            <table class="ui-list mb-3 w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('service::field.package_code') }}</th>
                        <th scope="col" class="text-left">{{ __('service::field.package') }}</th>
                        <th scope="col" class="text-left">{{ __('service::field.package_covers') }}</th>
                        <th scope="col" class="text-right">{{ __('service::field.package_uses') }}</th>
                        <th scope="col" class="text-right">{{ __('service::field.package_list_price') }}</th>
                        <th scope="col" class="text-right">{{ __('service::field.package_days') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($packages as $p)
                        <tr>
                            <td>{{ $p->code }}</td>
                            <td>{{ $p->name() }} @unless ($p->is_active) <x-ui.badge tone="draft">{{ __('service::field.package_off') }}</x-ui.badge> @endunless</td>
                            <td>{{ $p->priceItem?->name ?? __('service::field.package_any_labour') }}</td>
                            <td class="text-right tabular-nums">{{ $p->uses }}</td>
                            <td class="text-right tabular-nums">{{ \App\Core\Support\Money::format($p->price) }}</td>
                            <td class="text-right tabular-nums">{{ $p->valid_days ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @can('service.package.manage')
            <form method="POST" action="{{ route('service.package.store') }}" class="flex flex-wrap items-end gap-3" data-package-new>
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
    </section>
</x-layouts.app>
