{{-- প্লেবুক — তালিকা, পাতা ভাগ, মোট; কোন ধাপের, কয়টা প্রশ্ন, কয়টা ডিলে উত্তর ([[PlaybookController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::playbook.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::playbook.title')" :subtitle="__('crm::playbook.title_note')" />
    </x-slot:header>

    @if (session('saved'))
        <div role="status"
             class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm
                    text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <section data-boxed class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-3">
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::playbook.total') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['all'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::playbook.active') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['active'] }}</p>
        </div>
        <div>
            <p class="text-xs text-(--color-ink-muted)">{{ __('crm::playbook.deals') }}</p>
            <p class="font-semibold tabular-nums">{{ $totals['deals'] }}</p>
        </div>
    </section>

    <div class="mb-3">
        <x-ui.button tone="primary" icon="plus" :href="route('crm.playbook.create')">{{ __('crm::playbook.new') }}</x-ui.button>
    </div>

    <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        @if ($books->isEmpty())
            <x-ui.empty-state :message="__('crm::playbook.none')" />
        @else
            <table class="ui-list w-full text-sm">
                <thead>
                    <tr>
                        <th scope="col" class="text-left">{{ __('crm::playbook.name') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::playbook.stage') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::playbook.questions') }}</th>
                        <th scope="col" class="text-right">{{ __('crm::playbook.deals') }}</th>
                        <th scope="col" class="text-left">{{ __('crm::playbook.state') }}</th>
                        <th scope="col" class="text-right"><span class="sr-only">{{ __('crm::playbook.close') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($books as $book)
                        <tr>
                            <td>{{ $book->name }}</td>
                            <td>{{ $book->stage_id ? ($stages[$book->stage_id] ?? '—') : __('crm::playbook.every_stage') }}</td>
                            <td class="text-right tabular-nums">{{ $book->questions_count }}</td>
                            <td class="text-right tabular-nums">{{ (int) ($answeredDeals[$book->id] ?? 0) }}</td>
                            <td><x-ui.badge :tone="$book->is_active ? 'success' : 'neutral'">{{ $book->is_active ? __('crm::playbook.on') : __('crm::playbook.off') }}</x-ui.badge></td>
                            <td class="text-right">
                                @if ($book->is_active)
                                    <form method="POST" action="{{ route('crm.playbook.close', $book->id) }}">
                                        @csrf
                                        <x-ui.button type="submit" tone="secondary">{{ __('crm::playbook.close') }}</x-ui.button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <x-ui.pager :rows="$books" />
        @endif
    </section>
</x-layouts.app>
