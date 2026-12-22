@php
    use App\Modules\Service\Models\JobCard;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $row = fn (string $label, ?string $value) => ['label' => $label, 'value' => ($value === null || $value === '') ? '—' : $value];
    $device = [
        $row(__('service::field.device_type'), __('service::field.device_type_is.'.$job->device_type)),
        $row(__('service::field.brand'), $job->brand),
        $row(__('service::field.model'), $job->model),
        $row(__('service::field.color'), $job->color),
        $row(__('service::field.imei1'), $job->imei1),
        $row(__('service::field.imei2'), $job->imei2),
        $row(__('service::field.serial_no'), $job->serial_no),
        // ⭐ ফাঁক ৬৭ — যন্ত্রের ধরনের নিজস্ব ঘর (লেখা থাকলে)
        ...array_map(fn (array $cf) => $row($cf['label'], $cf['value']), app(\App\Modules\Service\Services\JobFields::class)->shown($job)),
    ];
    $warranty = [
        $row(__('service::field.intake_kind'), __('service::field.kind_is.'.$job->intake_kind)),
        $row(__('service::field.sold_on'), $job->sold_on?->format('d/m/Y')),
        $row(__('service::field.warranty'), $job->warranty_kind ? __('service::field.warranty_kind_is.'.$job->warranty_kind) : null),
        $row(__('service::field.warranty_to'), $job->warranty_to?->format('d/m/Y')),
        // ⭐ ফাঁক ৭ — আমাদের মেরামতের ওয়ারেন্টিতে ফেরত
        ...($job->rework_of_id !== null ? [$row(__('service::field.rework_of'), $job->reworkOf?->document_no)] : []),
    ];
    $checks = collect($job->pre_checks ?? [])->map(fn ($r, $k) => __('service::field.check_is.'.$k).': '.__('service::field.result_is.'.$r))->implode(' · ');
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::doc.job') }} {{ $job->document_no }}</x-slot:title>
    <x-ui.errors />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
            {{ session('saved') }}
        </div>
    @endif

    <x-ui.page-header :more="\App\Modules\Service\Support\ServiceRowMenu::more((string) $job->document_no, [
                          ['label' => __('service::field.print_slip'), 'icon' => 'printer', 'url' => route('service.job.slip', ['job' => $job->id]), 'blank' => true],
                          ['label' => __('service::field.print_tag'), 'icon' => 'printer', 'url' => route('service.job.tag', ['job' => $job->id]), 'blank' => true],
                      ])"
                      :title="__('service::doc.job').' '.$job->document_no"
                      :subtitle="$job->customer_name.' · '.$job->customer_phone.' · '.$job->deviceName().($job->source ? ' · '.__('service::field.from_source.'.$job->source).' '.$job->source_ref : '')">
        <x-slot:actions>
            {{-- ⭐ ফাঁক ১৯০ — এই যন্ত্রের নতুন কাজ: গ্রাহক আর যন্ত্র আগে থেকে ভরা জমার ফর্ম (নম্বর থাকলে ওয়ারেন্টি যাচাইও) --}}
            @can('create', \App\Modules\Service\Models\JobCard::class)
                <x-ui.button :href="route('service.job.create', $job->againQuery())" data-job-again>{{ __('service::field.job_again') }}</x-ui.button>
            @endcan
            {{-- ⭐ ফাঁক ৪৫ — WhatsApp-এ গ্রাহককে এখনকার অবস্থা (লেখা আগেই ভরা) --}}
            @if ($wa = $job->whatsappUrl(\App\Models\Company::query()->find($job->company_id)?->name()))
                <x-ui.button :href="$wa" target="_blank" rel="noopener" data-job-whatsapp>{{ __('service::field.whatsapp') }}</x-ui.button>
            @endif
            <x-ui.print-menu :documents="[
                ['label' => __('service::field.print_slip'), 'url' => route('service.job.slip', ['job' => $job->id])],
                ['label' => __('service::field.print_tag'), 'url' => route('service.job.tag', ['job' => $job->id])],
                // ⭐ ফাঁক ৫১ — কোটেশন (থাকলে)
                ...((int) $job->quote_version > 0 && $job->status !== \App\Modules\Service\Models\JobCard::CANCELLED ? [['label' => __('service::field.print_quote'), 'url' => route('service.job.quote.print', ['job' => $job->id])]] : []),
                // ⭐ ফাঁক ৫৬ — কাজের ইতিহাস
                ['label' => __('service::field.print_history'), 'url' => route('service.job.history', ['job' => $job->id])],
                ...($job->smsLocale() !== null
                    ? [['label' => __('service::field.print_history_customer'), 'url' => route('service.job.history', ['job' => $job->id, 'for' => 'customer'])]] : []),
                // ⭐ ফাঁক ১৫১ — মেরামত হয় না এমন যন্ত্রের চিঠি
                ...($job->outcome === \App\Modules\Service\Models\JobCard::UNREPAIRABLE && $job->ber_reason !== null
                    ? [['label' => __('service::field.ber_letter'), 'url' => route('service.job.ber.print', ['job' => $job->id])]] : []),
                // ⭐ ফাঁক ৯ — হাতে দেওয়ার সময় মেরামতের প্রতিবেদন
                ...(in_array($job->status, [\App\Modules\Service\Models\JobCard::READY, \App\Modules\Service\Models\JobCard::DELIVERED], true)
                    ? [['label' => __('service::field.print_report'), 'url' => route('service.job.report', ['job' => $job->id])]] : []),
            ]" />
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <x-ui.badge tone="info">{{ __('service::field.state_is.'.$job->status) }}</x-ui.badge>
        @if ($job->express) <x-ui.badge tone="danger">{{ __('service::field.express') }}</x-ui.badge> @endif
        {{-- ⭐ ফাঁক ১৬৯ — এই গ্রাহকের সব কাজ --}}
        <a data-customer-jobs-link class="text-(--color-link) hover:underline" href="{{ route('service.customer.jobs', ['phone' => $job->customer_phone]) }}">{{ __('service::field.cust_title') }}</a>
        {{-- ⭐ ফাঁক ১২৪ — গ্রাহকের সতর্কতা --}}
        @foreach (\App\Modules\Service\Models\CustomerFlag::forPhone($job->customer_phone) as $flag)
            <span data-customer-flag="{{ $flag->kind }}" title="{{ $flag->note }}"><x-ui.badge :tone="$flag->tone()">{{ __('service::field.flag_is.'.$flag->kind) }}</x-ui.badge></span>
        @endforeach
        @if ($job->parts_released_at) <span data-parts-released title="{{ $job->parts_released_at->format('d/m/Y') }}"><x-ui.badge tone="pending">{{ __('service::field.parts_released') }}</x-ui.badge></span> @endif
        @if ($job->activation_lock === 'on') <span data-activation-lock-on><x-ui.badge tone="danger">{{ __('service::field.activation_lock_on') }}</x-ui.badge></span> @endif
        @if ($job->under_warranty && ! $job->warranty_void)
            <x-ui.badge tone="success">{{ __('service::field.under_warranty') }}</x-ui.badge>
        @elseif ($job->warranty_void)
            <x-ui.badge tone="danger">{{ __('service::field.warranty_void') }}</x-ui.badge>
        @endif
        <span class="text-(--color-ink-muted)">
            {{ __('service::field.received_at') }}: {{ $job->received_at?->format('d/m/Y H:i') }}
            · {{ __('service::field.received_by') }}: {{ $job->receiver?->name ?? '—' }}
            @if ($job->branch) · {{ $job->branch->name() }} @endif
            @if ($job->promised_on) · {{ __('service::field.promised_on') }}: {{ $job->promised_on->format('d/m/Y') }} @endif
        </span>
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <section data-boxed class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.device') }}</h2>
            <dl class="grid grid-cols-[10rem_1fr] gap-x-3 gap-y-1 text-sm">
                @foreach ($device as $r)
                    <dt class="text-(--color-ink-muted)">{{ $r['label'] }}</dt><dd>{{ $r['value'] }}</dd>
                @endforeach
            </dl>
        </section>

        <section data-boxed class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.warranty') }}</h2>
            <dl class="grid grid-cols-[10rem_1fr] gap-x-3 gap-y-1 text-sm">
                @foreach ($warranty as $r)
                    <dt class="text-(--color-ink-muted)">{{ $r['label'] }}</dt><dd>{{ $r['value'] }}</dd>
                @endforeach
                <dt class="text-(--color-ink-muted)">{{ __('service::field.estimate_amount') }}</dt>
                <dd>{{ $job->estimate_amount !== null ? \App\Core\Support\Money::format((string) $job->estimate_amount) : '—' }}</dd>
                @if ($job->preapproved_limit !== null)
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.preapproved_limit') }}</dt>
                    <dd data-job-preapproved>৳{{ \App\Core\Support\Money::format((string) $job->preapproved_limit) }}</dd>
                @endif
            </dl>
        </section>

        <section data-boxed class="{{ $box }} lg:col-span-2">
            <h2 class="mb-2 font-semibold">{{ __('service::field.problem') }}</h2>
            <p class="whitespace-pre-line text-sm">{{ $job->problem }}</p>

            <dl class="mt-3 grid grid-cols-[10rem_1fr] gap-x-3 gap-y-1 text-sm">
                <dt class="text-(--color-ink-muted)">{{ __('service::field.accessories') }}</dt>
                <dd>{{ collect($job->accessories ?? [])->map(fn ($a) => __('service::field.accessory_is.'.$a))->implode(', ') ?: '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('service::field.conditions') }}</dt>
                <dd>{{ collect($job->conditions ?? [])->map(fn ($c) => __('service::field.condition_is.'.$c))->implode(', ') ?: '—' }}</dd>
                @if (! empty($job->condition_zones))
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.condition_zones') }}</dt>
                    <dd data-condition-zones-shown>{{ $job->zonesText() }}</dd>
                @endif
                <dt class="text-(--color-ink-muted)">{{ __('service::field.condition_note') }}</dt>
                <dd class="whitespace-pre-line">{{ $job->condition_note ?: '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('service::field.pre_checks') }}</dt>
                <dd>{{ $checks ?: '—' }}</dd>
                @if ($job->qc_at)
                    {{-- ⭐ মেরামতের পরের পরীক্ষা (ফাঁক ৪) --}}
                    <dt class="text-(--color-ink-muted)">{{ __('service::field.qc_checks') }}</dt>
                    <dd data-qc-done>
                        {{ collect($job->qc_checks ?? [])->map(fn ($r, $k) => __('service::field.check_is.'.$k).': '.__('service::field.result_is.'.$r))->implode(' · ') }}
                        <span class="block text-xs text-(--color-ink-muted)">{{ __('service::field.qc_done_by', ['name' => \App\Models\User::query()->whereKey($job->qc_by)->value('name') ?? '—', 'at' => $job->qc_at->format('d/m/Y H:i')]) }}</span>
                    </dd>
                @endif
                <dt class="text-(--color-ink-muted)">{{ __('service::field.passcode') }}</dt>
                <dd>
                    @if (! $job->hasPasscode())
                        {{ __('service::field.passcode_none') }}
                    @elseif ($passcode !== null)
                        <span class="font-mono">{{ $passcode }}</span>
                        <span class="block text-xs text-(--color-ink-muted)">{{ __('service::message.passcode_shown') }}</span>
                    @else
                        {{ __('service::field.passcode_set') }} ({{ __('service::field.passcode_kind_is.'.($job->passcode_kind ?? 'pin')) }})
                        @can('passcode', $job)
                            <form method="POST" action="{{ route('service.job.passcode', ['job' => $job->id]) }}" class="inline">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('service::field.show_passcode') }}</x-ui.button>
                            </form>
                        @endcan
                    @endif
                </dd>
            </dl>
        </section>
    </div>

    {{-- ⭐ ফাঁক ১৪৪ — টীকার তৈরি লেখা, ঘরে লিখতে শুরু করলে প্রস্তাব (জাভাস্ক্রিপ্ট ছাড়া) --}}
    <datalist id="svc-canned-note" data-canned-note>
        @foreach (\App\Modules\Service\Models\JobCard::canned('note') as $t)
            <option value="{{ $t }}"></option>
        @endforeach
    </datalist>
    @include('service::job.partials.bulletins')
    @include('service::job.partials.batch')
    @include('service::job.partials.workflow')
    @include('service::job.partials.flags')
    @include('service::job.partials.watch')
    @include('service::job.partials.steps')
    @include('service::job.partials.contacts')
    @include('service::job.partials.remote')
    @include('service::job.partials.insurance')
    @include('service::job.partials.rma')
    @include('service::job.partials.logistics')
    @include('service::job.partials.used')
    @include('service::job.partials.part-returns')
    @include('service::job.partials.packages')
    @include('service::job.partials.billing')

    {{-- ⭐ সার্ভিসের ফাঁক ৬ (১৮ ডিসেম্বর ২০২৬) — জমার সময়ের যন্ত্রের ছবি, দাগ-ফাটলের প্রমাণ, মেরামতের পরের ছবি, ব্র্যান্ডের কাগজ
         (RepairDesk / Zoho FSM-এর "job photos")। ⓘ সাধারণ কাগজের দরজা দিয়েই — বাইট দেখে ধরন, শাখার দেয়াল, কে সরাতে পারেন --}}
    {{-- ⭐ সার্ভিসের ফাঁক ৮ — এই যন্ত্র আগে কবে এসেছিল ([[JobCard::earlierJobs()]]) --}}
    @php($earlier = $job->earlierJobs())
    @if ($earlier->isNotEmpty())
        <section data-device-history class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 font-semibold">{{ __('service::field.device_history') }} ({{ $earlier->count() }})</h2>
            <ul class="ui-list text-sm">
                @foreach ($earlier as $old)
                    <li data-earlier-job="{{ $old->id }}">
                        <a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $old->id]) }}">{{ $old->document_no }}</a>
                        · {{ $old->received_at?->format('d/m/Y') }}
                        · {{ __('service::field.state_is.'.$old->status) }}@if ($old->outcome) · {{ __('service::field.outcome_is.'.$old->outcome) }}@endif
                        @if ($old->technician) · {{ $old->technician->name() }}@endif
                        @if ($old->problem)<span class="block text-(--color-ink-muted)">{{ \Illuminate\Support\Str::limit($old->problem, 120) }}</span>@endif
                        {{-- ⭐ ফাঁক ৮৮ — আগের কাজে বসানো যন্ত্রাংশ: সিরিয়াল আর সরবরাহকারীর ওয়ারেন্টি এখনো আছে কি না --}}
                        @foreach ($old->lines->whereNotNull('part_serial') as $p)
                            <span class="block" data-installed-part="{{ $p->id }}">{{ $p->description }} · {{ $p->part_serial }}@if ($p->part_warranty_to) · <x-ui.badge :tone="$p->part_warranty_to->endOfDay()->isPast() ? 'draft' : 'success'">{{ __($p->part_warranty_to->endOfDay()->isPast() ? 'service::field.part_warranty_over' : 'service::field.part_warranty_on', ['date' => $p->part_warranty_to->format('d/m/Y')]) }}</x-ui.badge>@endif</span>
                        @endforeach
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ⭐ সার্ভিসের ফাঁক ২১ — এই গ্রাহকের অন্য কাজ ([[JobCard::customerJobs()]]) --}}
    @php($theirs = $job->customerJobs())
    @if ($theirs->isNotEmpty())
        <section data-customer-history class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 flex flex-wrap items-center justify-between gap-2 font-semibold">
                <span>{{ __('service::field.customer_history') }} ({{ $theirs->count() }})</span>
                <a data-customer-devices-link class="text-sm font-normal text-(--color-link) underline" href="{{ route('service.job.devices', ['job' => $job->id]) }}">{{ __('service::field.customer_devices') }}</a>
            </h2>
            <ul class="ui-list text-sm">
                @foreach ($theirs as $other)
                    <li data-customer-job="{{ $other->id }}">
                        <a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $other->id]) }}">{{ $other->document_no }}</a>
                        · {{ $other->received_at?->format('d/m/Y') }} · {{ $other->deviceName() }}
                        · {{ __('service::field.state_is.'.$other->status) }}
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ⭐ ফাঁক ২০ — জমার সময় গ্রাহকের সই --}}
    @if ($job->intake_signature)
        <section data-intake-signed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('service::field.intake_signed') }}</h2>
            <p class="text-sm">{{ $job->intake_signer }} · {{ $job->received_at?->format('d/m/Y H:i') }}</p>
            <img src="{{ $job->intake_signature }}" alt="{{ __('service::field.intake_signed') }}" class="mt-2 h-[7rem] rounded-(--radius-field) border border-(--color-border) bg-white">
        </section>
    @endif

    {{-- ⭐ ফাঁক ১০১ — হাতে নেওয়ার সময় গ্রাহকের সই --}}
    @if ($job->handover_signature)
        <section data-handover-signed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('service::field.handover_signed') }}</h2>
            <p class="text-sm">{{ $job->handover_signer }} · {{ $job->delivered_at?->format('d/m/Y H:i') }}</p>
            <img src="{{ $job->handover_signature }}" alt="{{ __('service::field.handover_signed') }}" class="mt-2 h-[7rem] rounded-(--radius-field) border border-(--color-border) bg-white">
        </section>
    @endif

    {{-- ⭐ ফাঁক ১৯৯ — হাতে দেওয়ার মুহূর্তের ছবি --}}
    @if (! empty($job->handover_photo_ids))
        <section data-handover-photos class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('service::field.handover_photos') }}</h2>
            <div class="flex flex-wrap gap-2">
                @foreach (\App\Models\Attachment::query()->whereKey($job->handover_photo_ids)->get() as $photo)
                    <a href="{{ route('attachment.download', $photo) }}" target="_blank" rel="noopener">
                        <img src="{{ route('attachment.download', $photo) }}" alt="{{ __('service::field.handover_photos') }}" loading="lazy"
                             class="size-24 rounded-(--radius-field) border border-(--color-border) object-cover">
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <div data-job-photos>
        <x-ui.attachments :document="$job" />
    </div>
</x-layouts.app>
