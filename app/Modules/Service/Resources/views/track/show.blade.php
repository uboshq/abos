{{-- ⭐ S5 — গ্রাহকের অবস্থা পাতা ([[TrackController]])। ⛔ পাসকোড, টেকনিশিয়ান, ভেতরের টীকা দেখানো হয় না। --}}
@php
    use App\Modules\Service\Models\JobCard;
    use App\Modules\Service\Models\QuoteLine;

    $steps = [JobCard::RECEIVED, JobCard::DIAGNOSING, JobCard::IN_REPAIR, JobCard::READY, JobCard::DELIVERED];
    $at = match ($job->status) {
        JobCard::AWAITING_CONSENT, JobCard::DIAGNOSING => 1,
        JobCard::AWAITING_PARTS, JobCard::IN_REPAIR, JobCard::QC, JobCard::SENT_TO_BRAND => 2,
        JobCard::READY => 3,
        JobCard::DELIVERED => 4,
        default => 0,
    };
@endphp
<x-auth.plain :title="__('service::field.track_title')" :lead="($company?->name() ?? '').' · '.$job->document_no">
    <x-ui.errors />
    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    <p class="text-sm"><b>{{ $job->deviceName() }}</b></p>
    <p class="mt-1 text-sm">{{ __('service::field.status') }}: <x-ui.badge tone="info">{{ __('service::field.state_is.'.$job->status) }}</x-ui.badge></p>
    {{-- ⭐ ফাঁক ১২৬ — ওয়ারেন্টি কার্ডের QR এখানে আনে: এখনো আছে কিনা --}}
    @if ($job->status === JobCard::DELIVERED && $job->repair_warranty_to)
        <p class="mt-1 text-sm" data-track-warranty="{{ $job->repair_warranty_to->endOfDay()->isPast() ? 'over' : 'on' }}">
            @if ($job->repair_warranty_to->endOfDay()->isPast())
                <x-ui.badge tone="draft">{{ __('service::field.warranty_over_on', ['date' => $job->repair_warranty_to->format('d/m/Y')]) }}</x-ui.badge>
            @else
                <x-ui.badge tone="success">{{ __('service::field.repair_warranty_to') }} {{ $job->repair_warranty_to->format('d/m/Y') }}</x-ui.badge>
            @endif
        </p>
    @endif
    {{-- ⭐ abos-64 — কোন শাখা থেকে নেবেন (কাজ অন্য শাখায় যেতে পারে) --}}
    @if ($job->branch)
        <p class="mt-1 text-sm" data-track-branch>{{ __('service::field.collect_at') }}: <b>{{ $job->branch->name() }}</b>@if ($job->branch->phone) · {{ $job->branch->phone }}@endif</p>
    @endif
    @if ($job->promised_on && $job->isOpen())
        <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('service::field.promised_on') }}: {{ $job->promised_on->format('d/m/Y') }}</p>
    @endif

    @if ($job->status !== JobCard::CANCELLED)
        <ol class="mt-4 grid gap-1 text-sm" aria-label="{{ __('service::field.track_steps') }}">
            @foreach ($steps as $i => $s)
                <li class="flex items-center gap-2 {{ $i <= $at ? 'font-semibold' : 'text-(--color-ink-muted)' }}">
                    <span aria-hidden="true">{{ $i < $at ? '✓' : ($i === $at ? '●' : '○') }}</span>{{ __('service::field.state_is.'.$s) }}
                </li>
            @endforeach
        </ol>
    @endif

    {{-- ⭐ ফাঁক ১১৮ — বেঞ্চের অগ্রগতি, কর্মী যা দেখাতে বেছেছেন (কে লিখলেন নয়) --}}
    @if ($job->updates->isNotEmpty())
        <section data-track-progress class="mt-4">
            <h2 class="mb-1 text-sm font-semibold">{{ __('service::field.track_progress') }}</h2>
            <ul class="ui-list text-sm">
                @foreach ($job->updates as $u)
                    <li>{{ $u->created_at?->format('d/m/Y H:i') }} · {{ $u->note }}
                        @if (! empty($u->photo_ids))
                            <span class="mt-1 flex flex-wrap gap-2">
                                @foreach ($u->photo_ids as $pid)
                                    <a href="{{ route('service.track.photo', ['code' => $job->public_id, 'photo' => $pid]) }}" target="_blank" rel="noopener">
                                        <img src="{{ route('service.track.photo', ['code' => $job->public_id, 'photo' => $pid]) }}" alt="{{ __('service::field.track_progress') }}" loading="lazy"
                                             class="h-20 w-20 rounded-(--radius-field) border border-(--color-border) object-cover">
                                    </a>
                                @endforeach
                            </span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ⭐ সার্ভিসের ফাঁক ১২ — কবে কোন ধাপে গেল, আর কর্মী যে টীকা গ্রাহককে দেখাতে বেছেছেন। ⛔ কে করলেন বা ভেতরের টীকা নয় --}}
    @if ($job->events->isNotEmpty())
        <section data-track-history class="mt-4">
            <h2 class="mb-1 text-sm font-semibold">{{ __('service::field.track_history') }}</h2>
            <ul class="ui-list text-sm">
                @foreach ($job->events->reverse() as $event)
                    <li>{{ $event->happened_at?->format('d/m/Y H:i') }} · {{ __('service::field.state_is.'.$event->to_state) }}
                        @if ($event->for_customer && $event->note)<span class="block text-(--color-ink-muted)">{{ $event->note }}</span>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($job->status === JobCard::AWAITING_CONSENT)
        <section class="mt-4 rounded-(--radius-field) border border-(--color-border) p-3">
            <h2 class="font-semibold">{{ __('service::field.track_quote') }}</h2>
            @if ($job->diagnosis)<p class="mt-1 text-sm">{{ $job->diagnosis }}</p>@endif
            <ul class="mt-2 text-sm">
                @foreach ($job->lines as $l)
                    <li class="flex justify-between gap-2"><span>{{ $l->description }}@if ($l->customer_supplied) ({{ __('service::field.own_part_note') }})@elseif ($l->kind === QuoteLine::PART) ({{ __('service::field.part') }})@endif @if ($l->option_no) · <b>{{ __('service::field.option_n', ['n' => $l->option_no]) }}</b>@endif</span>
                        <span class="tabular-nums">{{ \App\Core\Support\Money::format((string) $l->amount) }}</span></li>
                @endforeach
            </ul>
            <p class="mt-2 flex justify-between text-sm font-semibold"><span>{{ __('service::field.quote_total') }}</span><span class="tabular-nums">৳{{ \App\Core\Support\Money::format((string) $job->quote_total) }}</span></p>
            @if ($validUntil = app(\App\Modules\Service\Services\JobWorkflow::class)->quoteValidUntil($job))
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.quote_valid_until', ['date' => $validUntil->format('d/m/Y')]) }}</p>
            @endif
            @if (! empty($job->risk_kinds))
                <div data-risk-waiver class="mt-3 rounded-(--radius-field) border border-(--color-border) p-2 text-sm">
                    <p class="font-medium">{{ __('service::field.risk_waiver') }}</p>
                    <ul class="mt-1 list-disc ps-5">
                        @foreach ($job->risk_kinds as $r)<li>{{ __('service::field.risk_text.'.$r) }}</li>@endforeach
                    </ul>
                </div>
            @endif
            <form method="POST" action="{{ route('service.track.consent', ['code' => $job->public_id]) }}" x-data="signaturePad" class="mt-3 grid grid-cols-2 gap-2">
                @csrf
                @if (($trackOptions = \App\Modules\Service\Services\JobWorkflow::options($job)) !== [])
                    {{-- ⭐ ফাঁক ৬২ — গ্রাহক একটা বিকল্প বাছেন --}}
                    <fieldset class="col-span-2" data-track-options>
                        <legend class="text-sm font-medium">{{ __('service::field.option_pick') }}</legend>
                        @foreach ($trackOptions as $n => $t)
                            <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                                <input type="radio" name="option" value="{{ $n }}" class="size-4" @checked((int) old('option') === $n)>
                                {{ __('service::field.option_n', ['n' => $n]) }} — <b class="tabular-nums">৳{{ \App\Core\Support\Money::format((string) $t) }}</b>
                            </label>
                        @endforeach
                        @error('option')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                    </fieldset>
                @endif
                <div class="col-span-2">
                    <x-ui.field name="signer_name" id="track_signer" :label="__('service::field.signer_name')" :value="old('signer_name', $job->customer_name)" />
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
                <x-ui.button type="submit" name="answer" value="yes" tone="primary">{{ __('service::field.answer_yes') }}</x-ui.button>
                <x-ui.button type="submit" name="answer" value="no" tone="secondary">{{ __('service::field.answer_no') }}</x-ui.button>
            </form>
        </section>
    @endif

    @if ($job->status === JobCard::READY && bccomp((string) $billTotal, '0', 4) > 0)
        <p class="mt-4 text-sm">{{ __('service::field.bill_total') }}: <b class="tabular-nums">৳{{ \App\Core\Support\Money::format((string) $billTotal) }}</b></p>
    @endif

    {{-- ⭐ ফাঁক ১৪৫ — প্রস্তুত: কখন নিতে আসবেন --}}
    @if ($job->status === JobCard::READY && app(\App\Modules\Service\Services\PickupSlots::class)->enabled())
        <section data-pickup class="mt-4">
            @if ($job->pickup_slot_at)
                <p class="text-sm" data-pickup-chosen>{{ __('service::field.pickup_chosen', ['at' => $job->pickup_slot_at->format('d/m/Y H:i')]) }}</p>
            @endif
            @php($slots = app(\App\Modules\Service\Services\PickupSlots::class)->offered($job))
            @if ($slots->isNotEmpty())
                <form method="POST" action="{{ route('service.track.pickup', ['code' => $job->public_id]) }}" class="mt-2 flex flex-wrap items-end gap-2">
                    @csrf
                    <x-ui.select name="slot" :label="__('service::field.pickup_pick')" required
                                 :options="$slots->mapWithKeys(fn ($s) => [$s->format('Y-m-d H:i') => $s->format('d/m H:i')])->all()" />
                    <x-ui.button type="submit" tone="primary">{{ __('service::field.pickup_save') }}</x-ui.button>
                </form>
            @endif
        </section>
    @endif

    @if ($job->status === JobCard::DELIVERED)
        @if ($job->csat_at === null)
            <form method="POST" action="{{ route('service.track.rate', ['code' => $job->public_id]) }}" class="mt-4 grid gap-2">
                @csrf
                <fieldset>
                    <legend class="text-sm font-semibold">{{ __('service::field.track_rate') }}</legend>
                    <div class="mt-1 flex gap-3">
                        @foreach (range(1, 5) as $n)
                            <label class="flex min-h-(--spacing-touch) items-center gap-1 text-sm"><input type="radio" name="score" value="{{ $n }}" required> {{ $n }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <x-ui.field name="note" :label="__('service::field.track_rate_note')" />
                <x-ui.button type="submit" tone="primary">{{ __('service::field.track_rate_send') }}</x-ui.button>
            </form>
        @else
            <p class="mt-4 text-sm text-(--color-ink-muted)">{{ __('service::field.track_rated', ['score' => $job->csat_score]) }}</p>
            {{-- ⭐ ফাঁক ৪৭ — রিভিউর লিংক --}}
            @if ($reviewUrl = app(\App\Modules\Service\Services\ReviewAsk::class)->linkFor($job))
                <a href="{{ $reviewUrl }}" target="_blank" rel="noopener" data-track-review class="mt-2 inline-flex min-h-(--spacing-touch) items-center font-medium text-(--color-link) hover:underline">{{ __('service::field.track_review') }}</a>
            @endif
        @endif
    @endif
</x-auth.plain>
