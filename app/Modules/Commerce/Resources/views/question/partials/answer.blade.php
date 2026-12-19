{{-- ⭐ এক প্রশ্নের উত্তর বা লুকানো — তালিকার ঘরে ([[QuestionController::decide()]]) --}}
<form method="POST" action="{{ route('commerce.question.decide', $q) }}" class="flex flex-wrap items-end gap-2">
    @csrf
    <label for="answer-{{ $q->id }}" class="sr-only">{{ __('commerce::question.answer') }}</label>
    <textarea id="answer-{{ $q->id }}" name="answer" rows="2" maxlength="1000" placeholder="{{ __('commerce::question.answer') }}"
              class="w-64 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">{{ $q->answer }}</textarea>
    <x-ui.button type="submit" name="act" value="answer" tone="secondary">{{ __('commerce::question.act.answer') }}</x-ui.button>
</form>
