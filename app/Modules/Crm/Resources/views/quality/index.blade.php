{{-- ⭐ CRM চতুর্থ ফাঁক ২৫ — ডেটার মান ([[DataQualityController]]) --}}
@php
    $columns = [
        ['key' => 'record', 'label' => __('crm::quality.record'),
         'render' => fn ($r) => new \Illuminate\Support\HtmlString(match ($object) {
             'customers' => e((string) $r['code']).'<span class="block text-xs text-(--color-ink-muted)">'.e((string) ($r['name_bn'] ?: $r['name_en'])).'</span>',
             'contacts' => e((string) $r['name']),
             default => e((string) $r['document_no']).'<span class="block text-xs text-(--color-ink-muted)">'.e((string) $r['name']).' · '.e($people[(int) $r['owner_user_id']] ?? '—').'</span>',
         })],
        ['key' => 'score', 'label' => __('crm::quality.score'), 'numeric' => true, 'width' => '7rem',
         'render' => fn ($r) => view('crm::partials.badge', ['tone' => $r['score'] >= 80 ? 'success' : ($r['score'] >= 50 ? 'pending' : 'danger'), 'text' => $r['score'].'%'])],
        ['key' => 'missing', 'label' => __('crm::quality.missing'), 'wrap' => true,
         'render' => fn ($r) => collect($r['missing'])->map(fn ($f) => __('crm::quality.fields.'.$f))->implode(', ') ?: '—'],
    ];
@endphp
@php
    // ⭐ ছাঁকনি — পাতার আগের চাবিতেই, এখন সব তালিকার একই প্যানেলে (মালিক, ৩০ ডিসেম্বর ২০২৬: "তালিকার পাশে ফিল্টার বার … সব জায়গায়")
    $filters = \App\Core\ListFilter\Facets::panel([
        $object !== 'leads' ? null : \App\Core\ListFilter\Facets::pick('owner', __('crm::quality.owner'), $people, __('crm::quality.everyone')),
    ]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::quality.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::quality.title')" :subtitle="__('crm::quality.title_note')" />
    </x-slot:header>

    <nav class="mb-3 flex flex-wrap items-end gap-3 text-sm" aria-label="{{ __('crm::quality.title') }}">
        @foreach (\App\Modules\Crm\Http\Controllers\DataQualityController::OBJECTS as $o)
            <a href="{{ route('crm.quality.index', ['object' => $o]) }}" @class(['underline', 'font-semibold' => $object === $o])>{{ __('crm::quality.objects.' . $o) }}</a>
        @endforeach
    </nav>

        <x-ui.filter-layout :filters="$filters" form="list-form">
        <form method="GET" action="{{ route('crm.quality.index') }}" id="list-form" class="contents">
            <input type="hidden" name="object" value="{{ $object }}">
            {{-- ⓘ ABOS-এর বার (ba3, 20 Dec 2026) — এই ছাঁকনির ফর্মেই, তাই কলাম আর ঘনত্ব বদলালেও বাছা মাস/ধরন থাকে --}}
            <x-ui.toolbar :title="__('crm::quality.title')" :columns="$columns" :search="false" :facets="$filters" :share="false" :print="false" />
        </form>

    <p data-quality-totals class="mb-4 text-sm">{{ __('crm::quality.totals', ['n' => $found['total'], 'avg' => $found['average'] ?? '—']) }}</p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::quality.by_field') }}</h2>
        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm sm:grid-cols-4">
            @foreach ($found['fields'] as $f)
                <dt>{{ __('crm::quality.fields.' . $f) }}</dt>
                <dd class="tabular-nums">{{ $found['fill'][$f] !== null ? $found['fill'][$f] . '%' : '—' }}</dd>
            @endforeach
        </dl>
    </section>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('crm::quality.worklist') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::quality.worklist_note') }}</p>
        {{-- ⓘ মানের তালিকা মুহূর্তে গোনা (DataQuality), ধরন উপরের ট্যাবে — ⋮ থেকে রেকর্ডটা খোলা --}}
        <x-ui.table :rows="$found['rows']" :columns="$columns" :row-attributes="fn ($r) => ['data-quality-row' => $r['id']]"
                    :view-url="fn ($r) => match ($object) { 'customers' => route('customer.show', $r['id']), 'leads' => route('sales.lead.show', $r['id']), default => null }"
                    :empty="__('crm::quality.none')" />
        <div class="mt-3"><x-ui.pager :rows="$found['rows']" /></div>
        <x-ui.list-totals :rows="$found['rows']" />
    </section>

    @if ($object === 'leads')
        <section data-boxed data-quality-quiet class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('crm::quality.quiet', ['n' => $quietCount, 'days' => \App\Modules\Crm\Services\DataQuality::QUIET_DAYS]) }}</h2>
            @forelse ($quiet as $q)
                <p class="text-sm">{{ $q['document_no'] }} · {{ $q['name'] }} <span class="text-xs text-(--color-ink-muted)">{{ $people[(int) $q['owner_id']] ?? '—' }} · {{ \Carbon\CarbonImmutable::parse($q['updated_at'])->format('d M Y') }}</span></p>
            @empty
                <p class="text-sm text-(--color-ink-muted)">{{ __('crm::quality.no_quiet') }}</p>
            @endforelse
        </section>
    @endif
    </x-ui.filter-layout>
</x-layouts.app>
