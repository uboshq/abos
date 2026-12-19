{{-- ⭐ CRM তৃতীয় ফাঁক ১৭ — একটা সুযোগের সারিগুলোর আয়ের কিস্তি ([[RevenueController::show()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $deal['document_no'] }} — {{ __('crm::revenue.title') }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.revenue.index'), 'icon' => 'list'],
        ]" :title="$deal['document_no'] . ' · ' . $deal['title']" :subtitle="__('crm::revenue.deal_note')" />
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    <x-ui.errors />
    @if (session('saved'))
        <p class="mb-3 text-sm" role="status">{{ session('saved') }}</p>
    @endif
    <p class="mb-3 text-sm"><a class="text-(--color-link) underline" href="{{ route('sales.opportunity.show', $deal['id']) }}">{{ __('crm::revenue.to_deal') }}</a>
        · <x-ui.badge :tone="$deal['state'] === 'won' ? 'success' : ($deal['state'] === 'lost' ? 'danger' : 'pending')">{{ __('crm::revenue.states.' . $deal['state']) }}</x-ui.badge></p>

    @if ($deal['lines'] === [])
        <x-ui.empty-state :message="__('crm::revenue.no_lines')" />
    @endif

    @foreach ($deal['lines'] as $line)
        @php($plan = $plans[$line['id']] ?? collect())
        <section data-boxed data-revenue-line="{{ $line['id'] }}" class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ $line['product'] }} — {{ \App\Core\Support\Money::format($line['value']) }}</h2>
            @if ($plan->isEmpty())
                <p class="mb-2 text-sm text-(--color-ink-muted)">{{ __('crm::revenue.no_plan') }}</p>
            @else
                @if (bccomp(\App\Core\Support\Money::of($plan->reduce(fn ($s, $p) => bcadd($s, (string) $p->amount, 4), '0')), $line['value'], 2) !== 0)
                    <p class="mb-2 text-sm" role="alert"><x-ui.badge tone="pending">{{ __('crm::revenue.changed') }}</x-ui.badge></p>
                @endif
                {{-- ⓘ এই চুক্তির নিজের কিস্তি — রেকর্ডের ভেতরের সারি --}}
                <div class="mb-2">
                    {{-- ⓘ সব কিস্তি এক পাতায় — সর্বমোট সারির মূল্যের সাথে মেলে (না মিললে উপরে "বদলেছে") --}}
                    <x-ui.table :rows="$plan" :grand="['amount' => $plan->reduce(fn ($s, $p) => bcadd($s, (string) $p->amount, 2), '0')]" :columns="[
                        ['key' => 'month', 'label' => __('crm::revenue.month'), 'render' => fn ($p) => $p->month->translatedFormat('M Y')],
                        ['key' => 'amount', 'label' => __('crm::revenue.amount'), 'numeric' => true, 'width' => '10rem', 'render' => fn ($p) => \App\Core\Support\Money::format($p->amount),
                         'total' => 'money'],
                    ]" />
                </div>
            @endif
            @if ($canPlan && $deal['may_edit'] && $deal['state'] !== 'lost')
                <div class="flex flex-wrap items-end gap-2">
                    <form method="POST" action="{{ route('crm.revenue.plan', $deal['id']) }}" class="flex flex-wrap items-end gap-2">
                        @csrf
                        <input type="hidden" name="line_id" value="{{ $line['id'] }}">
                        <label class="flex flex-col gap-1 text-sm">{{ __('crm::revenue.start') }}
                            <x-ui.month name="start" id="start-{{ $line['id'] }}" :value="$plan->first()?->month?->format('Y-m') ?? now()->format('Y-m')" :ahead="36" />
                        </label>
                        <x-ui.field name="months" id="months-{{ $line['id'] }}" type="number" :label="__('crm::revenue.months')" :value="$plan->count() ?: 12" />
                        <x-ui.button type="submit" tone="primary">{{ $plan->isEmpty() ? __('crm::revenue.make_plan') : __('crm::revenue.redo_plan') }}</x-ui.button>
                    </form>
                    @if ($plan->isNotEmpty())
                        <form method="POST" action="{{ route('crm.revenue.clear', [$deal['id'], $line['id']]) }}">
                            @csrf
                            <x-ui.button type="submit">{{ __('crm::revenue.clear') }}</x-ui.button>
                        </form>
                    @endif
                </div>
            @endif
        </section>
    @endforeach
</x-layouts.app>
