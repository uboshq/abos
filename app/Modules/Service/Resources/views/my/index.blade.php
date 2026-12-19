{{-- ⭐ টেকনিশিয়ানের হাতের পর্দা — ফোনে এক হাতে, ৩৬০px চওড়ায় এক কলাম, বড় বোতাম ([[MyJobsController]]) --}}
@php
    use App\Modules\Service\Models\JobCard;

    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3';
    $big = 'flex min-h-12 w-full items-center justify-center rounded-(--radius-field) px-3 text-base font-semibold';
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.my_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.my_title')" />

    @if (session('saved'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mb-3 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2.5 text-sm text-(--color-badge-danger-ink)">{{ $errors->first() }}</div>
    @endif

    <div data-my-jobs class="mx-auto grid max-w-xl gap-3">
        @if ($tech === null)
            <p class="{{ $card }} text-sm">{{ __('service::field.my_not_tech') }}</p>
        @elseif ($jobs->isEmpty())
            <p class="{{ $card }} text-sm">{{ __('service::field.my_none') }}</p>
        @endif

        {{-- ⭐ ফাঁক ৭৮ — আজকের বাড়ির ভিজিট: সময় ধরে, ফোন আর ম্যাপ এক ট্যাপে --}}
        @if (($visitsHidden ?? 0) > 0)
            <p data-my-visits-hidden class="{{ $card }} text-sm">{{ __('service::field.my_visits_hidden', ['count' => $visitsHidden]) }}</p>
        @endif
        @if ($visits->isNotEmpty())
            <h2 class="font-semibold">{{ __('service::field.my_visits') }}</h2>
            @foreach ($visits as $visit)
                <article data-my-visit="{{ $visit->id }}" class="{{ $card }}">
                    <p class="flex flex-wrap items-center justify-between gap-2">
                        <a class="text-lg font-semibold text-(--color-link) underline" href="{{ route('service.field.show', ['visit' => $visit->id]) }}">{{ $visit->scheduled_at->format($visit->scheduled_at->isToday() ? 'H:i' : 'd/m H:i') }}</a>
                        <x-ui.badge :tone="$visit->scheduled_at->isPast() && $visit->state === \App\Modules\Service\Models\FieldVisit::PLANNED ? 'danger' : 'info'">{{ __('service::field.field_state_is.'.$visit->state) }}</x-ui.badge>
                    </p>
                    <p class="text-sm">{{ $visit->address }}</p>
                    @if ($visit->job)<p class="text-sm text-(--color-ink-muted)">{{ $visit->job->document_no }} · {{ $visit->job->deviceName() }}</p>@endif
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        @if ($visit->contact_phone)
                            <a class="{{ $big }} border border-(--color-border)" href="tel:{{ preg_replace('/[^0-9+]/', '', $visit->contact_phone) }}">{{ __('service::field.call') }}</a>
                        @endif
                        <a class="{{ $big }} border border-(--color-border)" href="{{ $visit->mapUrl() }}" target="_blank" rel="noopener noreferrer">{{ __('service::field.map') }}</a>
                    </div>
                    @if ($visit->state === \App\Modules\Service\Models\FieldVisit::PLANNED)
                        <form method="POST" action="{{ route('service.field.start', ['visit' => $visit->id]) }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="from" value="my">
                            <button type="submit" class="{{ $big }} bg-(--color-brand-500) text-(--color-brand-ink)">{{ __('service::field.visit_start') }}</button>
                        </form>
                    @else
                        <a class="{{ $big }} mt-2 bg-(--color-brand-500) text-(--color-brand-ink)" href="{{ route('service.field.show', ['visit' => $visit->id]) }}">{{ __('service::field.my_visit_open') }}</a>
                    @endif
                </article>
            @endforeach
        @endif

        @foreach ($jobs as $job)
            @php($due = $job->slaDue())
            <article data-my-job="{{ $job->id }}" class="{{ $card }}">
                <header class="flex flex-wrap items-center justify-between gap-2">
                    <a class="text-lg font-semibold text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $job->id]) }}">{{ $job->document_no }}</a>
                    <span class="flex flex-wrap gap-1">
                        @if ($job->express)<x-ui.badge tone="danger">{{ __('service::field.express') }}</x-ui.badge>@endif
                        <x-ui.badge tone="info">{{ __('service::field.state_is.'.$job->status) }}</x-ui.badge>
                    </span>
                </header>
                <p class="mt-1 text-sm font-semibold">{{ $job->deviceName() }}</p>
                <p class="text-sm">{{ $job->problem }}</p>
                @if ($due)
                    <p class="mt-1 text-xs {{ $due->isPast() ? 'text-(--color-danger)' : 'text-(--color-ink-muted)' }}">{{ __('service::field.due_by', ['at' => $due->format('d/m H:i')]) }}</p>
                @endif

                {{-- ধাপ বদল — এক ট্যাপে --}}
                @if (($next[$job->id] ?? []) !== [])
                    <div class="mt-3 grid gap-2">
                        @foreach ($next[$job->id] as $to)
                            <form method="POST" action="{{ route('service.job.move', ['job' => $job->id]) }}">
                                @csrf
                                <input type="hidden" name="from" value="my">
                                <input type="hidden" name="to" value="{{ $to }}">
                                <button type="submit" class="{{ $big }} {{ $to === JobCard::CANCELLED ? 'border border-(--color-border) text-(--color-danger)' : 'bg-(--color-brand-500) text-(--color-brand-ink)' }}">{{ __('service::field.state_is.'.$to) }}</button>
                            </form>
                        @endforeach
                    </div>
                @endif
                @if (in_array(JobCard::READY, app(\App\Modules\Service\Services\JobWorkflow::class)->nextFor($job), true))
                    <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('service::field.ready_on_full') }}</p>
                @endif

                {{-- ⭐ ফাঁক ৭২ — কাজের ঘড়ি, এখান থেকেই --}}
                @if (in_array($job->status, [JobCard::DIAGNOSING, JobCard::IN_REPAIR], true))
                    {{-- ⭐ ফাঁক ১৯৬ — মানক সময় পেরোলে চোখে পড়ে --}}
                    @if ($std = $job->standardTime())
                        <p class="mt-2"><x-ui.badge :tone="$std['over'] ? 'danger' : 'info'" data-std-time="{{ $std['over'] ? 'over' : 'within' }}">{{ __('service::field.std_time', ['done' => $std['done'], 'std' => $std['std']]) }}</x-ui.badge></p>
                    @endif
                    <form method="POST" action="{{ route('service.job.clock', ['job' => $job->id]) }}" class="mt-3" data-my-clock>
                        @csrf
                        <input type="hidden" name="from" value="my">
                        <input type="hidden" name="run" value="{{ $job->clockRunning() ? 'stop' : 'start' }}">
                        @if ($job->clockRunning())
                            {{-- ⭐ ফাঁক ১৮৮ — কেন থামছে --}}
                            <x-ui.select name="stop_reason" :label="__('service::field.stop_reason')" placeholder="—"
                                :options="collect(\App\Modules\Service\Models\WorkSession::STOP_REASONS)->mapWithKeys(fn ($r) => [$r => __('service::field.stop_reason_is.'.$r)])->all()" />
                        @endif
                        <button type="submit" class="{{ $big }} border border-(--color-border)">
                            {{ $job->clockRunning() ? __('service::field.clock_stop').' · '.__('service::field.clock_since', ['at' => $job->work_started_at->format('H:i')]) : __('service::field.clock_start') }}
                        </button>
                    </form>
                @endif

                {{-- আগে/পরের ছবি — ফোনের ক্যামেরা সরাসরি --}}
                <div class="mt-3 grid grid-cols-2 gap-2">
                    @foreach (\App\Modules\Service\Http\Controllers\MyJobsController::WHEN as $when)
                        <form method="POST" enctype="multipart/form-data" action="{{ route('service.my.photo', ['job' => $job->id]) }}" class="grid gap-1">
                            @csrf
                            <input type="hidden" name="when" value="{{ $when }}">
                            <label class="text-xs font-semibold" for="photo-{{ $job->id }}-{{ $when }}">{{ __('service::field.photo_'.$when) }}</label>
                            <input id="photo-{{ $job->id }}-{{ $when }}" type="file" name="photo" accept="image/*" capture="environment" required class="w-full text-xs">
                            <button type="submit" class="{{ $big }} border border-(--color-border)">{{ __('service::field.take_photo') }}</button>
                        </form>
                    @endforeach
                </div>

                {{-- যন্ত্রাংশ চাওয়া --}}
                <form method="POST" action="{{ route('service.my.part', ['job' => $job->id]) }}" class="mt-3 grid grid-cols-4 gap-2">
                    @csrf
                    <div class="col-span-3"><x-ui.field name="part" :id="'part-'.$job->id" :label="__('service::field.part_name')" required /></div>
                    <div><x-ui.field name="qty" :id="'qty-'.$job->id" type="number" :label="__('service::field.qty')" value="1" required /></div>
                    <div class="col-span-4"><button type="submit" class="{{ $big }} border border-(--color-border)">{{ __('service::field.ask_part') }}</button></div>
                </form>

                {{-- ⭐ ফাঁক ১৯৪ — কাউন্টারকে বলুন গ্রাহককে ফোন করতে --}}
                <form method="POST" action="{{ route('service.my.call', ['job' => $job->id]) }}" class="mt-3 grid gap-2" data-my-call>
                    @csrf
                    <x-ui.field name="reason" :id="'call-'.$job->id" :label="__('service::field.call_reason')" maxlength="200" required />
                    <button type="submit" class="{{ $big }} border border-(--color-border)">{{ __('service::field.ask_call') }}</button>
                </form>
            </article>
        @endforeach

        {{-- ⭐ ফাঁক ৭২ — কারো হাতে নেই এমন কাজ: নিজে নিন --}}
        @if ($free->isNotEmpty())
            <h2 class="mt-2 font-semibold">{{ __('service::field.my_free') }}</h2>
            {{-- ⭐ ফাঁক ১৯২ — এক চাপে পরের কাজ --}}
            <form method="POST" action="{{ route('service.my.next') }}" data-my-next>
                @csrf
                <button type="submit" class="{{ $big }} border border-(--color-border)">{{ __('service::field.my_next') }}</button>
            </form>
            @foreach ($free as $job)
                <article data-my-free="{{ $job->id }}" class="{{ $card }}">
                    <p class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-semibold">{{ $job->document_no }} · {{ $job->deviceName() }}</span>
                        @if ($job->express)<x-ui.badge tone="danger">{{ __('service::field.express') }}</x-ui.badge>@endif
                    </p>
                    <p class="text-sm">{{ $job->problem }}</p>
                    <form method="POST" action="{{ route('service.my.take', ['job' => $job->id]) }}" class="mt-2">
                        @csrf
                        <button type="submit" class="{{ $big }} bg-(--color-brand-500) text-(--color-brand-ink)">{{ __('service::field.my_take') }}</button>
                    </form>
                </article>
            @endforeach
        @endif
    </div>
</x-layouts.app>
