{{-- ⭐ সার্ভিসের ফাঁক ১৭১, ১৭২ — কাজের ধাপের তালিকা: টিক দিয়ে শেষ, ছাঁচ থেকে আনা; খোলা ধাপ থাকলে "মেরামত হয়েছে" নয় --}}
@php($steps = \App\Modules\Service\Models\JobStep::query()->with('doneBy')->where('job_card_id', $job->id)->orderBy('position')->get())
@php($stepsOpen = $job->isOpen() && $job->status !== \App\Modules\Service\Models\JobCard::READY)
@if ($steps->isNotEmpty() || $stepsOpen)
<section data-boxed data-job-steps class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="font-semibold">{{ __('service::field.steps_title') }}
        @if ($steps->isNotEmpty())
            <span class="text-sm font-normal text-(--color-ink-muted)">· {{ __('service::field.steps_done_of', ['done' => $steps->whereNotNull('done_at')->count(), 'all' => $steps->count()]) }}</span>
        @endif
    </h2>
    @if ($steps->isNotEmpty())
        <ul class="mt-3 divide-y divide-(--color-border) text-sm">
            @foreach ($steps as $s)
                <li class="flex items-center justify-between gap-3 py-1.5" data-step-row>
                    <span>
                        <x-ui.badge :tone="$s->isDone() ? 'success' : 'pending'">{{ $s->isDone() ? __('service::field.step_done') : __('service::field.step_open') }}</x-ui.badge>
                        {{ $s->title }}
                        @if ($s->isDone())
                            <span class="text-(--color-ink-muted)">· {{ $s->doneBy?->name }} · {{ $s->done_at?->format('d/m H:i') }}</span>
                        @endif
                    </span>
                    @can('update', $job)
                        @if ($stepsOpen)
                            <form method="POST" action="{{ route('service.job.step.toggle', ['job' => $job->id, 'step' => $s->id]) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ $s->isDone() ? __('service::field.step_reopen') : __('service::field.step_finish') }}</x-ui.button>
                            </form>
                        @endif
                    @endcan
                </li>
            @endforeach
        </ul>
    @endif
    @can('update', $job)
        @if ($stepsOpen)
            <div class="mt-3 flex flex-wrap items-end gap-3">
                <form method="POST" action="{{ route('service.job.step', ['job' => $job->id]) }}" class="flex items-end gap-3">
                    @csrf
                    <x-ui.field name="title" :label="__('service::field.step_new')" maxlength="120" required />
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.step_add') }}</x-ui.button>
                </form>
                @if (\App\Modules\Service\Services\JobSteps::template((string) $job->device_type) !== [])
                    <form method="POST" action="{{ route('service.job.step.template', ['job' => $job->id]) }}">
                        @csrf
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.steps_from_template') }}</x-ui.button>
                    </form>
                @endif
            </div>
        @endif
    @endcan
</section>
@endif
