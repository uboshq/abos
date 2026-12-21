{{-- ⭐ CRM তৃতীয় ফাঁক ১৮ — একজন দর্শকের দেখা পাতা ([[VisitController::show()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::visits.visitor_no', ['no' => $visitor->id]) }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.visits.index'), 'icon' => 'list'],
        ]" :title="__('crm::visits.visitor_no', ['no' => $visitor->id])" :subtitle="$visitor->widget?->name" />
    </x-slot:header>
    <x-ui.errors />
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <p>{{ __('crm::visits.consented', ['at' => $visitor->consented_at?->format('d M Y H:i')]) }}</p>
        <p class="text-xs text-(--color-ink-muted)">“{{ $visitor->consent_text }}”</p>
        @if ($visitor->conversation_id)
            <p class="mt-2"><a class="text-(--color-link) underline" href="{{ route('crm.inbox.show', $visitor->conversation_id) }}">{{ __('crm::visits.open_chat') }}</a></p>
        @endif
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="mb-2 text-sm">{{ __('crm::visits.page_count', ['count' => $pages->total()]) }}</p>
        {{-- ⓘ এই দর্শকের দেখা পাতা — রেকর্ডের ভেতরের সারি --}}
        <x-ui.table :rows="$pages" :columns="[
            ['key' => 'when', 'label' => __('crm::visits.when'), 'width' => '10rem', 'render' => fn ($p) => $p->at?->format('d M Y H:i')],
            ['key' => 'page', 'label' => __('crm::visits.page'), 'wrap' => true,
             'render' => fn ($p) => new \Illuminate\Support\HtmlString(e((string) ($p->title ?: $p->path)).' <span class=\'text-xs text-(--color-ink-muted)\'>'.e((string) $p->path).'</span>')],
            ['key' => 'from', 'label' => __('crm::visits.from_site'), 'wrap' => true, 'render' => fn ($p) => $p->referrer ?: '-'],
        ]" />
        <x-ui.pager :rows="$pages" />
        <x-ui.list-totals :rows="$pages" />
    </section>
</x-layouts.app>
