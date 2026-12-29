{{-- ⭐ সার্ভিসের ফাঁক ১১২ — আটকানো (চুরি/হারানো) যন্ত্রের তালিকা ([[BlockedDeviceController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.blocked_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.blocked_title')" :subtitle="__('service::field.blocked_hint')" />

    <form method="POST" action="{{ route('service.blocked.store') }}" data-blocked-add class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-5">
        @csrf
        <x-ui.field name="code" :label="__('service::field.blocked_code')" required />
        <x-ui.select name="reason" :label="__('service::field.blocked_reason')" required placeholder="—"
            :options="collect(\App\Modules\Service\Models\BlockedDevice::REASONS)->mapWithKeys(fn ($r) => [$r => __('service::field.blocked_reason_is.'.$r)])->all()" />
        <x-ui.field name="reported_by" :label="__('service::field.blocked_reported_by')" />
        <x-ui.field name="note" :label="__('service::field.note')" />
        <div class="flex items-end"><x-ui.button type="submit">{{ __('service::field.blocked_add') }}</x-ui.button></div>
    </form>

    {{-- ⓘ খোঁজা শেয়ার্ড টুলবারের ঘরে (ToolbarTest; look19, ১৯ ডিসেম্বর ২০২৬) — `q` একই, টুলবার পাতার GET ফর্মের ভেতরে (টাইপ করলে ফর্মটাই জমা) --}}
    <div class="mb-3"><form method="GET" action="{{ route('service.blocked.index') }}"><x-ui.toolbar :search-placeholder="__('service::field.blocked_code')" :filter="false" :export="false" :share="false" :print="false" :refresh="false" :density="false" /></form></div>

    <section data-boxed data-blocked-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($rows as $r)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div>
                        <span class="font-mono font-semibold">{{ $r->code }}</span>
                        <x-ui.badge tone="danger">{{ __('service::field.blocked_reason_is.'.$r->reason) }}</x-ui.badge>
                        <div class="text-xs text-(--color-ink-muted)">{{ $r->created_at?->format('d/m/Y') }}{{ $r->reported_by ? ' · '.$r->reported_by : '' }}{{ $r->note ? ' · '.$r->note : '' }}</div>
                    </div>
                    <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('service.blocked.destroy', ['device' => $r->id]) }}" class="flex items-end gap-2">
                        @csrf
                        @method('DELETE')
                        <x-ui.field name="why" :id="'why-'.$r->id" :label="__('service::field.blocked_why_remove')" required />
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.blocked_remove') }}</x-ui.button>
                    </form>
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
        <x-ui.list-totals :rows="$rows" />
        <div class="mt-3">{{ $rows->links() }}</div>
    </section>
</x-layouts.app>
