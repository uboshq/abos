{{--
    ⭐ লক্ষ্য ও বাজেট (নমুনা v3 পর্দা ১০, মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ মাথায় তিন ট্যাব: মাস · বছরের বাজেট · সংস্করণ; পাশে সংস্করণের চিপ (নম্বর · অবস্থা · কে অনুমোদন দিলেন), "Excel থেকে আনুন", "নতুন সংস্করণ"।
    ⓘ মাসের সারি: ধরন · কার · টেরিটরি · লক্ষ্য · এ পর্যন্ত · অর্জন · দিনের গতিতে মাস শেষে (এ পর্যন্ত ÷ পেরোনো দিন × মাসের দিন)।
--}}
@php
    use App\Core\Support\Money;
    $monthName = \Illuminate\Support\Carbon::create($year, $month, 1)->locale(app()->getLocale())->translatedFormat('F Y');
    $monthOnly = \Illuminate\Support\Carbon::create($year, $month, 1)->locale(app()->getLocale())->translatedFormat('F');
    $upTo = \Illuminate\Support\Carbon::create($year, $month, 1)->isSameMonth(now()) ? now() : \Illuminate\Support\Carbon::create($year, $month, 1)->endOfMonth();
    $pct = fn (?string $p) => $p === null ? '—' : Money::round($p, 1).'%';
    $tabs = [
        ['key' => 'month', 'label' => __('sales_intel::target.tab_month', ['month' => $monthName]), 'url' => request()->fullUrlWithQuery(['tab' => null]), 'active' => $tab === 'month'],
        ['key' => 'budget', 'label' => __('sales_intel::target.tab_budget'), 'url' => request()->fullUrlWithQuery(['tab' => 'budget']), 'active' => $tab === 'budget'],
        ['key' => 'versions', 'label' => __('sales_intel::target.tab_versions'), 'url' => request()->fullUrlWithQuery(['tab' => 'versions']), 'count' => $versions->count(), 'active' => $tab === 'versions'],
    ];
    $monthColumns = [
        ['key' => 'kind', 'label' => __('sales_intel::target.col_kind'), 'width' => '8rem', 'render' => fn ($r) => __('sales_intel::target.kind.'.$r['kind'])],
        ['key' => 'who', 'label' => __('sales_intel::target.col_who'), 'render' => fn ($r) => $r['who'] ?: '—'],
        ['key' => 'territory', 'label' => __('sales_intel::target.col_territory'), 'width' => '10rem', 'render' => fn ($r) => $r['territory'] ?: '—'],
        ['key' => 'target', 'total' => 'money', 'label' => __('sales_intel::target.col_target', ['month' => $monthOnly]), 'numeric' => true, 'width' => '11rem', 'render' => fn ($r) => '৳'.Money::format($r['target'])],
        ['key' => 'done', 'total' => 'money', 'label' => __('sales_intel::target.col_done', ['date' => $upTo->format('d-m-Y')]), 'numeric' => true, 'width' => '11rem', 'render' => fn ($r) => '৳'.Money::format($r['done'])],
        ['key' => 'percent', 'label' => __('sales_intel::target.col_percent'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($r) => $pct($r['percent'])],
        ['key' => 'pace', 'total' => 'money', 'label' => __('sales_intel::target.col_pace'), 'numeric' => true, 'width' => '12rem', 'render' => fn ($r) => $r['pace'] === null ? '—' : '৳'.Money::format($r['pace'])],
    ];
    // ⓘ "এ পর্যন্ত"-এর উৎস — লিফটিং রিপোর্ট বা দৈনিক বিক্রয়ের রিপোর্ট, মাসের ১ তারিখ থেকে আজ পর্যন্ত
    $source = fn ($r) => route('sales_intel.report.show', ['slug' => $r['kind'] === 'lifting' ? 'lifting' : 'daily-ims',
        'from' => sprintf('%04d-%02d-01', $year, $month), 'to' => $upTo->format('Y-m-d')]);
    $budgetColumns = [
        ['key' => 'area', 'label' => __('sales_intel::target.col_area'), 'render' => fn ($b) => $b->geoUnit?->name_bn ?? '—'],
        ['key' => 'product', 'label' => __('sales_intel::target.col_product'), 'render' => fn ($b) => $b->product ? ($b->product->name_bn ?: $b->product->name_en) : __('sales_intel::target.all_products')],
        ['key' => 'qty', 'label' => __('sales_intel::target.col_qty'), 'numeric' => true, 'width' => '9rem', 'render' => fn ($b) => $b->qty === null ? '—' : rtrim(rtrim((string) $b->qty, '0'), '.')],
        ['key' => 'amount', 'total' => 'money', 'label' => __('sales_intel::target.col_amount'), 'numeric' => true, 'width' => '11rem', 'render' => fn ($b) => '৳'.Money::format($b->amount)],
    ];
    $versionColumns = [
        ['key' => 'version', 'label' => __('sales_intel::target.col_version'), 'width' => '7rem',
         'render' => fn ($v) => new \Illuminate\Support\HtmlString('<a class="text-(--color-link) underline-offset-2 hover:underline num" href="'.e(route('sales_intel.targets.index', ['year' => $v->year, 'v' => $v->version])).'">'.e('v'.$v->version).'</a>')],
        ['key' => 'status', 'label' => __('sales_intel::target.col_status'), 'width' => '12rem', 'render' => fn ($v) => __('sales_intel::target.status.'.$v->status)],
        ['key' => 'decided', 'label' => __('sales_intel::target.col_decided'), 'render' => fn ($v) => $v->decided_at ? trim(($v->decider?->name ?? '').' · '.\App\Core\Support\DateFormat::format($v->decided_at), ' ·') : '—'],
        ['key' => 'note', 'label' => __('sales_intel::target.col_note'), 'render' => fn ($v) => $v->note ?: '—'],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::target.title') }}</x-slot:title>

    <x-ui.saved />
    <x-ui.errors />

    <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::target.title')" />

    <x-ui.filter-layout :filters="$filters" form="list-form">
    {{-- ⓘ ফর্মটা আলাদা — বারের ডানে নিজের POST ফর্ম আছে, ফর্মের ভেতরে ফর্ম চলে না --}}
    <form id="list-form" method="GET" class="contents"><input type="hidden" name="tab" value="{{ $tab }}"></form>
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="__('sales_intel::target.title')"
            :count="$plan ? __('sales_intel::target.version_chip', ['v' => $plan->version, 'status' => __('sales_intel::target.status.'.$plan->status)]) : null"
            :columns="$tab === 'month' ? $monthColumns : ($tab === 'budget' ? $budgetColumns : $versionColumns)"
            :facets="$filters" :search="false"
            :quiet="['tab', 'year', 'month', 'v']"
            view>
            <x-slot:actions>
                @can('sales_intel.target.manage')
                    @if ($plan && in_array($plan->status, ['draft', 'returned'], true))
                        <x-ui.button tone="secondary" :href="route('sales_intel.targets.edit', ['plan' => $plan, 'month' => $month])">{{ __('sales_intel::target.edit_month') }}</x-ui.button>
                        <form method="POST" action="{{ route('sales_intel.targets.submit', $plan) }}" class="inline">
                            @csrf
                            <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::target.submit') }}</x-ui.button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('sales_intel.targets.versions.store') }}" class="inline">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <x-ui.button type="submit" tone="primary" icon="plus">{{ __('sales_intel::target.new_version') }}</x-ui.button>
                    </form>
                @endcan
            </x-slot:actions>
        </x-ui.toolbar>

        @if ($plan === null)
            <p class="p-6 text-sm text-(--color-ink-muted)">{{ __('sales_intel::target.no_plan', ['year' => $year]) }}</p>
        @elseif ($tab === 'month')
            <x-ui.table :rows="$rows" :columns="$monthColumns" :grand="$grand" :view-url="$source" :compact="\App\Core\Support\Ui::compact()" :empty="__('sales_intel::target.none_month')" />
            <p class="px-3 py-2 text-2xs text-(--color-ink-muted)"><span aria-hidden="true">ⓘ</span> {{ __('sales_intel::target.col_pace') }} = {{ __('sales_intel::target.pace_hint') }}</p>
            <x-ui.pager :rows="$rows" />
            <x-ui.list-totals :rows="$rows" :grand="$grand" :columns="$monthColumns" />
        @elseif ($tab === 'budget')
            <x-ui.table :rows="$budgets" :columns="$budgetColumns" :grand="['amount' => $budgetTotal]" :compact="\App\Core\Support\Ui::compact()" :empty="__('sales_intel::target.none_budget')" />
            <x-ui.pager :rows="$budgets" />
            <x-ui.list-totals :rows="$budgets" :grand="['amount' => $budgetTotal]" :columns="$budgetColumns" />
        @else
            {{-- ⓘ সংস্করণের তালিকায় টাকা নেই — বছরে কয়েকটা সারি; নিজের ভাগে --}}
            @include('sales_intel::target.partials.versions', ['columns' => $versionColumns])
        @endif
    </div>
    </x-ui.filter-layout>

    @if ($plan && $canDecide)
        {{-- ⓘ GM/CEO-র সিদ্ধান্ত — ইঞ্জিনের ছক না থাকলে এখানে; একটা মন্তব্যের ঘর, তিন বোতাম --}}
        <form method="POST" action="{{ route('sales_intel.targets.decide', $plan) }}" class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-target-decide>
            @csrf
            <label class="block text-sm">
                <span class="mb-1 block text-2xs text-(--color-ink-muted)">{{ __('sales_intel::target.decision_note') }}</span>
                <textarea name="decision_note" rows="2" maxlength="500" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-app) px-2 py-1.5 text-sm"></textarea>
            </label>
            <div class="mt-3 flex flex-wrap justify-end gap-2">
                <x-ui.button type="submit" tone="secondary" name="outcome" value="rejected" class="border-(--color-danger) text-(--color-danger)">{{ __('sales_intel::target.reject') }}</x-ui.button>
                <x-ui.button type="submit" tone="secondary" name="outcome" value="returned">{{ __('sales_intel::target.send_back') }}</x-ui.button>
                <x-ui.button type="submit" tone="primary" name="outcome" value="approved">{{ __('sales_intel::target.approve') }}</x-ui.button>
            </div>
        </form>
    @endif

    @if ($plan && in_array($plan->status, ['draft', 'returned'], true))
        @can('sales_intel.target.manage')
            {{-- ⤒ Excel থেকে আনা — CSV --}}
            <form method="POST" action="{{ route('sales_intel.targets.import', $plan) }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-target-import>
                @csrf
                <label class="block text-sm">
                    <span class="mb-1 block font-medium"><span aria-hidden="true">⤒</span> {{ __('sales_intel::target.import') }}</span>
                    <x-ui.file-input id="target-import-file" name="file" accept=".csv,text/csv" required />
                    <span class="mt-1 block text-2xs text-(--color-ink-muted)">{{ __('sales_intel::target.import_hint') }}</span>
                </label>
                <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::target.import') }}</x-ui.button>
            </form>
        @endcan
    @endif
</x-layouts.app>
