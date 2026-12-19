{{-- একটা ইভেন্ট — লিংক, গোনা, দরজায় কোড, কে নাম লেখালেন ([[EventController::show()]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    $peopleColumns = [
        ['key' => 'name', 'label' => __('crm::event.name'), 'render' => fn ($p) => $p->name],
        ['key' => 'contact', 'label' => __('crm::event.contact'), 'render' => fn ($p) => ($p->phone !== null ? $fieldGuard->phone($p->phone) : $fieldGuard->email($p->email)) ?: '-'],
        ['key' => 'status', 'label' => __('crm::event.state'), 'width' => '9rem', 'render' => fn ($p) => __('crm::event.status.' . $p->status)],
        ['key' => 'lead', 'label' => __('crm::event.lead'), 'width' => '7rem',
         'render' => fn ($p) => $p->lead_id && auth()->user()?->can('sales.lead.view')
             ? new \Illuminate\Support\HtmlString('<a class="text-(--color-link) hover:underline" href="' . e(route('sales.lead.show', $p->lead_id)) . '">#' . e((string) $p->lead_id) . '</a>')
             : '-'],
    ];
    /* ⛔ দরজার কোড পর্দায় থাকে, নামানো ফাইলে নয় — ফাইল ঘুরে বেড়ায়, কোড দিয়ে অন্য কেউ ঢুকতে পারত (abos-64) */
    if (! app(\App\Core\Services\ListExport::class)->wanted()) {
        array_splice($peopleColumns, 2, 0, [['key' => 'code', 'label' => __('crm::event.code'), 'width' => '7rem', 'render' => fn ($p) => (string) $p->code]]);
    }
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $event->title }}</x-slot:title>

    <x-slot:header>
        {{-- ⓘ "⋯" — সম্পাদনা · ছাপা (?print=1 নিজে ছাপে) · তালিকা (House-Rules, CO ২০ ডিসেম্বর) --}}
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.event.index'), 'icon' => 'list'],
        ]" :title="$event->title" :subtitle="$event->starts_at->format('d M Y, H:i') . ' – ' . $event->ends_at->format('H:i')" />
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    <section data-boxed class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-2">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::event.address') }}</p>
            <x-ui.field cell readonly name="link" id="crm-event-show-link-1" label="{{ __('crm::event.address') }}" type="text" value="{{ $link }}" class="w-full text-xs" />
        </div>
        <div class="text-sm" data-event-counts>
            @foreach ($counts as $status => $n)
                <span class="mr-3">{{ __('crm::event.status.' . $status) }}: <strong class="tabular-nums">{{ $n }}</strong></span>
            @endforeach
            @if ($left !== null)
                <span>{{ __('crm::event.left') }}: <strong class="tabular-nums">{{ $left }}</strong></span>
            @endif
        </div>
    </section>

    <div class="mb-4 flex flex-wrap items-end gap-3">
        <form method="POST" action="{{ route('crm.event.checkin', $event->id) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <x-ui.field name="code" :label="__('crm::event.door_code')" :value="old('code')" required />
            <x-ui.button type="submit" tone="primary">{{ __('crm::event.check_in') }}</x-ui.button>
        </form>
        @if ($canManage)
            @if ($event->ends_at->isPast())
                <form method="POST" action="{{ route('crm.event.noshows', $event->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('crm::event.mark_no_shows') }}</x-ui.button>
                </form>
            @endif
            @if ($event->is_open)
                <form method="POST" action="{{ route('crm.event.close', $event->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('crm::event.close') }}</x-ui.button>
                </form>
            @endif
        @endif
    </div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        {{-- ⓘ x-ui.table — তাই "তালিকা নামানো" চাবিতে CSV/xlsx (রপ্তানির খাতায় লেখা হয়; [[ExportListing]]) --}}
        @if (\App\Core\Services\ListExport::mayExport(auth()->user()))
            <div class="mb-2 flex justify-end">
                <x-ui.button tone="secondary" :href="request()->fullUrlWithQuery(['export' => 'csv'])">{{ __('crm::event.export') }}</x-ui.button>
            </div>
        @endif
        @if ($peopleCut)
            <p role="status" data-people-cut class="mb-2 rounded-(--radius-field) bg-(--color-badge-pending-bg) px-3 py-2 text-xs text-(--color-badge-pending-ink)">{{ __('crm::event.people_cut', ['n' => \App\Modules\Crm\Http\Controllers\EventController::PEOPLE_MAX]) }}</p>
        @endif
        <div data-event-people>
            <x-ui.table :rows="$people" :columns="$peopleColumns" :view-url="fn ($p) => $p->lead_id && auth()->user()?->can('sales.lead.view') ? route('sales.lead.show', $p->lead_id) : null" :empty="__('crm::event.nobody')" />
        </div>
    </section>
</x-layouts.app>
