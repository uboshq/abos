{{-- ⭐ S4 — কাউন্টারের বিল আর হাতে দেওয়া ([[JobBilling]]); টাকা নেয় কাউন্টার, এখানে কেবল ধরে রাখা বিল --}}
@php
    use App\Core\Support\DocumentStatus;
    use App\Modules\Service\Models\JobCard;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $inv = $job->invoice;
    $live = $inv !== null && $inv->status !== DocumentStatus::CANCELLED;
    $paid = $inv !== null && in_array($inv->status, DocumentStatus::POSTED, true);
    $charge = bccomp((string) $billTotal, '0', 4) > 0;
@endphp

{{-- ⭐ S5 — আগাম টাকা: গ্রাহকের খাতায় আদায় (বিক্রয়ের আদায়ের পাতা), বিলের সময় কাউন্টারে মেলে। ⛔ হাঁটা-গ্রাহকে আগাম নয় — কার টাকা বোঝা যেত না --}}
@if ($job->isOpen() && $job->isChargeable())
<section data-boxed class="{{ $box }} mt-4">
    <h2 class="mb-2 font-semibold">{{ __('service::field.advance') }}</h2>
    @if ($job->customer)
        <p class="text-sm">{{ $job->customer->nameWithPoint() }} · {{ __('service::field.advance_held') }}: <b class="tabular-nums">৳{{ \App\Core\Support\Money::format((string) ($advance ?? '0')) }}</b></p>
        {{-- ⭐ ফাঁক ৮১ — চাওয়া অগ্রিম (সেটিংয়ের %) --}}
        @php($deposit = \App\Modules\Service\Services\JobWorkflow::deposit($job))
        @if (bccomp($deposit['need'], '0', 4) > 0)
            <p class="text-sm" data-deposit-need>{{ __('service::field.deposit_need') }}: <b class="tabular-nums">৳{{ \App\Core\Support\Money::format($deposit['need']) }}</b>
                @if (bccomp($deposit['short'], '0', 4) > 0) <x-ui.badge tone="pending">{{ __('service::field.deposit_short', ['amount' => \App\Core\Support\Money::format($deposit['short'])]) }}</x-ui.badge> @endif</p>
        @endif
        @can('sales.collection.create')
            <x-ui.button class="mt-2" tone="secondary" :href="route('sales.collection.create', ['customer' => $job->customer_id])" target="_blank">{{ __('service::field.take_advance') }}</x-ui.button>
        @endcan
    @else
        <p class="text-sm text-(--color-ink-muted)">{{ __('service::field.advance_needs_customer') }}</p>
    @endif
</section>
@endif

{{-- ⭐ ফাঁক ১১৪ — বদলি যন্ত্র: ওয়ারেন্টির খোলা কাজে মজুদ থেকে এখনই একটা --}}
@if ($job->exchange_at !== null || auth()->user()?->can('exchange', $job))
<section data-boxed class="{{ $box }} mt-4">
    <h2 class="mb-2 font-semibold">{{ __('service::field.exchange_title') }}</h2>
    @if ($job->exchange_at !== null)
        <p data-exchanged class="text-sm"><x-ui.badge tone="info">{{ __('service::field.exchange_given') }}</x-ui.badge>
            {{ $job->exchangeProduct?->name() }}{{ $job->exchange_serial ? ' · '.$job->exchange_serial : '' }} · {{ $job->exchange_at->format('d/m/Y H:i') }}</p>
    @elseif (auth()->user()?->can('exchange', $job))
        <form method="POST" action="{{ route('service.job.exchange', ['job' => $job->id]) }}" data-exchange-form class="grid gap-2 sm:grid-cols-4">
            @csrf
            <x-ui.field name="exchange_product" :label="__('service::field.exchange_product')" required />
            <x-ui.field name="exchange_serial" :label="__('service::field.exchange_serial')" />
            <x-ui.select name="warehouse_id" id="exchange_warehouse" :label="__('service::field.warehouse')" :options="$warehouses" placeholder="—" required />
            <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.exchange_give') }}</x-ui.button></div>
            <p class="text-xs text-(--color-ink-muted) sm:col-span-4">{{ __('service::field.exchange_hint') }}</p>
        </form>
    @endif
</section>
@endif

@if (in_array($job->status, [JobCard::READY, JobCard::DELIVERED], true))
<section data-boxed class="{{ $box }} mt-4">
    <h2 class="mb-2 font-semibold">{{ __('service::field.billing') }}</h2>

    <p class="text-sm">
        @if ($charge)
            {{ __('service::field.bill_total') }}: <b class="tabular-nums">{{ \App\Core\Support\Money::format((string) $billTotal) }}</b>
        @else
            {{ $job->isChargeable() ? __('service::field.nothing_to_charge') : __('service::field.warranty_no_bill') }}
        @endif
        @if ($inv)
            · {{ __('service::field.bill') }}
            <a class="underline" href="{{ route('sales.invoice.show', ['invoice' => $inv->id]) }}">{{ $inv->document_no }}</a>
            <x-ui.badge :tone="$paid ? 'success' : ($live ? 'pending' : 'danger')">{{ __('service::field.bill_state_is.'.($paid ? 'paid' : ($live ? 'at_counter' : 'cancelled'))) }}</x-ui.badge>
        @endif
    </p>

    @if ($job->status === JobCard::DELIVERED)
        <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('service::field.delivered_on') }} {{ $job->delivered_at?->format('d/m/Y H:i') }}
            @if ($job->collected_by) · {{ __('service::field.collected_by') }}: {{ $job->collected_by }} @endif
            @if (! empty($job->handover_checks)) · <span data-handover-checked="{{ count($job->handover_checks) }}">{{ __('service::field.handover_checked', ['n' => count($job->handover_checks)]) }}</span> @endif
            @if ($job->repair_warranty_to) · {{ __('service::field.repair_warranty_to') }} {{ $job->repair_warranty_to->format('d/m/Y') }}
                · <a class="text-(--color-link) hover:underline" href="{{ route('service.job.warranty.print', ['job' => $job->id]) }}" target="_blank" rel="noopener" data-warranty-print>{{ __('service::field.warranty_card') }}</a>
            @endif</p>
    @endif

    @can('bill', $job)
        @if ($charge && ! $live)
            <form method="POST" action="{{ route('service.job.bill', ['job' => $job->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-3">
                @csrf
                <x-ui.select name="warehouse_id" id="bill_warehouse" :label="__('service::field.warehouse')" :options="$warehouses" placeholder="—" required :selected="app(\App\Modules\Service\Services\JobParts::class)->warehouseFor($job)?->id" />
                <div class="self-end"><x-ui.button type="submit" tone="primary">{{ __('service::field.make_bill') }}</x-ui.button></div>
                <p class="text-xs text-(--color-ink-muted) sm:col-span-3">{{ __('service::field.make_bill_hint') }}</p>
            </form>
        @endif

        {{-- ⭐ S5 — ওয়ারেন্টির কাজ: যন্ত্রাংশ মজুদ থেকে ওয়ারেন্টি খরচে, হাতে দেওয়ার আগে --}}
        @if (app(\App\Modules\Service\Services\JobBilling::class)->partsOnUs($job) && $job->parts_issued_at === null && $job->lines->contains(fn ($l) => $l->kind === \App\Modules\Service\Models\QuoteLine::PART && $l->product_id))
            <form method="POST" action="{{ route('service.job.parts', ['job' => $job->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-3">
                @csrf
                <x-ui.select name="warehouse_id" id="parts_warehouse" :label="__('service::field.warehouse')" :options="$warehouses" placeholder="—" required />
                <div class="self-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.issue_warranty_parts') }}</x-ui.button></div>
                <p class="text-xs text-(--color-ink-muted) sm:col-span-3">{{ __('service::field.issue_warranty_parts_hint') }}</p>
            </form>
        @endif

        @if (! $charge || $paid)
            {{-- ⭐ ফাঁক ১৯৮ — "SMS পাইনি": প্রস্তুত খবর আবার --}}
            @if ($job->status === JobCard::READY)
                @can('update', $job)
                    <form method="POST" action="{{ route('service.job.resend_ready', ['job' => $job->id]) }}" class="mt-3 flex flex-wrap items-center gap-2" data-resend-ready>
                        @csrf
                        <x-ui.button type="submit" tone="secondary" icon="send">{{ __('service::field.resend_ready') }}</x-ui.button>
                        @if ($job->ready_resent_at)
                            <span class="text-xs text-(--color-ink-muted)">{{ __('service::field.ready_resent_at', ['at' => $job->ready_resent_at->format('d/m/Y H:i')]) }}</span>
                        @endif
                        @error('resend')<span class="text-sm text-(--color-danger)">{{ $message }}</span>@enderror
                    </form>
                @endcan
            @endif
            {{-- ⭐ ফাঁক ১০০ — জমার সময়ের ছবি পাশে: দাগ-ফাটল মিলিয়ে তারপর হাতে দেওয়া --}}
            @if (! empty($job->intake_photo_ids))
                <div data-intake-photos class="mt-3">
                    <p class="text-sm font-medium">{{ __('service::field.intake_photos_compare') }}</p>
                    <div class="mt-1 flex flex-wrap gap-2">
                        @foreach (\App\Models\Attachment::query()->whereKey($job->intake_photo_ids)->get() as $photo)
                            <a href="{{ route('attachment.download', $photo) }}" target="_blank" rel="noopener">
                                <img src="{{ route('attachment.download', $photo) }}" alt="{{ __('service::field.intake_photos') }}" loading="lazy"
                                     class="h-24 w-24 rounded-(--radius-field) border border-(--color-border) object-cover">
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
            <form method="POST" action="{{ route('service.job.deliver', ['job' => $job->id]) }}" enctype="multipart/form-data" class="mt-3 grid gap-2 sm:grid-cols-3">
                @csrf
                <x-ui.field name="collected_by" :label="__('service::field.collected_by')" :value="$job->customer_name" />
                <x-ui.field name="note" id="deliver_note" :label="__('service::field.note')" />
                {{-- ⭐ ফাঁক ৩১ — জমার জিনিস ফেরত; সব টিক না পড়লে নোটে কারণ --}}
                @if (! empty($job->accessories))
                    <fieldset class="sm:col-span-3">
                        <legend class="text-sm font-medium">{{ __('service::field.accessories_returned') }}</legend>
                        <div class="mt-1 flex flex-wrap gap-3">
                            @foreach ((array) $job->accessories as $acc)
                                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="accessories_returned[]" value="{{ $acc }}" checked class="size-4"> {{ __('service::field.accessory_is.'.$acc) }}</label>
                            @endforeach
                        </div>
                        <p class="text-xs text-(--color-ink-muted)">{{ __('service::field.accessories_returned_hint') }}</p>
                    </fieldset>
                @endif
                {{-- ⭐ ফাঁক ১৭০ — হাতে দেওয়ার আগে বাধ্যতামূলক যাচাই --}}
                @php($handoverList = \App\Modules\Service\Services\JobBilling::handoverChecklist())
                @if ($handoverList !== [])
                    <fieldset class="sm:col-span-3" data-handover-checks>
                        <legend class="text-sm font-medium">{{ __('service::field.handover_checks') }} <span class="text-(--color-danger)">*</span></legend>
                        <input type="hidden" name="handover_checks_hash" value="{{ \App\Modules\Service\Services\FieldService::checklistHash($handoverList) }}">
                        <div class="mt-1 grid gap-1">
                            @foreach ($handoverList as $i => $item)
                                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="handover_checks[]" value="{{ $i }}" required class="size-4"> {{ $item }}</label>
                            @endforeach
                        </div>
                        @error('handover_checks')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                    </fieldset>
                @endif
                {{-- ⭐ ফাঁক ১৯ — নেওয়ার কোড (গ্রাহকের ফোনে গেছে) --}}
                @if ($job->pickup_code_hash !== null)
                    <x-ui.field name="pickup_code" inputmode="numeric" autocomplete="off" :label="__('service::field.pickup_code')" :hint="__('service::field.pickup_code_hint')" />
                    @can('service.job.assign')
                        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="pickup_override" value="1" class="size-4"> {{ __('service::field.pickup_override') }}</label>
                    @endcan
                @endif
                {{-- ⭐ ফাঁক ১৯৯ — হাতে দেওয়ার মুহূর্তের ছবি --}}
                <div class="sm:col-span-3" data-handover-photos-input>
                    <label for="handover_photos" class="block text-sm font-medium">{{ __('service::field.handover_photos') }}@if ((bool) app(\App\Core\Services\SettingsService::class)->get('service.handover_photo_required', false)) <span class="text-(--color-danger)">*</span>@endif</label>
                    <input id="handover_photos" type="file" name="handover_photos[]" accept="image/jpeg,image/png,image/webp" capture="environment" multiple
                           @required((bool) app(\App\Core\Services\SettingsService::class)->get('service.handover_photo_required', false)) class="mt-1 block w-full text-sm">
                    @error('handover_photos')<p class="mt-1 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
                </div>
                {{-- ⭐ ফাঁক ১০১ — বুঝে পেয়ে গ্রাহকের সই (নাম = যিনি নিলেন) --}}
                <div x-data="signaturePad" class="sm:col-span-3" data-handover-signature>
                    <p class="text-sm font-medium">{{ __('service::field.handover_signature') }}@if ((bool) app(\App\Core\Services\SettingsService::class)->get('service.handover_signature', false)) <span class="text-(--color-danger)">*</span>@endif</p>
                    <canvas x-ref="pad" class="mt-1 h-32 w-full touch-none rounded-(--radius-field) border border-(--color-border) bg-white"
                        aria-label="{{ __('service::field.handover_signature') }}"
                        x-on:pointerdown="down" x-on:pointermove="move" x-on:pointerup="up" x-on:pointerleave="up"></canvas>
                    <input type="hidden" name="handover_signature" x-ref="out">
                    <button type="button" class="mt-1 text-xs font-medium text-(--color-link) hover:underline" x-on:click="clear">{{ __('service::field.signature_clear') }}</button>
                    @error('handover_signature')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                </div>
                <div class="self-end"><x-ui.button type="submit" tone="primary">{{ __('service::field.deliver') }}</x-ui.button></div>
            </form>
        @elseif ($live)
            <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('service::field.pay_at_counter') }}</p>
        @endif
    @endcan
</section>
@endif
