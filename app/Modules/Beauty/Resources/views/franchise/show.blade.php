{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — চুক্তির পাতা ([[AgreementController::show()]]): শর্ত, তথ্যপত্র আর ভাবার দিন, সই, শেষ, মাসের রয়্যালটি, পরিদর্শন --}}
@php
    $box = 'mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm';
    $royalty = (array) ($agreement->royalty ?? []);
    $m = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $disclosureColumns = [
        ['key' => 'version', 'label' => __('beauty::franchise.f.version'), 'width' => '6rem'],
        ['key' => 'given_on', 'label' => __('beauty::franchise.f.given_on'), 'width' => '8rem', 'render' => fn ($d) => $d->given_on->format('d/m/Y')],
        ['key' => 'acknowledged_on', 'label' => __('beauty::franchise.f.acknowledged_on'), 'width' => '16rem', 'render' => fn ($d) => view('beauty::franchise._ack', ['d' => $d, 'agreement' => $agreement])],
        ['key' => 'cooling_ends', 'label' => __('beauty::franchise.f.cooling_ends'), 'width' => '8rem', 'render' => fn ($d) => $d->coolingEnds()->format('d/m/Y')],
    ];
    $runColumns = [
        ['key' => 'period', 'label' => __('beauty::franchise.f.period'), 'width' => '7rem'],
        ['key' => 'net_sales', 'label' => __('beauty::franchise.f.net_sales'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $m($r->net_sales)],
        ['key' => 'royalty', 'label' => __('beauty::franchise.f.royalty'), 'numeric' => true, 'width' => '9rem',
         'render' => fn ($r) => isset($r->workings['minimum_applied'])
            ? new \Illuminate\Support\HtmlString(e($m($r->royalty)).' '.view('beauty::shop-floor._badge', ['tone' => 'info', 'text' => __('beauty::franchise.f.royalty_minimum')])->render())
            : $m($r->royalty)],
        ['key' => 'marketing', 'label' => __('beauty::franchise.f.marketing'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($r) => $m($r->marketing)],
        ['key' => 'vat', 'label' => __('beauty::franchise.f.vat'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $m($r->vat)],
        ['key' => 'wht', 'label' => __('beauty::franchise.f.wht'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => $m($r->wht)],
        ['key' => 'total_due', 'label' => __('beauty::franchise.f.total_due'), 'numeric' => true, 'width' => '9rem',
         'render' => fn ($r) => isset($r->workings['bida_warning'])
            ? new \Illuminate\Support\HtmlString(e($m($r->total_due)).' <span data-bida-warning>'.view('beauty::shop-floor._badge', ['tone' => 'danger', 'text' => __('beauty::franchise.bida')])->render().'</span>')
            : $m($r->total_due)],
        ['key' => 'state', 'label' => __('beauty::franchise.f.state'), 'width' => '8rem', 'render' => fn ($r) => __('beauty::franchise.run_state.'.$r->state)],
    ];
    $inspectionColumns = [
        ['key' => 'inspected_at', 'label' => __('beauty::franchise.insp.f.inspected_at'), 'width' => '8rem', 'render' => fn ($i) => $i->inspected_at->format('d/m/Y')],
        ['key' => 'branch', 'label' => __('beauty::franchise.insp.f.branch'), 'width' => '12rem', 'render' => fn ($i) => $i->branch?->name_bn ?: $i->branch?->name_en],
        ['key' => 'checklist', 'label' => __('beauty::franchise.insp.f.checklist'), 'width' => '12rem', 'render' => fn ($i) => $i->checklist?->name],
        ['key' => 'score', 'label' => __('beauty::franchise.insp.f.score'), 'numeric' => true, 'width' => '6rem',
         'render' => fn ($i) => view('beauty::shop-floor._badge', ['tone' => bccomp((string) $i->score, '80', 2) >= 0 ? 'success' : (bccomp((string) $i->score, '60', 2) >= 0 ? 'pending' : 'danger'), 'text' => (string) $i->score])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $agreement->document_no }}</x-slot:title>
    @php($lastRun = $runs->sortByDesc('period')->first())
    <x-ui.page-header :more="\App\Modules\Beauty\Support\BeautyRowMenu::agreementMore($agreement, $lastRun)"
        :title="$agreement->document_no.' — '.($agreement->franchisee?->name_bn ?: $agreement->franchisee?->name_en)"
        :subtitle="__('beauty::franchise.type.'.$agreement->type).' · '.__('beauty::franchise.state.'.$agreement->state)" />

    @if ($clashes !== [])
        <p class="mb-2" data-franchise-clash><x-ui.badge tone="danger">{{ __('beauty::franchise.v.territory_taken', ['docs' => implode(', ', $clashes)]) }}</x-ui.badge></p>
    @endif
    @foreach ($behind as $b)
        <p class="mb-2" data-franchise-behind><x-ui.badge tone="pending">{{ __('beauty::franchise.behind', ['by' => $b['by'], 'want' => $b['want'], 'have' => $b['have']]) }}</x-ui.badge></p>
    @endforeach

    <section data-boxed data-franchise-terms class="{{ $box }}">
        <dl class="grid gap-x-4 gap-y-2 sm:grid-cols-[12rem_1fr]">
            <dt class="font-medium">{{ __('beauty::franchise.f.franchisee') }}</dt><dd>{{ $agreement->franchisee?->name_bn ?: $agreement->franchisee?->name_en }}</dd>
            @if ($agreement->parent)<dt class="font-medium">{{ __('beauty::franchise.f.parent') }}</dt><dd>{{ $agreement->parent->document_no }}</dd>@endif
            <dt class="font-medium">{{ __('beauty::franchise.f.areas') }}</dt><dd>{{ implode(', ', (array) (($agreement->territory ?? [])['areas'] ?? [])) ?: '—' }} @if ($agreement->exclusive)<x-ui.badge tone="info">{{ __('beauty::franchise.f.exclusive') }}</x-ui.badge>@endif</dd>
            <dt class="font-medium">{{ __('beauty::franchise.f.starts_on') }}</dt><dd>{{ $agreement->starts_on?->format('d/m/Y') }} – {{ $agreement->ends_on?->format('d/m/Y') ?? '—' }}</dd>
            <dt class="font-medium">{{ __('beauty::franchise.f.initial_fee') }}</dt><dd>{{ \App\Core\Support\Money::format((string) $agreement->initial_fee) }}</dd>
            <dt class="font-medium">{{ __('beauty::franchise.f.royalty_mode') }}</dt><dd data-franchise-royalty>{{ __('beauty::franchise.mode.'.($royalty['mode'] ?? 'percent')) }}
                @if (isset($royalty['percent'])) · {{ $royalty['percent'] }}% @endif
                @if (isset($royalty['fixed'])) · {{ \App\Core\Support\Money::format((string) $royalty['fixed']) }} @endif
                @if (isset($royalty['minimum'])) · {{ __('beauty::franchise.f.royalty_minimum') }} {{ \App\Core\Support\Money::format((string) $royalty['minimum']) }} @endif
                @foreach ((array) ($royalty['tiers'] ?? []) as $t) · {{ \App\Core\Support\Money::format((string) $t['from']) }}+ = {{ $t['percent'] }}% @endforeach</dd>
            <dt class="font-medium">{{ __('beauty::franchise.f.marketing_percent') }}</dt><dd>{{ $agreement->marketing_percent }}%</dd>
            <dt class="font-medium">{{ __('beauty::franchise.f.price_mode') }}</dt><dd>{{ __('beauty::franchise.price.'.$agreement->price_mode) }}</dd>
            <dt class="font-medium">{{ __('beauty::franchise.f.data_sharing') }}</dt><dd>{{ __('beauty::franchise.share.'.$agreement->data_sharing) }} · {{ __('beauty::franchise.f.exit_data') }}: {{ __('beauty::franchise.exit.'.$agreement->exit_data) }}</dd>
            @if ($agreement->end_reason)<dt class="font-medium">{{ __('beauty::franchise.f.end_reason') }}</dt><dd>{{ $agreement->end_reason }}</dd>@endif
        </dl>
    </section>

    {{-- ⓘ নিচের তিন তালিকা এক ছাঁচে — তারিখের পরিসর রয়্যালটির মাস আর পরিদর্শন দুটোই ছাঁকে --}}
    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <form id="list-form" method="GET" class="contents">
        <div class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <x-ui.toolbar :title="$agreement->document_no" :count="(string) ($runs->count() + $inspections->count())" :columns="$runColumns" :search="false" :facets="$filters" />
        </div>
    </form>

    {{-- তথ্যপত্র আর ভাবার দিন --}}
    <section data-boxed data-franchise-disclosures class="{{ $box }}">
        <h2 class="font-semibold">{{ __('beauty::franchise.disclosures') }}</h2>
        <div class="mt-2">
            <x-ui.table :empty="__('beauty::franchise.empty')" :rows="$agreement->disclosures" :compact="\App\Core\Support\Ui::compact()" :columns="$disclosureColumns"
                        :row-attributes="fn ($d) => ['data-disclosure' => $d->id]"
                        :row-menu="fn ($d) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::disclosure($d)])" />
        </div>
        <x-ui.list-totals :rows="$agreement->disclosures" />
        @can('beauty.franchise.manage')
            @if (in_array($agreement->state, ['draft', 'disclosed'], true))
                <form method="POST" action="{{ route('beauty.franchise.disclose', ['agreement' => $agreement->id]) }}" data-disclose-form class="print-hide mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <x-ui.field name="version" :label="__('beauty::franchise.f.version')" required />
                    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.given_on') }}</span><x-ui.date name="given_on" :value="today()->toDateString()" required /></label>
                    <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.disclose') }}</x-ui.button>
                </form>
            @endif
            @if ($agreement->state === 'disclosed')
                <form method="POST" action="{{ route('beauty.franchise.sign', ['agreement' => $agreement->id]) }}" data-sign-form class="print-hide mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.signed_on') }}</span><x-ui.date name="signed_on" :value="today()->toDateString()" required /></label>
                    <x-ui.button type="submit" tone="primary">{{ __('beauty::franchise.sign') }}</x-ui.button>
                </form>
            @endif
            @if ($agreement->isLive())
                <details class="print-hide mt-2">
                    <summary class="cursor-pointer">{{ __('beauty::franchise.end') }}</summary>
                    <form method="POST" action="{{ route('beauty.franchise.end', ['agreement' => $agreement->id]) }}" data-end-form class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <x-ui.select name="end_kind" :label="__('beauty::franchise.f.state')" :selected="'ended'" :options="['ended' => __('beauty::franchise.state.ended'), 'terminated' => __('beauty::franchise.state.terminated')]" />
                        <x-ui.field name="end_reason" :label="__('beauty::franchise.f.end_reason')" required />
                        <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.ends_on') }}</span><x-ui.date name="end_on" :value="today()->toDateString()" required /></label>
                        <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.end') }}</x-ui.button>
                    </form>
                </details>
            @endif
        @endcan
    </section>

    {{-- মাসের রয়্যালটি --}}
    <section data-boxed data-franchise-runs class="{{ $box }}">
        <h2 class="font-semibold">{{ __('beauty::franchise.runs') }}</h2>
        <div class="mt-2" id="royalty-runs">
            <x-ui.table :empty="__('beauty::franchise.empty')" :rows="$runs" :compact="\App\Core\Support\Ui::compact()" :columns="$runColumns"
                        :row-attributes="fn ($r) => ['data-run' => $r->period]"
                        :row-menu="fn ($r) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::royaltyRun($agreement, $r)])" />
        </div>
        <x-ui.list-totals :rows="$runs" />
        @can('beauty.franchise.royalty')
            <form method="POST" action="{{ route('beauty.franchise.run', ['agreement' => $agreement->id]) }}" data-run-form class="print-hide mt-2 flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.field name="period" :label="__('beauty::franchise.f.period')" :value="$lastMonth" :hint="__('beauty::franchise.h.period')" required />
                <x-ui.button type="submit" tone="secondary">{{ __('beauty::franchise.run') }}</x-ui.button>
            </form>
        @endcan
    </section>

    {{-- পরিদর্শন --}}
    <section data-boxed data-franchise-inspections class="{{ $box }}">
        <h2 class="font-semibold">{{ __('beauty::franchise.inspections') }}</h2>
        <div class="mt-2">
            <x-ui.table :empty="__('beauty::franchise.empty')" :rows="$inspections" :compact="\App\Core\Support\Ui::compact()" :columns="$inspectionColumns"
                        :row-menu="fn ($i) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::inspection($i)])" />
        </div>
        <x-ui.list-totals :rows="$inspections" />
        <p class="print-hide mt-2"><a class="text-(--color-link) hover:underline" href="{{ route('beauty.franchise.inspections') }}" data-inspections-link>{{ __('beauty::franchise.insp.title') }}</a></p>
    </section>
    </x-ui.filter-layout>
</x-layouts.app>
