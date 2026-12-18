{{-- ⭐ সার্ভিসের ফাঁক ১৮৬ — কাউন্টারের "আজ" পর্দা ([[TodayController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.today_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.today_title')" :subtitle="$today->translatedFormat('l, d F Y')" />

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach (['late' => [$late, 'danger'], 'due' => [$due, 'pending'], 'ready' => [$ready, 'success']] as $part => [$rows, $tone])
            <section data-boxed data-today="{{ $part }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 flex items-center gap-2 font-semibold">
                    {{ __('service::field.today_'.$part) }} <x-ui.badge :tone="$tone">{{ $rows->count() }}</x-ui.badge>
                </h2>
                @if ($rows->isEmpty())
                    <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.today_none') }}</p>
                @else
                    <ul class="divide-y divide-(--color-border) text-sm">
                        @foreach ($rows as $job)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-1.5" data-today-job="{{ $job->id }}">
                                <span>
                                    <a class="font-medium text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $job->id]) }}">{{ $job->document_no }}</a>
                                    · {{ $job->customer_name }} · {{ $job->customer_phone }} · {{ $job->deviceName() }}
                                </span>
                                <span class="text-xs text-(--color-ink-muted)">
                                    @if ($part === 'ready')
                                        {{ __('service::field.today_ready_since', ['when' => $job->stage_since?->diffForHumans()]) }}
                                    @else
                                        {{ __('service::field.state_is.'.$job->status) }} · {{ $job->promised_on?->format('d/m') }}
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endforeach

        <section data-boxed data-today="bookings" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 flex items-center gap-2 font-semibold">{{ __('service::field.today_bookings') }} <x-ui.badge tone="info">{{ $bookings->count() }}</x-ui.badge></h2>
            @if ($bookings->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.today_none') }}</p>
            @else
                <ul class="divide-y divide-(--color-border) text-sm">
                    @foreach ($bookings as $b)
                        <li class="py-1.5" data-today-booking="{{ $b->id }}">
                            {{ $b->preferred_slot ? __('service::field.slot_is.'.$b->preferred_slot) : '—' }} · {{ $b->name }} · {{ $b->phone }} · {{ trim($b->brand.' '.$b->model) }}
                        </li>
                    @endforeach
                </ul>
                <a class="mt-2 inline-block text-sm text-(--color-link) hover:underline" href="{{ route('service.booking.index') }}">{{ __('service::field.today_open_list') }}</a>
            @endif
        </section>

        <section data-boxed data-today="calls" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 flex items-center gap-2 font-semibold">{{ __('service::field.today_calls') }} <x-ui.badge tone="info">{{ $calls->count() }}</x-ui.badge></h2>
            @if ($calls->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.today_none') }}</p>
            @else
                <ul class="divide-y divide-(--color-border) text-sm">
                    @foreach ($calls as $c)
                        <li class="py-1.5" data-today-call="{{ $c->job_card_id }}">
                            {{ $c->next_at?->format('H:i') }} ·
                            <a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $c->job_card_id]) }}">{{ $c->job?->document_no }}</a>
                            · {{ $c->job?->customer_name }} · {{ $c->job?->customer_phone }}{{ $c->note ? ' · '.$c->note : '' }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section data-boxed data-today="visits" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 flex items-center gap-2 font-semibold">{{ __('service::field.today_visits') }} <x-ui.badge tone="info">{{ $visits->count() }}</x-ui.badge></h2>
            @if ($visits->isEmpty())
                <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.today_none') }}</p>
            @else
                <ul class="divide-y divide-(--color-border) text-sm">
                    @foreach ($visits as $v)
                        <li class="py-1.5" data-today-visit="{{ $v->id }}">
                            {{ $v->scheduled_at?->format('H:i') }} ·
                            <a class="text-(--color-link) hover:underline" href="{{ route('service.field.show', ['visit' => $v->id]) }}">{{ $v->job?->document_no }}</a>
                            · {{ $v->job?->customer_name }} · {{ $v->technician?->name() ?? '—' }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.app>
