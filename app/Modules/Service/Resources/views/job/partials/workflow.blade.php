{{--
    ⭐ কাজের ধাপ — S3: টেকনিশিয়ান, পরের ধাপ, আটকে থাকার কারণ, কাজের ঘড়ি, প্রস্তাব, সম্মতি, ধাপের ইতিহাস।
    ⓘ প্রতিটা ফর্ম আলাদা POST; নিয়ম সার্ভারে ([[JobWorkflow]]) — বোতাম কেবল যেখানে যাওয়া যায় সেগুলোই।
--}}
@php
    use App\Modules\Service\Models\JobCard;
    use App\Modules\Service\Models\QuoteLine;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $input = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1.5 text-sm';
    $lines = $job->lines->map(fn ($l) => ['kind' => $l->customer_supplied ? QuoteLine::OWN_PART : $l->kind, 'product_code' => $l->product?->code, 'description' => $l->description,
        'qty' => rtrim(rtrim((string) $l->qty, '0'), '.'), 'unit_price' => (string) $l->unit_price, 'price_item_id' => $l->price_item_id, 'option_no' => $l->option_no])->all();
    $quoteOptions = \App\Modules\Service\Services\JobWorkflow::options($job); // ⭐ ফাঁক ৬২
    $lines = array_pad(old('lines', $lines), max(count($lines) + 3, 5), ['kind' => 'part', 'product_code' => '', 'description' => '', 'qty' => '1', 'unit_price' => '']);
    // ⭐ ফাঁক ১৪১ — এই যন্ত্রে লাগা যন্ত্রাংশ কোডের ঘরে আগে আসে
    $fits = \App\Modules\Service\Models\PartFit::forDevice($job->brand, $job->model);
    $due = $job->slaDue();
@endphp

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    {{-- ক · ধাপ, টেকনিশিয়ান, SLA --}}
    <section data-boxed class="{{ $box }}">
        <h2 class="mb-2 font-semibold">{{ __('service::field.workflow') }}</h2>
        <p class="text-sm">
            {{ __('service::field.status') }}: <b>{{ __('service::field.state_is.'.$job->status) }}</b>
            @if ($job->outcome) · {{ __('service::field.outcome_is.'.$job->outcome) }} @endif
            @if ($job->stage_since) · {{ __('service::field.in_stage') }}: {{ $job->stage_since->diffForHumans(null, true) }} @endif
        </p>
        @if ($due)
            <p class="text-sm @if ($job->slaBreached()) font-semibold text-(--color-danger) @endif">
                {{ $job->slaBreached() ? __('service::field.sla_over') : __('service::field.sla_due') }}: {{ $due->format('d/m H:i') }}
                @if ((int) $job->sla_alert > 0) · <span data-sla-alert>{{ __('service::field.sla_alert_is.'.(int) $job->sla_alert) }}</span> @endif
            </p>
        @endif

        {{-- ⭐ ফাঁক ৭৪ — আমাদের মেরামতের পরে ফেরত: কারণ (না দিলে "প্রস্তুত" নয়) --}}
        @if ($job->rework_of_id !== null)
            <div class="mt-2 text-sm" data-comeback-reason>
                {{ __('service::field.comeback_reason') }}:
                <b>{{ $job->comeback_reason ? __('service::field.comeback_reason_is.'.$job->comeback_reason) : '—' }}</b>
                @can('update', $job)
                    @if ($job->isOpen())
                        <form method="POST" action="{{ route('service.job.comeback_reason', ['job' => $job->id]) }}" class="mt-1 flex flex-wrap items-end gap-2">
                            @csrf
                            <div class="min-w-48 flex-1">
                                <x-ui.select name="comeback_reason" :label="__('service::field.comeback_reason')" :selected="$job->comeback_reason" placeholder="—" required
                                             :options="collect(JobCard::COMEBACK_REASONS)->mapWithKeys(fn ($r) => [$r => __('service::field.comeback_reason_is.'.$r)])->all()" />
                            </div>
                            <x-ui.button type="submit" tone="secondary">{{ __('service::field.save_reason') }}</x-ui.button>
                        </form>
                    @endif
                @endcan
            </div>
        @endif

        {{-- ⭐ ফাঁক ১০২ — যন্ত্র কোন তাকে/বিনে --}}
        {{-- ⭐ ফাঁক ১১৮ — বেঞ্চের অগ্রগতি: টীকা আর ছবি, চাইলে গ্রাহকের ট্র্যাক পাতায় --}}
        @if ($job->isOpen() && auth()->user()?->can('update', $job))
            <details class="mt-2 text-sm" data-progress-form>
                <summary class="cursor-pointer">{{ __('service::field.progress_add') }}</summary>
                <form method="POST" action="{{ route('service.job.progress', ['job' => $job->id]) }}" enctype="multipart/form-data" class="mt-1 grid gap-2">
                    @csrf
                    <x-ui.field name="progress_note" :label="__('service::field.progress_note')" required maxlength="500" list="svc-canned-note" />
                    <input type="file" name="progress_photos[]" accept="image/jpeg,image/png,image/webp" capture="environment" multiple class="text-sm">
                    @error('progress_photos')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                    @error('progress_photos.*')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                    <label class="flex items-center gap-2"><input type="checkbox" name="for_customer" value="1" class="size-4"> {{ __('service::field.note_for_customer') }}</label>
                    <div><x-ui.button type="submit" tone="secondary">{{ __('service::field.progress_save') }}</x-ui.button></div>
                </form>
            </details>
        @endif
        @if ($job->updates->isNotEmpty())
            <ul class="mt-2 space-y-1 text-sm" data-progress-list>
                @foreach ($job->updates as $u)
                    <li>{{ $u->created_at?->format('d/m H:i') }} · {{ $u->author?->name ?? '—' }} — {{ $u->note }}
                        @if ($u->for_customer)<x-ui.badge tone="info">{{ __('service::field.shown_to_customer') }}</x-ui.badge>@endif
                        @if (! empty($u->photo_ids))
                            <span class="mt-1 flex flex-wrap gap-2">
                                @foreach (\App\Models\Attachment::query()->whereKey($u->photo_ids)->get() as $photo)
                                    <a href="{{ route('attachment.download', $photo) }}" target="_blank" rel="noopener"><img src="{{ route('attachment.download', $photo) }}" alt="{{ __('service::field.track_progress') }}" loading="lazy" class="h-16 w-16 rounded-(--radius-field) border border-(--color-border) object-cover"></a>
                                @endforeach
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        {{-- ⭐ ফাঁক ১৩৮ — ব্যাটারি: জমায় আর দেওয়ার আগে --}}
        @if ($job->battery_in !== null || $job->battery_out !== null)
            <p class="mt-2 text-sm" data-battery>{{ __('service::field.battery') }}:
                {{ __('service::field.before') }} {{ $job->battery_in !== null ? $job->battery_in.'%' : '—' }}@if ($job->cycles_in !== null) ({{ $job->cycles_in }}) @endif
                → {{ __('service::field.after') }} {{ $job->battery_out !== null ? $job->battery_out.'%' : '—' }}@if ($job->cycles_out !== null) ({{ $job->cycles_out }}) @endif
            </p>
        @endif
        @if (in_array($job->status, [\App\Modules\Service\Models\JobCard::IN_REPAIR, \App\Modules\Service\Models\JobCard::QC, \App\Modules\Service\Models\JobCard::READY], true))
            @can('update', $job)
                <form method="POST" action="{{ route('service.job.battery', ['job' => $job->id]) }}" class="mt-2 flex flex-wrap items-end gap-2" data-battery-form>
                    @csrf
                    <x-ui.field type="number" name="battery_out" :label="__('service::field.battery_out')" :value="$job->battery_out" min="0" max="100" required />
                    <x-ui.field type="number" name="cycles_out" :label="__('service::field.cycles_out')" :value="$job->cycles_out" min="0" max="9999" />
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.battery_save') }}</x-ui.button>
                </form>
            @endcan
        @endif

        {{-- ⭐ ফাঁক ১৩৬ — ওয়ারেন্টির সিল --}}
        @if ($job->seal_broken)
            <p class="mt-2 text-sm" data-seal-broken><x-ui.badge tone="danger">{{ __('service::field.seal_was_broken') }}</x-ui.badge></p>
        @endif
        @if ($job->seal_no)
            <p class="mt-2 text-sm" data-seal-no>{{ __('service::field.seal_no') }}: <b class="font-mono">{{ $job->seal_no }}</b></p>
        @elseif (in_array($job->status, [\App\Modules\Service\Models\JobCard::IN_REPAIR, \App\Modules\Service\Models\JobCard::QC, \App\Modules\Service\Models\JobCard::READY], true))
            @can('update', $job)
                <form method="POST" action="{{ route('service.job.seal', ['job' => $job->id]) }}" class="mt-2 flex flex-wrap items-end gap-2" data-seal-form>
                    @csrf
                    <x-ui.field name="seal_no" :label="__('service::field.seal_no')" required />
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.seal_put') }}</x-ui.button>
                </form>
            @endcan
        @endif

        {{-- ⭐ ফাঁক ১৩৪ — বাড়তি টিকিট আসলটায় মেলানো --}}
        @if ($job->merged_into_id)
            <p class="mt-2 text-sm" data-merged-into><x-ui.badge tone="draft">{{ __('service::field.merged_into') }}</x-ui.badge>
                <a class="text-(--color-link) hover:underline" href="{{ route('service.job.show', ['job' => $job->merged_into_id]) }}">{{ \App\Modules\Service\Models\JobCard::query()->whereKey($job->merged_into_id)->value('document_no') }}</a></p>
        @elseif (in_array($job->status, \App\Modules\Service\Services\JobMerge::FROM_STATES, true))
            @can('assign', $job)
                <details class="mt-2 text-sm" data-job-merge>
                    <summary class="cursor-pointer">{{ __('service::field.merge_title') }}</summary>
                    <form method="POST" action="{{ route('service.job.merge', ['job' => $job->id]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <x-ui.field name="into" :label="__('service::field.merge_into_no')" required />
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.merge_go') }}</x-ui.button>
                    </form>
                    <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.merge_hint') }}</p>
                </details>
            @endcan
        @endif

        {{-- ⭐ ফাঁক ১১৬ — ডেটা মোছা আর তার সনদ --}}
        <div class="mt-2 text-sm" data-job-wipe>
            @if ($job->wipe_at !== null)
                <x-ui.badge tone="success">{{ __('service::field.wipe_done', ['method' => __('service::field.wipe_method_is.'.$job->wipe_method), 'at' => $job->wipe_at->format('d/m/Y')]) }}</x-ui.badge>
                <a class="text-(--color-link) hover:underline" href="{{ route('service.job.wipe.print', ['job' => $job->id]) }}" target="_blank" rel="noopener" data-wipe-print>{{ __('service::field.wipe_certificate') }}</a>
            @elseif ($job->status !== \App\Modules\Service\Models\JobCard::DELIVERED && auth()->user()?->can('update', $job))
                <details>
                    <summary class="cursor-pointer">{{ __('service::field.wipe_record') }}</summary>
                    <form method="POST" action="{{ route('service.job.wipe', ['job' => $job->id]) }}" class="mt-1 grid gap-2 sm:grid-cols-3">
                        @csrf
                        <x-ui.select name="wipe_method" id="wipe_method" :label="__('service::field.wipe_method')" required placeholder="—"
                            :options="collect(\App\Modules\Service\Models\JobCard::WIPE_METHODS)->mapWithKeys(fn ($m) => [$m => __('service::field.wipe_method_is.'.$m)])->all()" />
                        <x-ui.field name="wipe_note" :label="__('service::field.wipe_note')" :hint="__('service::field.wipe_note_hint')" required />
                        <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.wipe_save') }}</x-ui.button></div>
                    </form>
                </details>
            @endif
        </div>

        <div class="mt-2 text-sm" data-job-bin>
            {{ __('service::field.bin') }}: <b>{{ $job->bin ?? '—' }}</b>
            @can('update', $job)
                @if ($job->isOpen())
                    <form method="POST" action="{{ route('service.job.bin', ['job' => $job->id]) }}" class="mt-1 flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="w-40"><x-ui.field name="bin" :label="__('service::field.bin')" :value="$job->bin" /></div>
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.save_bin') }}</x-ui.button>
                    </form>
                @endif
            @endcan
        </div>

        {{-- ⭐ ফাঁক ২৩৩ — গ্রাহকের PO নম্বর --}}
        <div class="mt-2 text-sm" data-job-po>
            {{ __('service::field.customer_po') }}: <b>{{ $job->customer_po ?? '—' }}</b>
            @can('update', $job)
                @if ($job->isOpen())
                    <form method="POST" action="{{ route('service.job.customer_po', ['job' => $job->id]) }}" class="mt-1 flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="w-48"><x-ui.field name="customer_po" :label="__('service::field.customer_po')" :value="$job->customer_po" /></div>
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.customer_po_save') }}</x-ui.button>
                    </form>
                @endif
            @endcan
        </div>

        <p class="mt-2 text-sm">{{ __('service::field.technician') }}: <b>{{ $job->technician?->name() ?? __('service::field.no_technician') }}</b></p>
        @can('assign', $job)
            @if ($technicians !== [])
                <form method="POST" action="{{ route('service.job.assign', ['job' => $job->id]) }}" class="mt-1 flex flex-wrap items-end gap-2">
                    @csrf
                    <div class="min-w-48 flex-1">
                        <x-ui.select name="technician_id" :label="__('service::field.technician')" :options="$technicians" :selected="$job->technician_id" placeholder="—" required />
                    </div>
                    @if ($job->technician_id !== null)
                        {{-- ⭐ ফাঁক ১৮৭ — হাতবদলের টীকা --}}
                        <div class="min-w-64 flex-1"><x-ui.field name="handoff_note" :label="__('service::field.handoff_note')" maxlength="250" data-handoff-note /></div>
                    @endif
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.assign') }}</x-ui.button>
                </form>
            @endif
            {{-- ⭐ ফাঁক ৫৪ (abos-64) — গ্রাহকের SMS-এর ভাষা পরে বদলানো --}}
            @if ($job->isOpen())
                <form method="POST" action="{{ route('service.job.sms_locale', ['job' => $job->id]) }}" class="mt-2 flex flex-wrap items-end gap-2" data-job-sms-locale>
                    @csrf
                    <div class="min-w-40"><x-ui.select name="sms_locale" :label="__('service::field.sms_locale')" placeholder="{{ __('service::field.sms_locale_default') }}"
                        :options="['bn' => 'বাংলা', 'en' => 'English']" :selected="$job->sms_locale" /></div>
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.save_sms_locale') }}</x-ui.button>
                </form>
            @endif
            {{-- ⭐ ফাঁক ৪৮ — জরুরি করা / সাধারণে ফেরানো --}}
            @if ($job->isOpen())
                <form method="POST" action="{{ route('service.job.express', ['job' => $job->id]) }}" class="mt-2 flex flex-wrap items-end gap-2" data-job-express>
                    @csrf
                    <input type="hidden" name="express" value="{{ $job->express ? '0' : '1' }}">
                    <div class="min-w-48 flex-1"><x-ui.field name="express_reason" :label="__('service::field.express_reason')" required /></div>
                    <x-ui.button type="submit" tone="secondary">{{ $job->express ? __('service::field.make_normal') : __('service::field.make_express') }}</x-ui.button>
                </form>
            @endif
            {{-- ⭐ ফাঁক ৩৮ — অন্য শাখার ওয়ার্কশপে পাঠানো (দাম বলার আগে) --}}
            @if (in_array($job->status, \App\Modules\Service\Services\JobWorkflow::TRANSFER_STATES, true))
                @php($targets = app(\App\Modules\Service\Services\JobWorkflow::class)->transferTargets($job))
                @if ($targets !== [])
                    <form method="POST" action="{{ route('service.job.transfer', ['job' => $job->id]) }}" class="mt-2 flex flex-wrap items-end gap-2" data-job-transfer>
                        @csrf
                        <div class="min-w-40"><x-ui.select name="branch_id" :label="__('service::field.transfer_to')" :options="$targets" placeholder="—" required /></div>
                        <div class="min-w-48 flex-1"><x-ui.field name="transfer_reason" :label="__('service::field.transfer_reason')" required /></div>
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.transfer') }}</x-ui.button>
                    </form>
                @endif
            @endif
        @endcan

        @can('update', $job)
            @if ($next !== [])
                <form method="POST" action="{{ route('service.job.move', ['job' => $job->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-2">
                    @csrf
                    <x-ui.select name="to" :label="__('service::field.move_to')"
                                 :options="collect($next)->mapWithKeys(fn ($s) => [$s => __('service::field.state_is.'.$s)])->all()" required />
                    <x-ui.select name="outcome" :label="__('service::field.outcome')"
                                 :options="collect([JobCard::REPAIRED, JobCard::UNREPAIRABLE])->mapWithKeys(fn ($o) => [$o => __('service::field.outcome_is.'.$o)])->all()" />
                    @if (in_array(JobCard::READY, $next, true))
                        {{-- ⭐ মেরামতের পরের পরীক্ষা — "প্রস্তুত (মেরামত হয়েছে)"-তে লাগে (ফাঁক ৪) --}}
                        <fieldset class="sm:col-span-2 grid gap-2 sm:grid-cols-3" data-qc-checks>
                            <legend class="text-sm font-medium">{{ __('service::field.qc_checks') }}</legend>
                            @foreach ($job->checksFor() as $check)
                                <x-ui.select name="qc_checks[{{ $check }}]" :id="'qc_check_'.$check" :label="__('service::field.check_is.'.$check)"
                                             :options="collect(JobCard::CHECK_RESULTS)->mapWithKeys(fn ($r) => [$r => __('service::field.result_is.'.$r)])->all()"
                                             :selected="old('qc_checks.'.$check, ($job->pre_checks ?? [])[$check] ?? 'untested')" />
                            @endforeach
                        </fieldset>
                    @endif
                    <div class="sm:col-span-2"><x-ui.field name="note" :label="__('service::field.note')" /></div>
                    {{-- ⭐ ফাঁক ১২ — টীকা গ্রাহকের অবস্থা-পাতায় (ডিফল্ট না) --}}
                    <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="for_customer" value="1" class="size-4" data-note-for-customer> {{ __('service::field.note_for_customer') }}</label>
                    <div><x-ui.button type="submit" tone="primary">{{ __('service::field.move_to') }}</x-ui.button></div>
                </form>
            @elseif ($job->status === JobCard::READY)
                <p class="mt-3 text-sm text-(--color-ink-muted)">{{ __('service::message.handover_s4') }}</p>
            @endif

            <form method="POST" action="{{ route('service.job.hold', ['job' => $job->id]) }}" class="mt-3 flex flex-wrap items-end gap-2">
                @csrf
                <div class="min-w-48 flex-1"><x-ui.field name="hold_reason" :label="__('service::field.hold_reason')" :value="$job->hold_reason" /></div>
                {{-- ⭐ ফাঁক ১৯৫ — আটকের শেষ দিন: সেদিন নিজে ছাড়া পায় --}}
                <div class="w-44"><x-ui.field type="date" name="hold_until" :label="__('service::field.hold_until')" :value="$job->hold_until?->format('Y-m-d')" data-hold-until /></div>
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.save_hold') }}</x-ui.button>
            </form>

            {{-- ⭐ ফাঁক ২৬ — দেওয়ার তারিখ বদল, কারণসহ; গ্রাহক SMS পান --}}
            @if ($job->isOpen() && $job->status !== JobCard::READY)
                <form method="POST" action="{{ route('service.job.promise', ['job' => $job->id]) }}" class="mt-3 flex flex-wrap items-end gap-2" data-promise-move>
                    @csrf
                    <div class="w-44"><x-ui.field type="date" name="promised_on" :label="__('service::field.promised_on')" :value="$job->promised_on?->format('Y-m-d')" required /></div>
                    <div class="min-w-48 flex-1"><x-ui.field name="promise_reason" :label="__('service::field.promise_reason')" required /></div>
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.promise_save') }}</x-ui.button>
                </form>
            @endif

            <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                <span>{{ __('service::field.clock') }}: {{ __('service::field.worked') }} {{ __('service::field.minutes', ['m' => $job->work_minutes]) }}
                    @if ($job->clockRunning()) · {{ __('service::field.clock_running', ['time' => $job->work_started_at->format('H:i')]) }} @endif</span>
                    {{-- ⭐ ফাঁক ১৯৬ — মানক সময়ের তুলনা --}}
                    @if ($std = $job->standardTime())
                        <x-ui.badge :tone="$std['over'] ? 'danger' : 'info'" data-std-time="{{ $std['over'] ? 'over' : 'within' }}">{{ __('service::field.std_time', ['done' => $std['done'], 'std' => $std['std']]) }}</x-ui.badge>
                    @endif
                @if (in_array($job->status, [JobCard::DIAGNOSING, JobCard::IN_REPAIR], true) || $job->clockRunning())
                    <form method="POST" action="{{ route('service.job.clock', ['job' => $job->id]) }}">
                        @csrf
                        <input type="hidden" name="run" value="{{ $job->clockRunning() ? 'stop' : 'start' }}">
                        @if ($job->clockRunning())
                            {{-- ⭐ ফাঁক ১৮৮ — কেন থামছে --}}
                            <x-ui.select name="stop_reason" :label="__('service::field.stop_reason')" placeholder="—"
                                :options="collect(\App\Modules\Service\Models\WorkSession::STOP_REASONS)->mapWithKeys(fn ($r) => [$r => __('service::field.stop_reason_is.'.$r)])->all()" />
                        @endif
                        <x-ui.button type="submit" tone="secondary">{{ $job->clockRunning() ? __('service::field.clock_stop') : __('service::field.clock_start') }}</x-ui.button>
                    </form>
                @endif
            </div>

            {{-- ⭐ ফাঁক ১০৭ — সহকারী টেকনিশিয়ান, প্রত্যেকের নিজের ঘড়ি --}}
            <div class="mt-3 text-sm" data-job-helpers>
                <p class="font-medium">{{ __('service::field.helpers') }}</p>
                @foreach ($job->helpers()->with('technician.user')->get() as $h)
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <span>{{ $h->technician?->name() }}@if ($h->work_started_at) · {{ __('service::field.clock_running', ['time' => $h->work_started_at->format('H:i')]) }}@endif</span>
                        @if (in_array($job->status, [JobCard::DIAGNOSING, JobCard::IN_REPAIR], true) || $h->work_started_at)
                            <form method="POST" action="{{ route('service.job.helper.clock', ['job' => $job->id, 'helper' => $h->id]) }}">
                                @csrf
                                <input type="hidden" name="run" value="{{ $h->work_started_at ? 'stop' : 'start' }}">
                                <x-ui.button type="submit" tone="secondary">{{ $h->work_started_at ? __('service::field.clock_stop') : __('service::field.clock_start') }}</x-ui.button>
                            </form>
                        @endif
                        @can('assign', $job)
                            <form method="POST" action="{{ route('service.job.helper', ['job' => $job->id]) }}">
                                @csrf
                                <input type="hidden" name="technician_id" value="{{ $h->technician_id }}">
                                <input type="hidden" name="run" value="remove">
                                <button type="submit" class="text-xs font-medium text-(--color-link) hover:underline">{{ __('service::field.helper_remove') }}</button>
                            </form>
                        @endcan
                    </div>
                @endforeach
                @can('assign', $job)
                    <form method="POST" action="{{ route('service.job.helper', ['job' => $job->id]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <input type="hidden" name="run" value="add">
                        <div class="w-56"><x-ui.select name="technician_id" :label="__('service::field.helper_add')" placeholder="—" required
                            :options="\App\Modules\Service\Models\Technician::query()->with('user')->where('is_active', true)->whereKeyNot((int) $job->technician_id)->get()->mapWithKeys(fn ($t) => [$t->id => $t->name()])->all()" /></div>
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.helper_add') }}</x-ui.button>
                    </form>
                @endcan
            </div>
        @endcan
    </section>

    {{-- ⭐ ফাঁক ১১১ — বাইরের মেরামতকারীর কাছে পাঠানো; খরচ কাজের লাভে --}}
    {{-- ⭐ ফাঁক ১৫১ — মেরামত হয় না এমন যন্ত্র: কারণ আর আনুমানিক দাম, চিঠির জন্য --}}
    @if ($job->outcome === \App\Modules\Service\Models\JobCard::UNREPAIRABLE && auth()->user()?->can('update', $job))
        <section data-boxed data-ber class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.ber_letter') }}</h2>
            <form method="POST" action="{{ route('service.job.ber', ['job' => $job->id]) }}" class="grid gap-3 sm:grid-cols-4">
                @csrf
                <x-ui.select name="ber_reason" :label="__('service::field.ber_reason')" required placeholder="—" :selected="old('ber_reason', $job->ber_reason)"
                             :options="collect(\App\Modules\Service\Models\JobCard::BER_REASONS)->mapWithKeys(fn ($r) => [$r => __('service::field.ber_reason_is.'.$r)])->all()" />
                <x-ui.field name="ber_value" type="number" numeric :label="__('service::field.ber_value')" :value="old('ber_value', $job->ber_value)" />
                <x-ui.field name="ber_note" :label="__('service::field.note')" :value="old('ber_note', $job->ber_note)" maxlength="255" />
                <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.ber_save') }}</x-ui.button></div>
            </form>
        </section>
    @endif

    {{-- ⭐ ফাঁক ১৫৩ — কাজের লেবেল (দোকানের তালিকা থেকে) --}}
    @if (auth()->user()?->can('update', $job) && \App\Modules\Service\Models\JobCard::labelChoices() !== [])
        <section data-boxed data-job-labels class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.job_labels') }}</h2>
            <form method="POST" action="{{ route('service.job.labels', ['job' => $job->id]) }}" class="flex flex-wrap items-center gap-3">
                @csrf
                @foreach (\App\Modules\Service\Models\JobCard::labelChoices() as $label)
                    <label class="inline-flex items-center gap-1 text-sm"><input type="checkbox" name="labels[]" value="{{ $label }}" @checked(in_array($label, $job->labels ?? [], true))> {{ $label }}</label>
                @endforeach
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.ber_save') }}</x-ui.button>
            </form>
        </section>
    @endif

    {{-- ⭐ ফাঁক ১৪৩ — বিনা টাকার গুডউইল মেরামত: কারণ লিখে চাওয়া → সই → কাজ বিনা টাকার --}}
    @php($goodwill = \App\Modules\Service\Models\GoodwillRequest::query()->where('job_card_id', $job->id)->latest('id')->first())
    @if ($goodwill !== null || ($job->isChargeable() && $job->sales_invoice_id === null && $job->isOpen() && auth()->user()?->can('service.job.bill')))
        <section data-boxed data-goodwill class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.goodwill') }}</h2>
            @if ($goodwill !== null)
                <p class="text-sm" data-goodwill-state="{{ $goodwill->status }}">
                    <x-ui.badge :tone="$goodwill->status === 'approved' ? 'success' : ($goodwill->status === 'rejected' ? 'danger' : 'pending')">{{ __('service::field.goodwill_is.'.$goodwill->status) }}</x-ui.badge>
                    {{ \App\Core\Support\Money::format((string) $goodwill->amount) }} · {{ $goodwill->reason }}
                </p>
            @endif
            @if (($goodwill === null || $goodwill->status === 'rejected') && $job->isChargeable() && $job->sales_invoice_id === null && $job->isOpen() && auth()->user()?->can('service.job.bill'))
                <form method="POST" action="{{ route('service.job.goodwill', ['job' => $job->id]) }}" class="mt-2 flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="w-96"><x-ui.field name="goodwill_reason" :label="__('service::field.goodwill_reason')" required maxlength="255" /></div>
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.goodwill_ask') }}</x-ui.button>
                </form>
            @endif
        </section>
    @endif

    @php($sublets = $job->sublets()->latest('sent_at')->get())
    @php($subletOut = $sublets->first(fn ($s) => ! $s->isBack()))
    @if ($sublets->isNotEmpty() || ($job->isOpen() && auth()->user()?->can('assign', $job)))
        <section data-boxed data-job-sublets class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.sublets') }}</h2>
            @foreach ($sublets as $s)
                <div class="mt-1 flex flex-wrap items-center gap-2 text-sm" data-sublet="{{ $s->isBack() ? 'back' : 'out' }}">
                    <span class="font-medium">{{ $s->vendor_name }}</span>
                    @if ($s->vendor_phone) <span>· {{ $s->vendor_phone }}</span> @endif
                    <span>· {{ $s->work }}</span>
                    <span class="tabular-nums">· ৳{{ \App\Core\Support\Money::format((string) $s->cost) }}</span>
                    @if ($s->isBack())
                        <x-ui.badge tone="success">{{ __('service::field.sublet_returned', ['date' => $s->returned_at->format('d/m/Y')]) }}</x-ui.badge>
                    @else
                        <x-ui.badge :tone="$s->isLate() ? 'danger' : 'pending'">{{ __('service::field.sublet_out', ['date' => $s->sent_at->format('d/m/Y')]) }}@if ($s->isLate()) · {{ __('service::field.sublet_late') }}@endif</x-ui.badge>
                        @can('assign', $job)
                            <form method="POST" action="{{ route('service.job.sublet.back', ['job' => $job->id, 'sublet' => $s->id]) }}" class="flex items-end gap-2">
                                @csrf
                                <div class="w-32"><x-ui.field name="cost" type="number" step="0.01" min="0" :label="__('service::field.sublet_cost')" :value="(string) $s->cost" required /></div>
                                <x-ui.button type="submit" tone="secondary">{{ __('service::field.sublet_back') }}</x-ui.button>
                            </form>
                        @endcan
                    @endif
                </div>
            @endforeach
            @if ($subletOut === null && $job->isOpen())
                @can('assign', $job)
                    <form method="POST" action="{{ route('service.job.sublet', ['job' => $job->id]) }}" class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                        @csrf
                        <x-ui.field name="vendor_name" :label="__('service::field.sublet_vendor')" :value="old('vendor_name')" required />
                        <x-ui.field name="vendor_phone" type="tel" :label="__('service::field.sublet_phone')" :value="old('vendor_phone')" />
                        <x-ui.field name="work" :label="__('service::field.sublet_work')" :value="old('work')" required />
                        <x-ui.field name="cost" type="number" step="0.01" min="0" :label="__('service::field.sublet_cost_est')" :value="old('cost')" />
                        <x-ui.field name="expected_on" type="date" :label="__('service::field.sublet_expected')" :value="old('expected_on')" />
                        <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.sublet_send') }}</x-ui.button></div>
                    </form>
                @endcan
            @endif
        </section>
    @endif

    {{-- খ · সম্মতি আর ইতিহাস --}}
    <section data-boxed class="{{ $box }}">
        <h2 class="mb-2 font-semibold">{{ __('service::field.consent') }}</h2>
        @if (! empty($job->risk_kinds))
            <div data-risk-waiver class="mb-2 rounded-(--radius-field) border border-(--color-border) p-2 text-sm">
                <p class="font-medium">{{ __('service::field.risk_waiver') }}</p>
                <ul class="mt-1 list-disc ps-5">
                    @foreach ($job->risk_kinds as $r)<li>{{ __('service::field.risk_text.'.$r) }}</li>@endforeach
                </ul>
            </div>
        @endif
        @if ($job->consent_state)
            <p class="text-sm">{{ __('service::field.consent_state_is.'.$job->consent_state) }}
                @if ($job->consent_via) · {{ __('service::field.via_is.'.$job->consent_via) }} @endif
                @if ($job->consent_at) · {{ $job->consent_at->format('d/m/Y H:i') }} @endif
                · {{ __('service::field.quote_version') }} {{ $job->quote_version }}
                @if ($job->consent_note) — {{ $job->consent_note }} @endif</p>
            @if ($job->consent_signer || $job->consent_hash)
                @php($signed = \App\Modules\Service\Services\JobWorkflow::quoteMatches($job))
                <p class="mt-1 text-sm">{{ __('service::field.signed_by') }}: <b>{{ $job->consent_signer ?? '—' }}</b>
                    @if ($job->consent_ip) · {{ $job->consent_ip }} @endif
                    · <x-ui.badge :tone="$signed ? 'success' : 'pending'">{{ __($signed ? 'service::field.quote_unchanged' : 'service::field.quote_changed_since') }}</x-ui.badge></p>
                @if ($job->getRawOriginal('consent_signature'))
                    <img src="{{ $job->getRawOriginal('consent_signature') }}" alt="{{ __('service::field.signature') }}" class="mt-2 h-(--spacing-thumb) rounded-(--radius-field) border border-(--color-border) bg-white">
                @endif
            @endif
        @else
            <p class="text-sm text-(--color-ink-muted)">—</p>
        @endif

        @can('consent', $job)
            <form method="POST" action="{{ route('service.job.consent', ['job' => $job->id]) }}" x-data="signaturePad" class="mt-2 grid gap-2 sm:grid-cols-2">
                @csrf
                <x-ui.select name="answer" :label="__('service::field.consent')"
                             :options="['yes' => __('service::field.answer_yes'), 'no' => __('service::field.answer_no')]" required />
                <x-ui.select name="via" :label="__('service::field.via')"
                             :options="['phone' => __('service::field.via_is.phone'), 'in_store' => __('service::field.via_is.in_store')]" required />
                @if ($quoteOptions !== [])
                    {{-- ⭐ ফাঁক ৬২ — "হ্যাঁ" হলে কোন বিকল্প --}}
                    <div class="sm:col-span-2" data-consent-option>
                        <x-ui.select name="option" :label="__('service::field.option_pick')" placeholder="—"
                                     :options="collect($quoteOptions)->mapWithKeys(fn ($t, $n) => [$n => __('service::field.option_n', ['n' => $n]).' — ৳'.\App\Core\Support\Money::format((string) $t)])->all()" />
                    </div>
                @endif
                <x-ui.select name="decline_code" :label="__('service::field.decline_code')" placeholder="—"
                             :options="collect(\App\Modules\Service\Models\JobCard::DECLINE_CODES)->mapWithKeys(fn ($c) => [$c => __('service::field.decline_is.'.$c)])->all()" />
                <div class="sm:col-span-2"><x-ui.field name="note" id="consent_note" :label="__('service::field.note')" /></div>
                <div class="sm:col-span-2">
                    <x-ui.field name="signer_name" id="consent_signer" :label="__('service::field.signer_name')" :value="old('signer_name', $job->customer_name)" />
                    <p class="mt-2 text-sm font-medium">{{ __('service::field.signature') }}</p>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('service::field.quote_sign_hint') }}</p>
                    <canvas x-ref="pad" class="mt-1 h-(--spacing-sign-pad) w-full touch-none rounded-(--radius-field) border border-(--color-border) bg-white"
                        aria-label="{{ __('service::field.signature') }}"
                        x-on:pointerdown="down" x-on:pointermove="move" x-on:pointerup="up" x-on:pointerleave="up"></canvas>
                    <input type="hidden" name="signature" x-ref="out">
                    <button type="button" class="mt-1 text-xs font-medium text-(--color-link) hover:underline" x-on:click="clear()">{{ __('service::field.signature_clear') }}</button>
                    @error('signature')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                    @error('signer_name')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                </div>
                <div><x-ui.button type="submit" tone="primary">{{ __('service::field.save_consent') }}</x-ui.button></div>
            </form>
        @endcan

        {{-- ⭐ ফাঁক ৮৭ — ভেতরের নোট আর @উল্লেখ (গ্রাহক দেখেন না) --}}
        @can('view', $job)
            <form method="POST" action="{{ route('service.job.note', ['job' => $job->id]) }}" class="mt-4 grid gap-2 sm:grid-cols-2" data-job-note>
                @csrf
                <x-ui.field name="note" id="job_note" :label="__('service::field.job_note')" required list="svc-canned-note" />
                <div>
                    <label for="job_mentions" class="text-sm">{{ __('service::field.job_mentions') }}</label>
                    <select name="mentions[]" id="job_mentions" multiple size="3" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) text-sm">
                        @foreach (\App\Modules\Service\Services\JobWorkflow::mentionable($job) as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div><x-ui.button type="submit" tone="secondary">{{ __('service::field.job_note_save') }}</x-ui.button></div>
            </form>
        @endcan

        {{-- ⭐ ফাঁক ১১৩ — প্রস্তাবের সংস্করণ: কোনোটা মোছে না; গ্রাহক কোনটায় কী বলেছিলেন --}}
        @php($versions = $job->quoteVersions()->with('maker')->orderByDesc('id')->get())
        @if ($versions->count() > 1)
            <h3 class="mb-1 mt-4 font-semibold">{{ __('service::field.quote_versions') }}</h3>
            <ol class="space-y-1 text-sm" data-quote-versions>
                @foreach ($versions as $v)
                    <li>
                        <details>
                            <summary class="cursor-pointer">
                                {{ __('service::field.quote_version_n', ['n' => $v->version]) }} · {{ $v->created_at->format('d/m H:i') }} · ৳{{ \App\Core\Support\Money::format((string) $v->total) }} · {{ $v->maker?->name ?? '—' }}
                                @if ($v->consent_state)
                                    <x-ui.badge :tone="$v->consent_state === 'approved' ? 'success' : 'danger'">{{ __('service::field.consent_state_is.'.$v->consent_state) }}</x-ui.badge>
                                @endif
                            </summary>
                            <ul class="ms-4 mt-1 text-(--color-ink-muted)">
                                @foreach ($v->lines as $l)
                                    <li>@if ($l['option_no']){{ __('service::field.option_n', ['n' => $l['option_no']]) }} · @endif{{ $l['description'] }} — {{ $l['qty'] }} × ৳{{ \App\Core\Support\Money::format($l['unit_price']) }} = ৳{{ \App\Core\Support\Money::format($l['amount']) }}</li>
                                @endforeach
                                @if (bccomp((string) $v->fee, '0', 4) > 0)
                                    <li>{{ __('service::field.diagnosis_fee') }} — ৳{{ \App\Core\Support\Money::format((string) $v->fee) }}</li>
                                @endif
                            </ul>
                        </details>
                    </li>
                @endforeach
            </ol>
        @endif

        <h3 class="mb-1 mt-4 font-semibold">{{ __('service::field.history') }}</h3>
        <ol class="space-y-0.5 text-sm">
            @foreach ($job->events as $event)
                <li>{{ $event->happened_at->format('d/m H:i') }} — {{ __('service::field.state_is.'.$event->to_state) }}
                    @if ($event->minutes_in_stage !== null) <span class="text-(--color-ink-muted)">({{ __('service::field.minutes', ['m' => $event->minutes_in_stage]) }})</span> @endif
                    · {{ $event->user?->name ?? '—' }} @if ($event->note) — {{ $event->note }} @endif @if ($event->for_customer)<x-ui.badge tone="info">{{ __('service::field.shown_to_customer') }}</x-ui.badge>@endif</li>
            @endforeach
        </ol>
    </section>

    {{-- গ · রোগনির্ণয় আর প্রস্তাব --}}
    <section data-boxed class="{{ $box }} lg:col-span-2">
        <h2 class="mb-2 font-semibold">{{ __('service::field.diagnosis') }} · {{ __('service::field.quote') }}</h2>
        @if ($job->quote_total !== null)
            <p class="mb-2 text-sm">{{ __($quoteOptions === [] ? 'service::field.quote_total' : 'service::field.quote_from') }}: <b>৳ {{ \App\Core\Support\Money::format((string) $job->quote_total) }}</b>
                · {{ __('service::field.quote_version') }} {{ $job->quote_version }}</p>
        @endif

        {{-- ⭐ ফাঁক ১৬৫ — এই ত্রুটির মেরামতের ধাপ --}}
        @if ($job->sopSteps() !== [])
            <div data-fault-sop class="my-2 rounded border border-(--color-border) p-2 text-sm">
                <p class="font-medium">{{ __('service::field.fault_sop') }}</p>
                <ol class="ms-5 list-decimal">@foreach ($job->sopSteps() as $step)<li data-sop-step>{{ $step }}</li>@endforeach</ol>
            </div>
        @endif
        @can('diagnose', $job)
            <form method="POST" action="{{ route('service.job.quote', ['job' => $job->id]) }}">
                @csrf
                <label for="diagnosis" class="block text-sm font-medium">{{ __('service::field.diagnosis') }}</label>
                {{-- ⭐ ফাঁক ১৪৪ — তৈরি লেখা থাকলে বাছা যায়; নিজের লেখা থাকলে বাছাটা আগে বসে --}}
                @if (\App\Modules\Service\Models\JobCard::canned('diagnosis') !== [])
                    <div class="mb-2 max-w-xl" data-canned-diagnosis>
                        <x-ui.select name="diagnosis_pick" :label="__('service::field.canned_pick')" placeholder="—"
                            :options="collect(\App\Modules\Service\Models\JobCard::canned('diagnosis'))->mapWithKeys(fn ($t) => [$t => $t])->all()" />
                    </div>
                @endif
                <textarea id="diagnosis" name="diagnosis" rows="2" class="{{ $input }}">{{ old('diagnosis', $job->diagnosis) }}</textarea>
                {{-- ⭐ ফাঁক ৮০ — ত্রুটির কোড (সেটিংয়ে তালিকা থাকলে) --}}
                @if (\App\Modules\Service\Models\JobCard::faultCodes() !== [])
                    <div data-fault-code class="mt-2 max-w-80">
                        <label for="fault_code" class="block text-sm font-medium">{{ __('service::field.fault_code') }}</label>
                        <select id="fault_code" name="fault_code" required class="{{ $input }}">
                            <option value="">—</option>
                            @foreach (\App\Modules\Service\Models\JobCard::faultCodes() as $code => $label)
                                <option value="{{ $code }}" @selected(old('fault_code', $job->fault_code) === $code)>{{ $code }} · {{ $label }}</option>
                            @endforeach
                        </select>
                        @error('fault_code')<p class="mt-1 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
                    </div>
                @endif
                {{-- ⭐ ফাঁক ১২০ — ঝুঁকির মেরামত: টিক দিলে গ্রাহকের "হ্যাঁ"-তে সই লাগবে --}}
                <fieldset data-risk-kinds class="mt-2">
                    <legend class="text-sm font-medium">{{ __('service::field.risks') }}</legend>
                    <div class="mt-1 flex flex-wrap gap-x-4">
                        @foreach (\App\Modules\Service\Models\JobCard::RISKS as $r)
                            <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                                <input type="checkbox" name="risks[]" value="{{ $r }}" @checked(in_array($r, old('risks', $job->risk_kinds ?? []), true)) class="size-4">
                                {{ __('service::field.risk_is.'.$r) }}
                            </label>
                        @endforeach
                    </div>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('service::field.risks_hint') }}</p>
                </fieldset>
                {{-- ⭐ ফাঁক ১১০ — রোগনির্ণয়ের চেকলিস্ট (যন্ত্রের ধরন ধরে) --}}
                @if ($job->diagChecklist() !== [])
                    <fieldset data-diag-checklist class="mt-2">
                        <legend class="text-sm font-medium">{{ __('service::field.diag_checks') }}</legend>
                        <div class="mt-1 grid gap-1 sm:grid-cols-2">
                            @foreach ($job->diagChecklist() as $i => $item)
                                <label class="flex items-center justify-between gap-2 text-sm">
                                    <span>{{ $item }}</span>
                                    <select name="diag[{{ md5($item) }}]" @required((bool) app(\App\Core\Services\SettingsService::class)->get('service.diag.required', false)) class="{{ $input }} w-36">
                                        <option value="">—</option>
                                        @foreach (\App\Modules\Service\Models\JobCard::CHECK_RESULTS as $res)
                                            <option value="{{ $res }}" @selected(old('diag.'.md5($item), ($job->diag_checks ?? [])[$item] ?? '') === $res)>{{ __('service::field.result_is.'.$res) }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endforeach
                        </div>
                        @error('diag')<p class="mt-1 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
                    </fieldset>
                @endif
                <div class="mt-2 max-w-60">
                    <x-ui.field name="diagnosis_fee" type="number" numeric :label="__('service::field.diagnosis_fee')" :value="old('diagnosis_fee', $job->diagnosis_fee)" />
                </div>

                {{-- ⭐ S5 — দামের তালিকা থেকে: এই যন্ত্রে যা খাটে; বাছলে মজুরি আর যন্ত্রাংশের সারি নিজে বসে --}}
                @if (($priceItems ?? collect())->isNotEmpty())
                    <fieldset class="mt-3">
                        <legend class="mb-1 text-sm font-medium">{{ __('service::field.from_price_list') }}</legend>
                        <div class="grid gap-1 sm:grid-cols-2">
                            @foreach ($priceItems as $item)
                                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                                    <input type="checkbox" name="price_items[]" value="{{ $item->id }}" class="size-4">
                                    <span>{{ $item->label() }} · ৳{{ \App\Core\Support\Money::format((string) $item->labour_price) }}@if ($item->part) + {{ $item->part->code }}@endif</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                {{-- ⭐ ফাঁক ১৫৭ — এই মডেলে আগের কাজের বিল --}}
                @php($past = app(\App\Modules\Service\Services\ServiceReports::class)->modelHistory($job))
                @if ($past !== null)
                    <p class="mt-2 text-sm text-(--color-ink-muted)" data-model-history>{{ __('service::field.model_history', ['jobs' => $past['jobs'], 'avg' => \App\Core\Support\Money::format($past['avg']), 'min' => \App\Core\Support\Money::format($past['min']), 'max' => \App\Core\Support\Money::format($past['max'])]) }}</p>
                @endif

                <div class="mt-3 overflow-x-auto">
                    <div class="grid min-w-[50rem] grid-cols-[8rem_10rem_1fr_5rem_7rem_6rem] gap-2 text-xs font-medium text-(--color-ink-muted)">
                        <span>{{ __('service::field.line_kind') }}</span><span>{{ __('service::field.product_code') }}</span>
                        <span>{{ __('service::field.description') }}</span><span>{{ __('service::field.qty') }}</span><span>{{ __('service::field.unit_price') }}</span>
                        <span>{{ __('service::field.option') }}</span>
                    </div>
                    @if ($fits->isNotEmpty())
                        <datalist id="svc-fits" data-part-fits>
                            @foreach ($fits as $p)<option value="{{ $p->code }}">{{ $p->name() }}</option>@endforeach
                        </datalist>
                    @endif
                    @foreach ($lines as $i => $line)
                        <div class="mt-1 grid min-w-[50rem] grid-cols-[8rem_10rem_1fr_5rem_7rem_6rem] gap-2">
                            <select name="lines[{{ $i }}][kind]" aria-label="{{ __('service::field.line_kind') }}" class="{{ $input }}">
                                @foreach ([...QuoteLine::KINDS, QuoteLine::OWN_PART] as $kind)
                                    <option value="{{ $kind }}" @selected(($line['kind'] ?? 'part') === $kind)>{{ __('service::field.line_kind_is.'.$kind) }}</option>
                                @endforeach
                            </select>
                            @if (! empty($line['price_item_id']))<input type="hidden" name="lines[{{ $i }}][price_item_id]" value="{{ $line['price_item_id'] }}">@endif
                            <input name="lines[{{ $i }}][product_code]" value="{{ $line['product_code'] ?? '' }}" @if ($fits->isNotEmpty()) list="svc-fits" @endif aria-label="{{ __('service::field.product_code') }}" class="{{ $input }}">
                            <input name="lines[{{ $i }}][description]" value="{{ $line['description'] ?? '' }}" aria-label="{{ __('service::field.description') }}" class="{{ $input }}">
                            <input name="lines[{{ $i }}][qty]" value="{{ $line['qty'] ?? '1' }}" inputmode="decimal" aria-label="{{ __('service::field.qty') }}" class="{{ $input }} text-end">
                            <input name="lines[{{ $i }}][unit_price]" value="{{ $line['unit_price'] ?? '' }}" inputmode="decimal" aria-label="{{ __('service::field.unit_price') }}" class="{{ $input }} text-end">
                            {{-- ⭐ ফাঁক ৬২ — খালি = সবসময়; নম্বর = সেই বিকল্পের সারি --}}
                            <select name="lines[{{ $i }}][option_no]" aria-label="{{ __('service::field.option') }}" class="{{ $input }}">
                                <option value="">{{ __('service::field.option_always') }}</option>
                                @foreach (QuoteLine::OPTIONS as $n)
                                    <option value="{{ $n }}" @selected((int) ($line['option_no'] ?? 0) === $n)>{{ __('service::field.option_n', ['n' => $n]) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3"><x-ui.button type="submit" tone="primary">{{ __('service::field.save_quote') }}</x-ui.button></div>
            </form>
        @else
            @if ($job->faultLabel())<p data-fault-label class="text-sm font-medium">{{ __('service::field.fault_code') }}: {{ $job->faultLabel() }}</p>@endif
            <p class="whitespace-pre-line text-sm">{{ $job->diagnosis ?: '—' }}</p>
            @if (! empty($job->diag_checks))
                <ul data-diag-result class="mt-1 flex flex-wrap gap-1 text-xs">
                    @foreach ($job->diag_checks as $item => $res)
                        <li><x-ui.badge :tone="$res === 'ok' ? 'success' : ($res === 'fault' ? 'danger' : 'draft')">{{ $item }}: {{ __('service::field.result_is.'.$res) }}</x-ui.badge></li>
                    @endforeach
                </ul>
            @endif
            @if ($job->lines->isNotEmpty())
                <ul class="mt-2 text-sm">
                    @foreach ($job->lines as $l)
                        <li>{{ __('service::field.line_kind_is.'.($l->customer_supplied ? QuoteLine::OWN_PART : $l->kind)) }} · {{ $l->description }}@if ($l->option_no) ({{ __('service::field.option_n', ['n' => $l->option_no]) }})@endif · {{ rtrim(rtrim((string) $l->qty, '0'), '.') }} × {{ \App\Core\Support\Money::format((string) $l->unit_price) }} = {{ \App\Core\Support\Money::format((string) $l->amount) }}</li>
                    @endforeach
                </ul>
            @endif
        @endcan
        {{-- ⭐ গ্রাহকের "হ্যাঁ"-তে শাখার গুদামে ধরা যন্ত্রাংশ (ফাঁক ৩, ১৮ ডিসেম্বর ২০২৬) --}}
        @php($held = app(\App\Modules\Service\Services\JobParts::class)->held($job))
        @if ($job->lines->contains(fn ($l) => $l->kind === 'part' && $l->product_id !== null))
            <p class="mt-2 text-xs text-(--color-ink-muted)" data-parts-held>
                {{ $held === [] ? __('service::field.parts_held_none') : __('service::field.parts_held') }}@if ($held !== []):
                    @foreach ($job->lines->where('kind', 'part')->whereNotNull('product_id')->unique('product_id') as $l){{ $l->product?->name() }} × {{ rtrim(rtrim($held[$l->product_id] ?? '0', '0'), '.') ?: '0' }}@if (! $loop->last), @endif @endforeach
                @endif
            </p>
        @endif
        {{-- ⭐ ফাঁক ৮৩ — কাজ থেকেই বিশেষ অর্ডার; মাল এলে কাজ নিজে মেরামতে আর গ্রাহককে SMS --}}
        @if ($job->special_order_id !== null)
            <p class="mt-2 text-xs" data-special-order>{{ __('service::field.special_order_is') }}:
                {{ \App\Modules\Purchase\Models\PurchaseRequisition::query()->whereKey($job->special_order_id)->value('document_no') ?? '—' }}
                · {{ $job->special_order_arrived_at === null ? __('service::field.special_order_waiting') : __('service::field.special_order_arrived_on', ['at' => $job->special_order_arrived_at->format('d/m H:i')]) }}</p>
        @endif
        @if (in_array($job->status, [JobCard::DIAGNOSING, JobCard::AWAITING_CONSENT, JobCard::AWAITING_PARTS, JobCard::IN_REPAIR], true)
            && $job->lines->contains(fn ($l) => $l->kind === 'part' && $l->product_id !== null))
            {{-- ⭐ ফাঁক ১৪২ — সরবরাহকারীদের দর; বাছাটা বিশেষ অর্ডারে যায় --}}
            @php($partQuotes = \App\Modules\Service\Models\PartQuote::query()->with(['product', 'supplier'])->where('job_card_id', $job->id)->orderBy('product_id')->orderBy('rate')->get())
            <div class="mt-3" data-part-quotes>
                <p class="text-sm font-medium">{{ __('service::field.part_quotes') }}</p>
                @foreach ($partQuotes as $pq)
                    <div class="flex flex-wrap items-center gap-2 py-1 text-sm" data-part-quote="{{ $pq->id }}">
                        <span>{{ $pq->product?->name() }}</span> · <span>{{ $pq->supplier?->name() }}</span>
                        · <b class="tabular-nums">৳{{ \App\Core\Support\Money::format((string) $pq->rate) }}</b>
                        @if ($pq->lead_days !== null) · {{ __('service::field.lead_days_is', ['n' => $pq->lead_days]) }} @endif
                        @if ($pq->note) · <span class="text-(--color-ink-muted)">{{ $pq->note }}</span> @endif
                        @if ($pq->chosen)
                            <x-ui.badge tone="success">{{ __('service::field.part_quote_chosen') }}</x-ui.badge>
                        @else
                            @can('update', $job)
                                <form method="POST" action="{{ route('service.job.part_quote.choose', ['job' => $job->id, 'quote' => $pq->id]) }}">
                                    @csrf
                                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.part_quote_choose') }}</x-ui.button>
                                </form>
                            @endcan
                        @endif
                    </div>
                @endforeach
                @can('update', $job)
                    <form method="POST" action="{{ route('service.job.part_quote', ['job' => $job->id]) }}" class="mt-2 grid gap-2 sm:grid-cols-6" data-part-quote-form>
                        @csrf
                        <x-ui.select name="product_id" :label="__('service::field.part')" required
                            :options="$job->lines->filter(fn ($l) => $l->kind === 'part' && $l->product_id !== null)->mapWithKeys(fn ($l) => [$l->product_id => $l->description])->all()" />
                        <x-ui.field name="supplier_code" :label="__('service::field.supplier_code')" required />
                        <x-ui.field name="rate" :label="__('service::field.rate')" numeric required />
                        <x-ui.field type="number" name="lead_days" :label="__('service::field.lead_days')" min="0" max="365" />
                        <x-ui.field name="note" id="part_quote_note" :label="__('service::field.note')" />
                        <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.part_quote_add') }}</x-ui.button></div>
                    </form>
                @endcan
            </div>
            @can('update', $job)
                @can('purchase.requisition.create')
                    <form method="POST" action="{{ route('service.job.special_order', ['job' => $job->id]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="grow"><x-ui.field name="note" id="special_order_note" :label="__('service::field.special_order_note')" /></div>
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.special_order') }}</x-ui.button>
                    </form>
                @endcan
            @endcan
        @endif
    </section>
</div>
