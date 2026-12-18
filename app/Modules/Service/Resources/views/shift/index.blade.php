{{-- ⭐ সার্ভিসের ফাঁক ১৫৪ — শিফট শেষের হস্তান্তর নোট ([[ShiftNoteController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.shift_notes') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.shift_notes')" :subtitle="__('service::field.shift_hint')" />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <form method="POST" action="{{ route('service.shift.store') }}" data-shift-add class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        @csrf
        <div class="sm:col-span-2">
            <label for="shift-note" class="text-sm font-medium">{{ __('service::field.shift_note') }}</label>
            <textarea id="shift-note" name="note" rows="3" required maxlength="1000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('note') }}</textarea>
            @error('note') <p class="mt-1 text-xs text-(--color-badge-danger-ink)">{{ $message }}</p> @enderror
        </div>
        <div class="grid content-end gap-2">
            <x-ui.select name="to_user_id" :label="__('service::field.shift_for')" :options="$people" :placeholder="__('service::field.shift_anyone')" />
            <p class="text-xs text-(--color-ink-muted)" data-shift-mine="{{ $mine }}">{{ __('service::field.shift_jobs_attached', ['n' => $mine]) }}</p>
            <x-ui.button type="submit">{{ __('service::field.shift_hand_over') }}</x-ui.button>
        </div>
    </form>

    <section data-boxed data-shift-list class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($notes as $n)
                <li class="grid gap-1 py-2" data-shift-note="{{ $n->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs text-(--color-ink-muted)">
                            {{ $n->created_at?->format('d M Y H:i') }} · {{ $n->writer?->name ?? '—' }} → {{ $n->receiver?->name ?? __('service::field.shift_anyone') }}
                        </span>
                        @if ($n->read_at)
                            <x-ui.badge tone="success">{{ __('service::field.shift_read_by', ['name' => $n->reader?->name ?? '—', 'at' => $n->read_at->format('H:i')]) }}</x-ui.badge>
                        @elseif ($n->readableBy((int) auth()->id()))
                            <form method="POST" action="{{ route('service.shift.read', ['note' => $n->id]) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('service::field.shift_mark_read') }}</x-ui.button>
                            </form>
                        @else
                            <x-ui.badge tone="pending">{{ __('service::field.shift_unread') }}</x-ui.badge>
                        @endif
                    </div>
                    <p class="whitespace-pre-line">{{ $n->note }}</p>
                    @if ($n->job_ids)
                        <div class="flex flex-wrap gap-2 text-xs">
                            @foreach ((array) $n->job_ids as $id)
                                @if ($jobs->has($id))
                                    <a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $id]) }}">{{ $jobs[$id]->document_no }}</a>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</li>
            @endforelse
        </ul>
        <x-ui.list-totals :rows="$notes" />
        <div class="mt-3">{{ $notes->links() }}</div>
    </section>
</x-layouts.app>
