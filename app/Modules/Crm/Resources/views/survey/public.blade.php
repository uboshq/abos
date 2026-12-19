{{-- ⭐ গ্রাহকের জরিপ-পাতা ([[SurveyAnswerController]]) — CSAT ১–৫, NPS ০–১০ --}}
@php
    $scores = $survey->kind === 'csat' ? range(1, 5) : range(0, 10);
@endphp
<x-auth.plain :title="__('crm::survey.page_' . $survey->kind)" :lead="$company?->name() ?? ''">
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <x-ui.errors />

    @if ($survey->status === 'answered')
        <p class="text-sm">{{ __('crm::survey.answered', ['score' => $survey->score]) }}</p>
    @elseif ($open)
        <form method="POST" action="{{ route('crm.survey.answer', $token) }}" class="grid gap-3">
            @csrf
            <fieldset>
                <legend class="mb-2 text-sm font-medium">{{ __('crm::survey.question_' . $survey->kind) }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($scores as $score)
                        <label class="flex items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-3 py-2 text-sm">
                            <input type="radio" name="score" value="{{ $score }}" required @checked((string) old('score') === (string) $score)>
                            {{ $score }}
                        </label>
                    @endforeach
                </div>
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('crm::survey.scale_' . $survey->kind) }}</p>
            </fieldset>
            <div class="block">
                <label for="crm-survey-public-comment" class="mb-1 block text-sm font-medium">{{ __('crm::survey.comment') }}</label>
                <textarea id="crm-survey-public-comment" name="comment" rows="3" maxlength="1000"
                          class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ old('comment') }}</textarea>
            </div>
            <x-ui.button type="submit" tone="primary">{{ __('crm::survey.send') }}</x-ui.button>
        </form>
    @else
        <p class="text-sm text-(--color-ink-muted)">{{ __('crm::survey.closed') }}</p>
    @endif
</x-auth.plain>
