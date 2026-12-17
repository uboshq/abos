{{-- ডিলের পাতায় এই ধাপের প্লেবুক — পরামর্শ, প্রশ্ন, উত্তর ([[CrmPanels]], [[Playbooks]]) --}}
<section data-deal-playbooks class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="font-semibold">{{ __('crm::playbook.panel_title') }}</h2>
    @foreach ($books as $row)
        <article data-playbook="{{ $row['playbook']->public_id }}" class="space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-semibold">{{ $row['playbook']->name }}</h3>
                <div class="flex items-center gap-2">
                    @if ($row['required_left'] > 0)
                        <x-ui.badge tone="pending">{{ __('crm::playbook.required_left', ['n' => $row['required_left']]) }}</x-ui.badge>
                    @else
                        <x-ui.badge tone="success">{{ __('crm::playbook.done_of', ['done' => $row['done'], 'all' => $row['playbook']->questions->count()]) }}</x-ui.badge>
                    @endif
                    @if ($canAnswer ?? true)
                        <x-ui.button tone="secondary" :href="route('crm.playbook.fill', [$deal->id, $row['playbook']->id])">{{ __('crm::playbook.answer') }}</x-ui.button>
                    @endif
                </div>
            </div>
            @if ($row['playbook']->guidance)
                <p class="whitespace-pre-line text-sm text-(--color-ink-muted)">{{ $row['playbook']->guidance }}</p>
            @endif
            <dl class="grid gap-2 text-sm sm:grid-cols-2">
                @foreach ($row['playbook']->questions as $q)
                    <div>
                        <dt class="text-(--color-ink-muted)">{{ $q->question }}@if ($q->is_required) *@endif</dt>
                        <dd>{{ isset($row['answers'][$q->id]) ? ($q->kind === 'yes_no' ? __('crm::playbook.' . $row['answers'][$q->id]->answer) : $row['answers'][$q->id]->answer) : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </article>
    @endforeach
</section>
