{{-- ⭐ S6 ধাপ ৩ — একটা সাইট-ভিজিট, ফোনের মাপে ([[FieldVisitController::show()]]): ফোন, মানচিত্র, পথে/পৌঁছেছি, সই নিয়ে শেষ --}}
@php
    use App\Modules\Service\Models\FieldVisit;
    use App\Modules\Service\Models\JobCard;
    use App\Modules\Service\Services\FieldService;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $area = 'mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $job = $visit->job;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.site_visits') }} · {{ $visit->scheduled_at->format('d/m H:i') }}</x-slot:title>
    <x-ui.errors />

    <div class="mx-auto grid max-w-xl gap-4">
        <section data-boxed class="{{ $box }}">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-semibold">{{ $visit->scheduled_at->format('d/m/Y H:i') }} · {{ $visit->duration_minutes }} {{ __('service::field.visit_minutes') }}</h2>
                <x-ui.badge :tone="$visit->state === FieldVisit::DONE ? 'success' : ($visit->isOpen() ? 'pending' : 'danger')">{{ __('service::field.field_state_is.'.$visit->state) }}</x-ui.badge>
            </div>
            <dl class="mt-2 grid gap-1 text-sm">
                @if ($job)
                    <div><dt class="inline text-(--color-ink-muted)">{{ __('service::doc.job') }}:</dt>
                        <dd class="inline"><a class="text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $job->id]) }}">{{ $job->document_no }}</a>
                            · {{ $job->customer_name }}</dd></div>
                @endif
                <div><dt class="inline text-(--color-ink-muted)">{{ __('service::field.address') }}:</dt> <dd class="inline">{{ $visit->address }}</dd></div>
                {{-- ⭐ ফাঁক ৩২৭ — জায়গায় ঢোকার কথা --}}
                @if ($visit->job?->equipment?->access_note)
                    <div data-visit-access><dt class="inline text-(--color-ink-muted)">{{ __('service::field.equipment_access_note') }}:</dt> <dd class="inline">{{ $visit->job->equipment->access_note }}</dd></div>
                @endif
                <div><dt class="inline text-(--color-ink-muted)">{{ __('service::field.technician') }}:</dt> <dd class="inline">{{ $visit->technician?->name() }}</dd></div>
                @if ($visit->helper)
                    <div data-visit-helper><dt class="inline text-(--color-ink-muted)">{{ __('service::field.visit_helper') }}:</dt> <dd class="inline">{{ $visit->helper->name() }}</dd></div>
                @endif
                @if ($visit->purpose)
                    <div><dt class="inline text-(--color-ink-muted)">{{ __('service::field.visit_purpose') }}:</dt> <dd class="inline">{{ $visit->purpose }}</dd></div>
                @endif
                @if ($visit->arrived_at)
                    <div><dt class="inline text-(--color-ink-muted)">{{ __('service::field.arrived_at') }}:</dt> <dd class="inline">{{ $visit->arrived_at->format('d/m H:i') }}</dd></div>
                @endif
                @if (! empty($visit->safety))
                    <div data-visit-safety-done><dt class="inline text-(--color-ink-muted)">{{ __('service::field.visit_safety') }}:</dt> <dd class="inline"><x-ui.badge tone="success">{{ __('service::field.visit_safety_done', ['n' => count($visit->safety)]) }}</x-ui.badge></dd></div>
                @endif
                @if ($visit->hazard_note)
                    <div data-visit-hazard><dt class="inline text-(--color-ink-muted)">{{ __('service::field.visit_hazard_note') }}:</dt> <dd class="inline"><x-ui.badge tone="danger">{{ $visit->hazard_note }}</x-ui.badge></dd></div>
                @endif
            </dl>
            <div class="mt-3 flex flex-wrap gap-2">
                @if ($visit->contact_phone)
                    <a class="inline-flex min-h-(--spacing-touch) items-center rounded-(--radius-field) border border-(--color-border) px-3 text-sm font-medium" href="tel:{{ preg_replace('/[^0-9+]/', '', $visit->contact_phone) }}">{{ __('service::field.call') }} {{ $visit->contact_phone }}</a>
                @endif
                <a class="inline-flex min-h-(--spacing-touch) items-center rounded-(--radius-field) border border-(--color-border) px-3 text-sm font-medium" href="{{ $visit->mapUrl() }}" target="_blank" rel="noopener noreferrer">{{ __('service::field.map') }}</a>
            </div>
        </section>

        @can('work', $visit)
            @if ($visit->state === FieldVisit::PLANNED)
                <form method="POST" action="{{ route('service.field.start', ['visit' => $visit->id]) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    {{-- ⭐ ফাঁক ২৫৮ — কত মিনিটে পৌঁছাবেন (চালু থাকলে গ্রাহককে SMS) --}}
                    <div class="w-36"><x-ui.field name="eta_minutes" type="number" min="5" max="240" :label="__('service::field.eta_minutes')" /></div>
                    <x-ui.button type="submit" tone="primary">{{ __('service::field.visit_start') }}</x-ui.button>
                </form>
            @endif
            @if (in_array($visit->state, [FieldVisit::PLANNED, FieldVisit::ON_THE_WAY], true))
                <form method="POST" action="{{ route('service.field.arrive', ['visit' => $visit->id]) }}" x-data="sharePlace" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <input type="hidden" name="lat" x-ref="lat">
                    <input type="hidden" name="lng" x-ref="lng">
                    {{-- ⭐ ফাঁক ৩২৮ — কাজের আগে নিরাপত্তা যাচাই --}}
                    @if ($safetyList !== [])
                        <fieldset class="w-full {{ $box }} grid gap-1 text-sm" data-visit-safety>
                            <legend class="font-medium">{{ __('service::field.visit_safety') }}</legend>
                            @foreach ($safetyList as $i => $item)
                                <label class="flex min-h-(--spacing-touch) items-center gap-2"><input type="checkbox" name="safety[{{ $i }}]" value="1" class="size-4" @checked(old('safety.'.$i) === '1') required> {{ $item }}</label>
                                @error('safety.'.$i)<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                            @endforeach
                            <x-ui.field name="hazard_note" :label="__('service::field.visit_hazard_note')" :value="old('hazard_note')" />
                        </fieldset>
                    @endif
                    <x-ui.button type="button" tone="secondary" x-on:click="locate()" x-bind:disabled="asking">{{ __('service::field.visit_share_place') }}</x-ui.button>
                    <x-ui.button type="submit" tone="primary">{{ __('service::field.visit_arrive') }}</x-ui.button>
                </form>
            @endif
            @if ($visit->state === FieldVisit::ARRIVED)
                {{-- ⭐ ফাঁক ৬৮ — আগে/পরের ছবি (কাজের কাগজে যায়) --}}
                <section data-visit-photos class="{{ $box }} grid gap-2 sm:grid-cols-2">
                    @foreach (['before', 'after'] as $when)
                        <form method="POST" action="{{ route('service.field.photo', ['visit' => $visit->id]) }}" enctype="multipart/form-data" class="grid gap-1">
                            @csrf
                            <input type="hidden" name="when" value="{{ $when }}">
                            <label class="text-sm font-medium" for="visit-photo-{{ $when }}">{{ __('service::field.photo_'.$when) }} ({{ $photos[$when] }})</label>
                            <input id="visit-photo-{{ $when }}" type="file" name="photo" accept="image/*" capture="environment" required class="text-sm">
                            <div><x-ui.button type="submit" tone="secondary">{{ __('service::field.take_photo') }}</x-ui.button></div>
                        </form>
                    @endforeach
                    @error('photo')<p class="text-xs text-(--color-danger) sm:col-span-2">{{ $message }}</p>@enderror
                </section>
                <form method="POST" action="{{ route('service.field.finish', ['visit' => $visit->id]) }}" x-data="signaturePad" class="{{ $box }} grid gap-3">
                    @csrf
                    <input type="hidden" name="checklist_hash" value="{{ FieldService::checklistHash($checklist) }}">
                    @error('checks')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                    @if ($checklist !== [])
                        {{-- ⭐ ফাঁক ৬৮ — চেকলিস্ট: প্রতিটার ফল লাগবে --}}
                        <fieldset data-visit-checklist class="grid gap-1">
                            <legend class="text-sm font-medium">{{ __('service::field.visit_checklist') }}</legend>
                            @foreach ($checklist as $i => $item)
                                <div class="flex flex-wrap items-center gap-3 text-sm">
                                    <span class="grow">{{ $item }}</span>
                                    @foreach (JobCard::CHECK_RESULTS as $r)
                                        <label class="flex min-h-(--spacing-touch) items-center gap-1"><input type="radio" name="checks[{{ $i }}]" value="{{ $r }}" class="size-4" @checked(old('checks.'.$i) === $r)> {{ __('service::field.result_is.'.$r) }}</label>
                                    @endforeach
                                </div>
                                @error('checks.'.$i)<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                            @endforeach
                        </fieldset>
                    @endif
                    <div>
                        <label for="work_done" class="text-sm font-medium">{{ __('service::field.work_done') }}</label>
                        <textarea id="work_done" name="work_done" rows="3" required class="{{ $area }}">{{ old('work_done') }}</textarea>
                    </div>
                    <x-ui.field name="signer_name" :label="__('service::field.signer_name')" :value="old('signer_name', $job?->customer_name)" required />
                    {{-- ⭐ ফাঁক ৩৪৪ — গ্রাহকের রেটিং (ঐচ্ছিক) --}}
                    <fieldset data-visit-rating-form>
                        <legend class="text-sm font-medium">{{ __('service::field.visit_rating') }}</legend>
                        <div class="flex flex-wrap gap-3">
                            @foreach (range(1, 5) as $r)
                                <label class="flex min-h-(--spacing-touch) items-center gap-1 text-sm"><input type="radio" name="visit_rating" value="{{ $r }}" class="size-4" @checked((string) old('visit_rating') === (string) $r)> {{ $r }}</label>
                            @endforeach
                        </div>
                        <x-ui.field name="visit_comment" :label="__('service::field.visit_comment')" :value="old('visit_comment')" />
                    </fieldset>
                    <div>
                        <p class="text-sm font-medium">{{ __('service::field.signature') }}</p>
                        <p class="text-xs text-(--color-ink-muted)">{{ __('service::field.signature_hint') }}</p>
                        <canvas x-ref="pad" class="mt-1 h-44 w-full touch-none rounded-(--radius-field) border border-(--color-border) bg-white"
                            aria-label="{{ __('service::field.signature') }}"
                            x-on:pointerdown="down" x-on:pointermove="move" x-on:pointerup="up" x-on:pointerleave="up"></canvas>
                        <input type="hidden" name="signature" x-ref="out">
                        <button type="button" class="mt-1 text-xs font-medium text-(--color-link) hover:underline" x-on:click="clear()">{{ __('service::field.signature_clear') }}</button>
                        @error('signature')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
                    </div>
                    <div><x-ui.button type="submit" tone="primary">{{ __('service::field.visit_finish') }}</x-ui.button></div>
                </form>
            @endif
            <form method="POST" action="{{ route('service.field.fail', ['visit' => $visit->id]) }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.select name="fail_code" id="fail_code" :label="__('service::field.fail_code')" :options="collect(FieldVisit::FAIL_CODES)->mapWithKeys(fn ($c) => [$c => __('service::field.fail_code_is.'.$c)])->all()" placeholder="—" />
                <div class="grow"><x-ui.field name="fail_reason" id="fail_reason" :label="__('service::field.fail_reason')" required /></div>
                <label class="flex flex-col gap-1 text-sm" data-proof-photo><span class="font-medium">{{ __('service::field.proof_photo') }}</span><x-ui.file-input id="proof_photo" name="proof_photo" accept="image/*" /></label>{{-- ⭐ ফাঁক ৩৫০ --}}
                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="customer_fault" value="1" class="size-4"> {{ __('service::field.customer_fault') }}</label>
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.visit_fail') }}</x-ui.button>
            </form>
        @endcan
        @can('cancel', $visit)
            <form method="POST" action="{{ route('service.field.cancel', ['visit' => $visit->id]) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <x-ui.select name="fail_code" id="cancel_code" :label="__('service::field.fail_code')" :options="collect(FieldVisit::FAIL_CODES)->mapWithKeys(fn ($c) => [$c => __('service::field.fail_code_is.'.$c)])->all()" placeholder="—" />
                <div class="grow"><x-ui.field name="fail_reason" id="cancel_reason" :label="__('service::field.fail_reason')" required /></div>
                <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="customer_fault" id="cancel_customer_fault" value="1" class="size-4"> {{ __('service::field.customer_fault') }}</label>
                <x-ui.button type="submit" tone="danger">{{ __('service::field.visit_cancel') }}</x-ui.button>
            </form>
        @endcan

        @if ($collect)
            {{-- ⭐ ফাঁক ৭৭ — বাসাতেই বিল আর টাকা; নগদ নিজের বাক্সে, বাকিগুলো পদ্ধতির খাতে --}}
            <form method="POST" action="{{ route('service.field.collect', ['visit' => $visit->id]) }}" class="{{ $box }} grid gap-3 sm:grid-cols-2" data-collect-at-visit>
                @csrf
                <p class="sm:col-span-2 font-semibold">{{ __('service::field.collect_at_visit') }} — ৳{{ \App\Core\Support\Money::format($collect['due']) }}</p>
                <x-ui.select name="warehouse_id" id="collect_warehouse" :label="__('service::field.warehouse')" :options="$collect['warehouses']" placeholder="—" required :selected="$collect['warehouse']" />
                <x-ui.field name="paid" id="collect_paid" :label="__('service::field.collect_paid')" :value="\App\Core\Support\Money::format($collect['due'])" inputmode="decimal" required />
                <x-ui.select name="payment_method_id" id="collect_method" :label="__('service::field.collect_method')" :options="$collect['methods']" :placeholder="__('service::field.collect_cash')" />
                <x-ui.field name="reference" id="collect_reference" :label="__('service::field.collect_reference')" />
                <p class="sm:col-span-2 text-sm text-(--color-ink-muted)">{{ __('service::field.collect_hint') }}</p>
                <div><x-ui.button type="submit" tone="primary">{{ __('service::field.collect_submit') }}</x-ui.button></div>
            </form>
        @endif

        {{-- ⭐ ফাঁক ২৬৯ — পৌঁছানোর সময়ের ফালি --}}
        @if ($visit->arrivalWindow())
            <p class="text-sm" data-visit-window>{{ __('service::field.arrival_window', ['w' => $visit->arrivalWindow()]) }}</p>
        @endif
        {{-- ⭐ ফাঁক ২৩২ — আগের ভিজিট / পরের ভিজিট আর আবার যাওয়ার ফর্ম --}}
        @if ($visit->revisitOf)
            <p class="text-sm" data-revisit-of>{{ __('service::field.revisit_of') }}: <a class="text-(--color-link) underline" href="{{ route('service.field.show', ['visit' => $visit->revisit_of_id]) }}">{{ $visit->revisitOf->scheduled_at?->format('d/m/Y H:i') }}</a></p>
        @endif
        @foreach ($visit->revisits as $rv)
            <p class="text-sm" data-revisit>{{ __('service::field.revisit_booked_for') }}: <a class="text-(--color-link) underline" href="{{ route('service.field.show', ['visit' => $rv->id]) }}">{{ $rv->scheduled_at?->format('d/m/Y H:i') }}</a></p>
        @endforeach
        {{-- ⭐ ফাঁক ৩০৬ — অন্য সময়ে সরানো --}}
        @if ($visit->reschedule_count > 0)
            <p class="text-sm" data-visit-moved>{{ __('service::field.visit_moved_times', ['n' => $visit->reschedule_count, 'why' => $visit->reschedule_reason]) }}</p>
        @endif
        @if ($visit->state === FieldVisit::PLANNED)
            @can('create', FieldVisit::class)
                <form method="POST" action="{{ route('service.field.reschedule', ['visit' => $visit->id]) }}" data-reschedule-form class="{{ $box }} flex flex-wrap items-end gap-2 text-sm">
                    @csrf
                    <x-ui.field name="scheduled_at" :id="'resched-at'" type="datetime-local" :label="__('service::field.visit_move_when')" required />
                    <x-ui.field name="reschedule_reason" :label="__('service::field.visit_move_why')" required />
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.visit_move') }}</x-ui.button>
                </form>
            @endcan
        @endif
        @if (in_array($visit->state, [FieldVisit::DONE, FieldVisit::FAILED], true) && $visit->job?->isOpen())
            @can('create', FieldVisit::class)
                <form method="POST" action="{{ route('service.field.revisit', ['visit' => $visit->id]) }}" data-revisit-form class="{{ $box }} flex flex-wrap items-end gap-2 text-sm">
                    @csrf
                    <x-ui.field name="scheduled_at" type="datetime-local" :label="__('service::field.revisit_when')" required />
                    <x-ui.field name="reason" :label="__('service::field.revisit_reason')" required />
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.revisit_book') }}</x-ui.button>
                </form>
            @endcan
        @endif

        {{-- ⭐ ফাঁক ৩৫৮ — অফিসের টীকা: টেকনিশিয়ান দেখেন, ব্যবস্থাপক লেখেন; গ্রাহকের রিপোর্টে নয় --}}
        @if ($visit->internal_note)
            <section data-boxed data-internal-note class="{{ $box }} text-sm"><span class="text-(--color-ink-muted)">{{ __('service::field.internal_note') }}:</span> {{ $visit->internal_note }}</section>
        @endif
        @can('service.field.manage')
            <form method="POST" action="{{ route('service.field.internal_note', ['visit' => $visit->id]) }}" data-internal-note-form class="print-hide {{ $box }} flex flex-wrap items-end gap-2 text-sm">
                @csrf
                <div class="grow"><x-ui.field name="internal_note" :label="__('service::field.internal_note')" :hint="__('service::field.internal_note_hint')" :value="$visit->internal_note" /></div>
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.internal_note_save') }}</x-ui.button>
            </form>
        @endcan

        {{-- ⭐ ফাঁক ৩৫৩ — টেকনিশিয়ানের পরামর্শ --}}
        @if (in_array($visit->state, [FieldVisit::ARRIVED, FieldVisit::DONE], true))
            <section data-boxed data-recommendations class="{{ $box }} text-sm">
                <h2 class="font-semibold">{{ __('service::field.recommendations') }}</h2>
                @if ($recommendations->isNotEmpty())
                    <table class="ui-list mt-2 w-full">
                        <tbody>
                            @foreach ($recommendations as $rec)
                                <tr class="border-t border-(--color-border)" data-recommendation="{{ $rec->id }}">
                                    <td>{{ $rec->work }}</td>
                                    <td class="text-end">{{ $rec->est_amount === null ? '—' : \App\Core\Support\Money::format((string) $rec->est_amount) }}</td>
                                    <td><x-ui.badge tone="pending">{{ __('service::field.rec_urgency_is.'.$rec->urgency) }}</x-ui.badge></td>
                                    <td><x-ui.badge :tone="$rec->state === 'won' ? 'success' : ($rec->state === 'declined' ? 'draft' : 'info')">{{ __('service::field.rec_state_is.'.$rec->state) }}</x-ui.badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
                @can('collect', $visit)
                    <form method="POST" action="{{ route('service.field.recommend', ['visit' => $visit->id]) }}" data-recommend-form class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <div class="grow"><x-ui.field name="rec_work" :label="__('service::field.rec_work')" required /></div>
                        <div class="w-36"><x-ui.field name="rec_amount" inputmode="decimal" :label="__('service::field.rec_amount')" /></div>
                        <x-ui.select name="rec_urgency" :label="__('service::field.rec_urgency')" :selected="'soon'" :options="collect(\App\Modules\Service\Models\VisitRecommendation::URGENCY)->mapWithKeys(fn ($u) => [$u => __('service::field.rec_urgency_is.'.$u)])->all()" />
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.rec_add') }}</x-ui.button>
                    </form>
                @endcan
            </section>
        @endif

        @if ($visit->state === FieldVisit::DONE)
            <section data-boxed class="{{ $box }} text-sm">
                {{-- ⭐ ফাঁক ৩২৬ --}}
                <div class="mb-2"><x-ui.button tone="secondary" icon="printer" :href="route('service.field.report', ['visit' => $visit->id])" data-visit-report>{{ __('service::field.visit_report') }}</x-ui.button></div>
                <p><span class="text-(--color-ink-muted)">{{ __('service::field.work_done') }}:</span> {{ $visit->work_done }}</p>
                <p class="mt-1"><span class="text-(--color-ink-muted)">{{ __('service::field.finished_at') }}:</span> {{ $visit->finished_at?->format('d/m/Y H:i') }}</p>
                <p class="mt-1"><span class="text-(--color-ink-muted)">{{ __('service::field.signer_name') }}:</span> {{ $visit->signer_name }}</p>
                @if ($visit->visit_rating)
                    <p class="mt-1" data-visit-rating><span class="text-(--color-ink-muted)">{{ __('service::field.visit_rating') }}:</span>
                        <x-ui.badge :tone="$visit->visit_rating >= 4 ? 'success' : ($visit->visit_rating <= 2 ? 'danger' : 'pending')">{{ $visit->visit_rating }}/5</x-ui.badge> {{ $visit->visit_comment }}</p>
                @endif
                @if (! empty($visit->checks))
                    <ul class="mt-2" data-visit-checks>
                        @foreach ($visit->checks as $c)
                            <li>{{ $c['item'] ?? '' }} — <x-ui.badge :tone="($c['result'] ?? '') === 'ok' ? 'success' : (($c['result'] ?? '') === 'fault' ? 'danger' : 'draft')">{{ __('service::field.result_is.'.($c['result'] ?? 'untested')) }}</x-ui.badge></li>
                        @endforeach
                    </ul>
                @endif
                {{-- ⭐ ফাঁক ২৩১ — যাওয়া-আসা --}}
                <p class="mt-1" data-visit-travel><span class="text-(--color-ink-muted)">{{ __('service::field.travel') }}:</span>
                    {{ $visit->travel_minutes === null ? '—' : __('service::field.travel_is', ['m' => $visit->travel_minutes, 'km' => $visit->travel_km ?? '—']) }}
                    @if ($visit->trip_expense !== null) <span data-visit-trip-expense>· {{ __('service::field.trip_expense') }} {{ \App\Core\Support\Money::format((string) $visit->trip_expense) }} ({{ $visit->trip_expense_note }})</span> @endif</p>
                @can('collect', $visit)
                    <form method="POST" action="{{ route('service.field.travel', ['visit' => $visit->id]) }}" data-travel-form class="mt-2 flex flex-wrap items-end gap-2">
                        @csrf
                        <x-ui.field name="travel_minutes" type="number" min="0" max="1440" :label="__('service::field.travel_minutes')" :value="$visit->travel_minutes" required />
                        <x-ui.field name="travel_km" inputmode="decimal" :label="__('service::field.travel_km')" :value="$visit->travel_km" />
                        <x-ui.field name="trip_expense" inputmode="decimal" :label="__('service::field.trip_expense')" :value="$visit->trip_expense === null ? null : bcadd((string) $visit->trip_expense, '0', 2)" />
                        <x-ui.field name="trip_expense_note" :label="__('service::field.trip_expense_note')" :value="$visit->trip_expense_note" />
                        <x-ui.button type="submit" tone="secondary">{{ __('service::field.travel_save') }}</x-ui.button>
                    </form>
                @endcan
                <p class="mt-1"><span class="text-(--color-ink-muted)">{{ __('service::field.visit_photos') }}:</span> {{ $photos['before'] }} / {{ $photos['after'] }}</p>
                @if ($signature)
                    <img src="{{ $signature }}" alt="{{ __('service::field.signature') }}" class="mt-2 h-32 rounded-(--radius-field) border border-(--color-border) bg-white">
                @endif
            </section>
        @elseif ($visit->fail_reason)
            <p class="text-sm"><span class="text-(--color-ink-muted)">{{ __('service::field.fail_reason') }}:</span> @if ($visit->fail_code)<x-ui.badge tone="pending">{{ __('service::field.fail_code_is.'.$visit->fail_code) }}</x-ui.badge>@endif {{ $visit->fail_reason }}</p>
            @if ($visit->penalty_reason)
                <p class="text-sm" data-visit-penalty>{{ __('service::field.penalty_line.'.$visit->penalty_reason, ['date' => $visit->scheduled_at->format('d/m/Y H:i')]) }} — ৳{{ \App\Core\Support\Money::format((string) $visit->penalty) }}</p>
            @endif
        @endif
    </div>
</x-layouts.app>
