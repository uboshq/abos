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
                    @if (isset($limits[$state]))
                        {{-- ⭐ ফাঁক ১৮৪ — সীমা পেরোলে লাল --}}
                        <x-ui.badge :tone="($counts[$state] ?? 0) > $limits[$state] ? 'danger' : 'info'" data-wip="{{ $state }}">{{ $jobs->count() }} · {{ __('service::field.wip_of', ['n' => $counts[$state] ?? 0, 'limit' => $limits[$state]]) }}</x-ui.badge>
                    @else
                        <x-ui.badge tone="info">{{ $jobs->count() }}</x-ui.badge>
                    @endif
                </h2>
                <ul class="space-y-2 p-2">
                    @forelse ($jobs as $job)
                        @php $over = $job->slaBreached(); @endphp
                        <li class="rounded-(--radius-field) border border-(--color-border) border-l-4 p-2 text-sm
                                   {{ $over ? 'border-l-(--color-danger)' : 'border-l-(--color-border)' }}">
                            <a href="{{ route('service.job.show', ['job' => $job->id]) }}" class="font-medium text-(--color-link) hover:underline">{{ $job->document_no }}</a>
                            @if ($job->express) <x-ui.badge tone="danger">{{ __('service::field.express') }}</x-ui.badge> @endif
                            <div>{{ $job->deviceName() }}</div>
                            <div class="text-xs text-(--color-ink-muted)">{{ $job->customer_name }} · {{ $job->technician?->name() ?? __('service::field.no_technician') }}</div>
                            <div class="text-xs {{ $over ? 'font-semibold text-(--color-danger)' : 'text-(--color-ink-muted)' }}">
                                {{ $job->stage_since?->diffForHumans(null, true) }}@if ($over) · {{ __('service::field.sla_over') }}@endif
                            </div>
                            @if ($job->hold_reason) <div class="text-xs">⏸ {{ $job->hold_reason }}</div> @endif
                            {{-- ⭐ ফাঁক ১৯৭ — কার্ড থেকেই পরের ধাপ --}}
                            @if (($quick[$job->id] ?? []) !== [] && ! $job->hold_reason)
                                @can('update', $job)
                                    <form method="POST" action="{{ route('service.job.move', ['job' => $job->id]) }}" class="mt-1 flex items-end gap-1" data-quick-move="{{ $job->id }}">
                                        @csrf
                                        <input type="hidden" name="from" value="board">
                                        <x-ui.select name="to" :id="'to-'.$job->id" :label="__('service::field.quick_move')" required
                                            :options="collect($quick[$job->id])->mapWithKeys(fn ($s) => [$s => __('service::field.state_is.'.$s)])->all()" />
                                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.quick_move_go') }}</x-ui.button>
                                    </form>
                                @endcan
                            @endif
                        </li>
                    @empty
                        <li class="px-1 py-2 text-xs text-(--color-ink-muted)">{{ __('service::field.empty_column') }}</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>

    {{-- ⭐ ফাঁক ১৫২ — আজকের লক্ষ্য আর অর্জন, যাঁর পিছিয়ে তিনি আগে --}}
    @if ($targets->isNotEmpty())
        <section data-boxed data-tech-targets class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3">
            <h2 class="mb-2 text-sm font-semibold">{{ __('service::field.tech_targets') }}</h2>
            <ul class="grid gap-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($targets as $t)
                    <li class="flex items-center justify-between gap-2" data-tech-target="{{ $t['done'] }}/{{ $t['target'] }}">
                        <span>{{ $t['technician'] }}</span>
                        <x-ui.badge :tone="$t['done'] >= $t['target'] ? 'success' : ($t['percent'] >= 50 ? 'pending' : 'danger')">{{ $t['done'] }} / {{ $t['target'] }}</x-ui.badge>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
