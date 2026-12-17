{{-- ডিলে প্লেবুকের উত্তর — প্রশ্নের ধরন অনুযায়ী ঘর; জরুরি প্রশ্নে * ([[Playbooks::answer()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $entry['playbook']->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$entry['playbook']->name" :subtitle="$deal->document_no . ' · ' . $deal->title" />
    </x-slot:header>

    <x-ui.errors />

    @if ($entry['playbook']->guidance)
        <p class="mb-4 whitespace-pre-line rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">{{ $entry['playbook']->guidance }}</p>
    @endif

    <form method="POST" action="{{ route('crm.playbook.answer', [$deal->id, $entry['playbook']->id]) }}" class="space-y-4">
        @csrf
        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            @foreach ($entry['playbook']->questions as $q)
                @php($now = old('answer.' . $q->id, $entry['answers'][$q->id]->answer ?? ''))
                @if ($q->kind === 'text')
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium">{{ $q->question }}@if ($q->is_required) *@endif</span>
                        <textarea name="answer[{{ $q->id }}]" rows="2" maxlength="2000" @required($q->is_required)
                                  class="w-full rounded-(--radius-field) border border-(--color-border)
                                         bg-(--color-surface-card) px-2 py-1 text-sm">{{ $now }}</textarea>
                    </label>
                @else
                    <x-ui.select :name="'answer[' . $q->id . ']'" :id="'answer_' . $q->id"
                                 :label="$q->question . ($q->is_required ? ' *' : '')"
                                 :options="$q->kind === 'yes_no'
                                     ? ['yes' => __('crm::playbook.yes'), 'no' => __('crm::playbook.no')]
                                     : collect($q->choiceList())->mapWithKeys(fn ($c) => [$c => $c])->all()"
                                 :placeholder="__('crm::playbook.not_yet')" :selected="$now" />
                @endif
            @endforeach
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales.opportunity.show', $deal->id)">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
