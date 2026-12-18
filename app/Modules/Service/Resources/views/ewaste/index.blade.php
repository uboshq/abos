{{-- ⭐ সার্ভিসের ফাঁক ১৫৬ — ই-বর্জ্যের খাতা ([[EwasteController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.ewaste') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.ewaste')" :subtitle="__('service::field.ewaste_hint')" />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <form method="POST" action="{{ route('service.ewaste.store') }}" data-ewaste-add class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @csrf
        <h2 class="text-sm font-semibold">{{ __('service::field.ewaste_pending', ['n' => $pending->count()]) }}</h2>
        @error('line_ids') <p class="text-xs text-(--color-badge-danger-ink)">{{ $message }}</p> @enderror
        <ul class="grid gap-1 text-sm sm:grid-cols-2 lg:grid-cols-3" data-ewaste-pending>
            @forelse ($pending as $l)
                <li>
                    <label class="flex min-h-(--spacing-touch) items-center gap-2">
                        <input type="checkbox" name="line_ids[]" value="{{ $l->id }}" class="size-4" @checked(in_array($l->id, (array) old('line_ids', []))) data-ewaste-line="{{ $l->id }}">
                        <span>{{ $l->jobCard?->document_no }} · {{ $l->description }} × {{ \App\Core\Support\Money::quantity($l->qty) }}</span>
                    </label>
                </li>
            @empty
                <li class="text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
        @if ($pending->isNotEmpty())
            <div class="grid gap-3 sm:grid-cols-5">
                <x-ui.field name="recycler" :label="__('service::field.ewaste_recycler')" required />
                <x-ui.field name="certificate_no" :label="__('service::field.ewaste_certificate')" />
                <x-ui.field name="weight_kg" inputmode="decimal" :label="__('service::field.ewaste_weight')" required />
                <x-ui.field name="handed_on" type="date" :label="__('service::field.ewaste_handed_on')" :value="old('handed_on', now()->toDateString())" required />
                <x-ui.field name="note" :label="__('service::field.note')" />
            </div>
            <div><x-ui.button type="submit">{{ __('service::field.ewaste_hand_over') }}</x-ui.button></div>
        @endif
    </form>

    <section data-boxed data-ewaste-lots class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($lots as $lot)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-ewaste-lot="{{ $lot->id }}">
                    <span>{{ $lot->handed_on?->format('d M Y') }} · {{ $lot->recycler }}{{ $lot->certificate_no ? ' · '.$lot->certificate_no : '' }}</span>
                    <span class="tabular-nums">{{ __('service::field.ewaste_lot_size', ['n' => $lot->lines_count, 'kg' => rtrim(rtrim((string) $lot->weight_kg, '0'), '.')]) }}</span>
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
        <x-ui.list-totals :rows="$lots" />
        <div class="mt-3">{{ $lots->links() }}</div>
    </section>
</x-layouts.app>
