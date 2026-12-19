{{-- ⭐ CRM চতুর্থ ফাঁক ২২ — স্পিড-টু-লিড ([[SpeedToLeadController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::speed.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::speed.title')" :subtitle="__('crm::speed.title_note')" />
    </x-slot:header>

    <x-ui.errors />

    <form method="GET" action="{{ route('crm.speed.index') }}" id="list-form" class="mb-4 flex flex-wrap items-end gap-3">

        {{-- ⓘ ABOS-এর বার (ba3, 20 Dec 2026) — এই ছাঁকনির ফর্মেই, তাই কলাম আর ঘনত্ব বদলালেও বাছা মাস/ধরন থাকে --}}

        <div class="basis-full"><x-ui.toolbar :title="__('crm::speed.title')" :search="false" :filter="false" :share="false" :print="false" /></div>
        <x-ui.field name="from" id="speed-from" type="date" :label="__('crm::speed.from')" :value="$from->toDateString()" />
        <x-ui.field name="to" id="speed-to" type="date" :label="__('crm::speed.to')" :value="$to->toDateString()" />
        <x-ui.select name="owner" id="speed-owner" :label="__('crm::speed.owner')" :options="['' => __('crm::speed.everyone')] + $people" :selected="$owner" />
        <x-ui.button type="submit" tone="primary">{{ __('crm::speed.show') }}</x-ui.button>
    </form>

    <p data-speed-totals class="mb-4 text-sm">{{ __('crm::speed.totals', [
        'leads' => $all['leads'], 'touched' => $all['touched'], 'waiting' => $all['waiting'],
        'median' => $all['median'] !== null ? __('crm::speed.minutes', ['n' => $all['median']]) : '—',
        'hour' => $all['hour'] ?? '—', 'day' => $all['day'] ?? '—',
    ]) }}</p>

    <section data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 font-semibold">{{ __('crm::speed.by_person') }}</h2>
        {{-- ⓘ জন প্রতি গতি — হিসাবের রিপোর্ট (SpeedToLead), সারি মানুষ, রেকর্ড নয় --}}
        <x-ui.table :rows="$board" :empty="__('crm::speed.no_leads')" :columns="[
            ['key' => 'owner', 'label' => __('crm::speed.owner'), 'render' => fn ($p) => $p['owner'] ?? __('crm::speed.nobody')],
            ['key' => 'leads', 'label' => __('crm::speed.leads'), 'numeric' => true, 'render' => fn ($p) => (string) $p['leads']],
            ['key' => 'touched', 'label' => __('crm::speed.touched'), 'numeric' => true, 'render' => fn ($p) => (string) $p['touched']],
            ['key' => 'waiting', 'label' => __('crm::speed.waiting'), 'numeric' => true, 'render' => fn ($p) => (string) $p['waiting']],
            ['key' => 'median', 'label' => __('crm::speed.median'), 'numeric' => true, 'render' => fn ($p) => $p['median'] !== null ? __('crm::speed.minutes', ['n' => $p['median']]) : '—'],
            ['key' => 'hour', 'label' => __('crm::speed.in_hour'), 'numeric' => true, 'render' => fn ($p) => $p['hour'] !== null ? $p['hour'].'%' : '—'],
            ['key' => 'day', 'label' => __('crm::speed.in_day'), 'numeric' => true, 'render' => fn ($p) => $p['day'] !== null ? $p['day'].'%' : '—'],
        ]" />
    </section>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('crm::speed.untouched') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('crm::speed.untouched_note') }}</p>
        {{-- ⓘ ছোঁয়া হয়নি এমন লিড — ⋮ থেকে লিডটা খোলা --}}
        <x-ui.table :rows="$waiting" :row-attributes="fn ($r) => ['data-lead' => $r['document_no']]" :empty="__('crm::speed.all_touched')"
                    :view-url="fn ($r) => isset($r['id']) ? route('sales.lead.show', $r['id']) : null" :columns="[
            ['key' => 'document_no', 'label' => __('crm::speed.lead'),
             'render' => fn ($r) => new \Illuminate\Support\HtmlString(e((string) $r['document_no']).'<span class=\'block text-xs text-(--color-ink-muted)\'>'.e((string) $r['name']).'</span>')],
            ['key' => 'owner', 'label' => __('crm::speed.owner'), 'width' => '10rem', 'render' => fn ($r) => $r['owner'] ?? __('crm::speed.nobody')],
            ['key' => 'came_in', 'label' => __('crm::speed.came_in'), 'width' => '10rem', 'render' => fn ($r) => \Carbon\CarbonImmutable::parse($r['created_at'])->format('d M Y, H:i')],
        ]" />
        <div class="mt-3"><x-ui.pager :rows="$waiting" /></div>
        <x-ui.list-totals :rows="$waiting" />
    </section>
</x-layouts.app>
