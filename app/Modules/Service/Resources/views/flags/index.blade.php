{{-- ⭐ সার্ভিসের ফাঁক ১২৪ — গ্রাহকের সতর্কতার তালিকা ([[CustomerFlagController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.flags_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.flags_title')" :subtitle="__('service::field.flags_hint')" />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    {{-- ⓘ খোঁজা শেয়ার্ড টুলবারের ঘরে (ToolbarTest; look19, ১৯ ডিসেম্বর ২০২৬) — `q` একই, টুলবার পাতার GET ফর্মের ভেতরে (টাইপ করলে ফর্মটাই জমা) --}}
    <div class="mb-3"><form method="GET" action="{{ route('service.flags.index') }}"><x-ui.toolbar :search-placeholder="__('service::field.customer_phone')" :filter="false" :export="false" :share="false" :print="false" :refresh="false" :density="false" /></form></div>

    <section data-boxed data-flag-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($rows as $r)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div>
                        <span class="font-mono font-semibold">{{ $r->phone }}</span>
                        <x-ui.badge :tone="$r->tone()">{{ __('service::field.flag_is.'.$r->kind) }}</x-ui.badge>
                        <div class="text-xs text-(--color-ink-muted)">{{ $r->created_at?->format('d/m/Y') }}{{ $r->note ? ' · '.$r->note : '' }}</div>
                    </div>
                    <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('service.flags.destroy', ['flag' => $r->id]) }}" class="flex items-end gap-2">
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
