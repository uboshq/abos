{{--
    ⭐ লক্ষ্য ও বাজেট — একটা মাসের সারি লেখা (নমুনা v3 পর্দা ১০)।

    ⓘ খসড়া বা সংশোধনে-ফেরত সংস্করণেই খোলে ([[TargetPlans::saveMonth()]]); মাস বদলাতে উপরের মাসের ট্যাব।
    ⓘ জাভাস্ক্রিপ্ট ছাড়া: আগের সারি + ৫টা খালি সারি; টাকা খালি সারি বাদ পড়ে। সারি সরাতে টাকা মুছে সংরক্ষণ।
--}}
@php
    $extra = 5;
    $monthTabs = collect(range(1, 12))->map(fn ($m) => [
        'key' => (string) $m,
        'label' => \Illuminate\Support\Carbon::create($plan->year, $m, 1)->locale(app()->getLocale())->translatedFormat('F'),
        'url' => route('sales_intel.targets.edit', ['plan' => $plan, 'month' => $m]),
        'active' => $m === $month,
    ])->all();
    $input = 'h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm';
    $locked = ! in_array($plan->status, ['draft', 'returned'], true);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::target.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('sales_intel::target.form_title', ['v' => $plan->version, 'month' => \Illuminate\Support\Carbon::create($plan->year, $month, 1)->locale(app()->getLocale())->translatedFormat('F'), 'year' => $plan->year])" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    @if ($locked)
        <p class="mb-4 rounded-(--radius-field) bg-(--color-badge-warning-bg) px-3 py-2 text-sm text-(--color-badge-warning-ink)">{{ __('sales_intel::target.locked', ['v' => $plan->version]) }}</p>
    @endif

    <x-ui.list-tabs :tabs="$monthTabs" :label="__('sales_intel::target.title')" />

    <form method="POST" action="{{ route('sales_intel.targets.update', $plan) }}" class="max-w-screen-2xl space-y-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="month" value="{{ $month }}">
        <x-ui.errors />

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-base font-semibold">{{ __('sales_intel::target.tab_month', ['month' => \Illuminate\Support\Carbon::create($plan->year, $month, 1)->locale(app()->getLocale())->translatedFormat('F Y')]) }}</h2>
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-start">{{ __('sales_intel::target.col_kind') }}</th>
                    <th scope="col" class="text-start">{{ __('sales_intel::target.col_who') }}</th>
                    <th scope="col" class="text-end">{{ __('sales_intel::target.col_amount') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ([...$targets->all(), ...array_fill(0, $extra, null)] as $i => $t)
                        <tr data-target-row>
                            <td style="width: 10rem">
                                <label class="sr-only" for="t{{ $i }}k">{{ __('sales_intel::target.col_kind') }}</label>
                                <select id="t{{ $i }}k" name="targets[{{ $i }}][kind]" class="{{ $input }}" @disabled($locked)>
                                    @foreach (['lifting', 'secondary'] as $k)
                                        <option value="{{ $k }}" @selected(old("targets.$i.kind", $t?->kind ?? 'lifting') === $k)>{{ __('sales_intel::target.kind.'.$k) }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <label class="sr-only" for="t{{ $i }}d">{{ __('sales_intel::target.kind.lifting') }}</label>
                                    <select id="t{{ $i }}d" name="targets[{{ $i }}][distributor_id]" class="{{ $input }}" @disabled($locked)>
                                        <option value="">— {{ __('sales_intel::target.kind.lifting') }}: {{ __('sales_intel::menu.distributors') }} —</option>
                                        @foreach ($distributors as $id => $name)
                                            <option value="{{ $id }}" @selected((int) old("targets.$i.distributor_id", $t?->distributor_id) === (int) $id)>{{ $name }}</option>
                                        @endforeach
                                    </select>
                                    <label class="sr-only" for="t{{ $i }}s">{{ __('sales_intel::target.kind.secondary') }}</label>
                                    <select id="t{{ $i }}s" name="targets[{{ $i }}][sr_member_id]" class="{{ $input }}" @disabled($locked)>
                                        <option value="">— {{ __('sales_intel::target.kind.secondary') }}: SR —</option>
                                        @foreach ($srs as $id => $name)
                                            <option value="{{ $id }}" @selected((int) old("targets.$i.sr_member_id", $t?->sr_member_id) === (int) $id)>{{ $name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </td>
                            <td style="width: 12rem">
                                <label class="sr-only" for="t{{ $i }}a">{{ __('sales_intel::target.col_amount') }}</label>
                                <input id="t{{ $i }}a" type="number" step="0.01" min="0" name="targets[{{ $i }}][amount]" value="{{ old("targets.$i.amount", $t?->amount) }}" class="{{ $input }} num text-end" @disabled($locked)>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-3 text-base font-semibold">{{ __('sales_intel::target.tab_budget') }}</h2>
            <table class="ui-list w-full">
                <thead><tr>
                    <th scope="col" class="text-start">{{ __('sales_intel::target.col_area') }}</th>
                    <th scope="col" class="text-start">{{ __('sales_intel::target.col_product') }}</th>
                    <th scope="col" class="text-end">{{ __('sales_intel::target.col_qty') }}</th>
                    <th scope="col" class="text-end">{{ __('sales_intel::target.col_amount') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ([...$budgets->all(), ...array_fill(0, $extra, null)] as $i => $b)
                        <tr data-budget-row>
                            <td>
                                <label class="sr-only" for="b{{ $i }}g">{{ __('sales_intel::target.col_area') }}</label>
                                <select id="b{{ $i }}g" name="budgets[{{ $i }}][geo_unit_id]" class="{{ $input }}" @disabled($locked)>
                                    <option value="">—</option>
                                    @foreach ($areas as $id => $name)
                                        <option value="{{ $id }}" @selected((int) old("budgets.$i.geo_unit_id", $b?->geo_unit_id) === (int) $id)>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <label class="sr-only" for="b{{ $i }}p">{{ __('sales_intel::target.col_product') }}</label>
                                <select id="b{{ $i }}p" name="budgets[{{ $i }}][product_id]" class="{{ $input }}" @disabled($locked)>
                                    <option value="">{{ __('sales_intel::target.all_products') }}</option>
                                    @foreach ($products as $id => $name)
                                        <option value="{{ $id }}" @selected((int) old("budgets.$i.product_id", $b?->product_id) === (int) $id)>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td style="width: 9rem">
                                <label class="sr-only" for="b{{ $i }}q">{{ __('sales_intel::target.col_qty') }}</label>
                                <input id="b{{ $i }}q" type="number" step="0.0001" min="0" name="budgets[{{ $i }}][qty]" value="{{ old("budgets.$i.qty", $b?->qty) }}" class="{{ $input }} num text-end" @disabled($locked)>
                            </td>
                            <td style="width: 12rem">
                                <label class="sr-only" for="b{{ $i }}a">{{ __('sales_intel::target.col_amount') }}</label>
                                <input id="b{{ $i }}a" type="number" step="0.01" min="0" name="budgets[{{ $i }}][amount]" value="{{ old("budgets.$i.amount", $b?->amount) }}" class="{{ $input }} num text-end" @disabled($locked)>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <div class="flex flex-wrap gap-2">
            @unless ($locked)
                <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            @endunless
            <x-ui.button tone="secondary" :href="route('sales_intel.targets.index', ['year' => $plan->year, 'month' => $month])">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
