{{--
    ⭐ কাজের বোর্ড (কানবান) — S3, পরিকল্পনার অংশ ৪। প্রতি ধাপে এক কলাম; জরুরি আগে, তারপর যেটা ধাপে সবচেয়ে বেশিক্ষণ।
    ⓘ SLA পেরোলে কার্ডের বাঁ দাগ আর সময় লাল; আটকে থাকার কারণ কার্ডেই।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.board') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.page-header :title="__('service::menu.board')" />

    <form method="GET" class="mb-3 flex flex-wrap items-end gap-2">
        <div class="min-w-56">
            <x-ui.select name="technician" :label="__('service::field.technician')" :options="$technicians" :selected="$technician"
                         :placeholder="__('service::field.all_technicians')" />
        </div>
        <x-ui.button type="submit" tone="secondary">{{ __('service::field.check') }}</x-ui.button>
    </form>

    <div class="flex gap-3 overflow-x-auto pb-2">
        @foreach ($columns as $state => $jobs)
            <section data-boxed class="w-64 shrink-0 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <h2 class="flex items-center justify-between border-b border-(--color-border) px-3 py-2 text-sm font-semibold">
                    <span>{{ __('service::field.state_is.'.$state) }}</span>
                    <x-ui.badge tone="info">{{ $jobs->count() }}</x-ui.badge>
                </h2>
                <ul class="space-y-2 p-2">
                    @forelse ($jobs as $job)
                        @php $over = $job->slaBreached(); @endphp
                        <li class="rounded-(--radius-field) border border-(--color-border) border-l-4 p-2 text-sm
                                   {{ $over ? 'border-l-(--color-danger)' : 'border-l-(--color-border)' }}">
                            <a href="{{ route('service.job.show', ['job' => $job->id]) }}" class="font-medium text-(--color-link) hover:underline">{{ $job->document_no }}</a>
                            @if ($job->express) <x-ui.badge tone="danger">{{ __('service::field.express') }}</x-ui.badge> @endif
                            <div>{{ $job->deviceName() }}</div>
                            <div class="text-xs text-(--color-text-muted)">{{ $job->customer_name }} · {{ $job->technician?->name() ?? __('service::field.no_technician') }}</div>
                            <div class="text-xs {{ $over ? 'font-semibold text-(--color-danger)' : 'text-(--color-text-muted)' }}">
                                {{ $job->stage_since?->diffForHumans(null, true) }}@if ($over) · {{ __('service::field.sla_over') }}@endif
                            </div>
                            @if ($job->hold_reason) <div class="text-xs">⏸ {{ $job->hold_reason }}</div> @endif
                        </li>
                    @empty
                        <li class="px-1 py-2 text-xs text-(--color-text-muted)">{{ __('service::field.empty_column') }}</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>
</x-layouts.app>
