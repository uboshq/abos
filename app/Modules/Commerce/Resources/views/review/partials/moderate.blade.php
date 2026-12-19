{{-- ⭐ এক মতামতের উত্তর আর ছাপা বা লুকানো ([[ReviewController::decide()]]); তালিকার ঘরে --}}
<form method="POST" action="{{ route('commerce.review.decide', $r) }}" class="flex flex-wrap items-end gap-2">
    @csrf
    <div class="w-48"><x-ui.field name="reply" :id="'reply-'.$r->id" :label="__('commerce::review.reply')" maxlength="1000" /></div>
    @if ($r->status !== 'published')
        <x-ui.button type="submit" name="status" value="published" tone="secondary">{{ __('commerce::review.act.publish') }}</x-ui.button>
    @endif
    @if ($r->status !== 'hidden')
        <x-ui.button type="submit" name="status" value="hidden" tone="danger">{{ __('commerce::review.act.hide') }}</x-ui.button>
    @endif
</form>
