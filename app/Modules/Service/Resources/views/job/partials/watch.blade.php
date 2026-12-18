{{-- ⭐ সার্ভিসের ফাঁক ১৮৯ — জব নজরে রাখা --}}
@php($watchers = \App\Modules\Service\Models\JobWatcher::query()->with('user')->where('job_card_id', $job->id)->get())
@php($iWatch = $watchers->contains('user_id', auth()->id()))
<section data-boxed data-job-watch class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
    <span>
        <b>{{ __('service::field.watchers') }}</b>:
        {{ $watchers->isEmpty() ? '—' : $watchers->map(fn ($w) => $w->user?->name)->filter()->implode(', ') }}
    </span>
    <form method="POST" action="{{ route('service.job.watch', ['job' => $job->id]) }}">
        @csrf
        <x-ui.button type="submit" tone="secondary" data-watch-toggle="{{ $iWatch ? 'on' : 'off' }}">{{ $iWatch ? __('service::field.watch_stop') : __('service::field.watch_start') }}</x-ui.button>
    </form>
</section>
