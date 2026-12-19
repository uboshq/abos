{{-- ⭐ সার্ভিসের ফাঁক ১৫ — দলে জমা যন্ত্রগুলো একসাথে ([[BatchIntakeController::show()]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.batch_show', ['ref' => $ref]) }}</x-slot:title>

    <x-ui.page-header :more="\App\Modules\Service\Support\ServiceRowMenu::more((string) $ref)" :title="__('service::field.batch_show', ['ref' => $ref])" />
    <x-ui.errors />

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2.5 text-sm text-(--color-badge-danger-ink)">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('service.batch.handover', ['ref' => $ref]) }}" data-batch-handover>
    @csrf
    <section data-batch-jobs class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="mb-2 text-sm">{{ $jobs->first()->customer_name }} · {{ $jobs->first()->customer_phone }} · {{ $jobs->count() }}</p>
        <ul class="ui-list text-sm">
            @foreach ($jobs as $job)
                <li data-batch-job="{{ $job->id }}" class="flex flex-wrap items-center gap-2">
                    {{-- ⭐ ফাঁক ৪০ — প্রস্তুতগুলো একসাথে হাতে দেওয়ার টিক --}}
                    @if ($job->status === \App\Modules\Service\Models\JobCard::READY)
                        <input type="checkbox" name="jobs[]" value="{{ $job->id }}" class="size-4" checked aria-label="{{ $job->document_no }}">
                    @endif
                    <a class="font-semibold text-(--color-link) underline" href="{{ route('service.job.show', ['job' => $job->id]) }}">{{ $job->document_no }}</a>
                    <span>{{ $job->deviceName() }}</span>
                    <x-ui.badge tone="info">{{ __('service::field.state_is.'.$job->status) }}</x-ui.badge>
                    <a class="text-(--color-link) underline" href="{{ route('service.job.slip', ['job' => $job->id]) }}" target="_blank">{{ __('service::field.print_slip') }}</a>
                    <a class="text-(--color-link) underline" href="{{ route('service.job.tag', ['job' => $job->id]) }}" target="_blank">{{ __('service::field.print_tag') }}</a>
                    {{-- ⭐ abos-64 — সাথের জিনিস ফেরতের টিক --}}
                    @if ($job->status === \App\Modules\Service\Models\JobCard::READY)
                        @foreach ((array) ($job->accessories ?? []) as $acc)
                            <label class="flex items-center gap-1" data-batch-returned="{{ $job->id }}"><input type="checkbox" name="returned[{{ $job->id }}][]" value="{{ $acc }}" class="size-4" checked> {{ __('service::field.accessory_is.'.$acc) }}</label>
                        @endforeach
                        @if ((array) ($job->accessories ?? []) !== [])
                            <x-ui.field cell name="notes[{{ $job->id }}]" :id="'batch-note-'.$job->id" maxlength="300" :placeholder="__('service::field.batch_card_note')"
                                        :label="$job->document_no.' '.__('service::field.batch_card_note')" class="min-w-40" data-batch-note="{{ $job->id }}" />
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    @if ($jobs->contains(fn ($j) => $j->status === \App\Modules\Service\Models\JobCard::READY))
        <section class="mt-4 flex flex-wrap items-end gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="min-w-48"><x-ui.field name="collected_by" :label="__('service::field.collected_by')" /></div>
            <div class="min-w-48 flex-1"><x-ui.field name="note" :label="__('service::field.batch_handover_note')" /></div>
            <x-ui.button type="submit" tone="primary">{{ __('service::field.batch_handover') }}</x-ui.button>
            {{-- ⭐ ফাঁক ১৭০ (abos-64) — হাতে দেওয়ার আগে বাধ্যতামূলক যাচাই, দলের জন্য একবার --}}
            @php($handoverList = \App\Modules\Service\Services\JobBilling::handoverChecklist())
            @if ($handoverList !== [])
                <fieldset class="w-full" data-handover-checks>
                    <legend class="text-sm font-medium">{{ __('service::field.handover_checks') }} <span class="text-(--color-danger)">*</span></legend>
                    <input type="hidden" name="handover_checks_hash" value="{{ \App\Modules\Service\Services\FieldService::checklistHash($handoverList) }}">
                    <div class="mt-1 grid gap-1">
                        @foreach ($handoverList as $i => $item)
                            <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm"><input type="checkbox" name="handover_checks[]" value="{{ $i }}" required class="size-4"> {{ $item }}</label>
                        @endforeach
                    </div>
                </fieldset>
            @endif
            {{-- ⭐ ফাঁক ১০১ (abos-64) — দলের জন্য একটাই সই, সব কার্ডে বসে --}}
            <div x-data="signaturePad" class="w-full" data-handover-signature>
                <p class="text-sm font-medium">{{ __('service::field.handover_signature') }}@if ((bool) app(\App\Core\Services\SettingsService::class)->get('service.handover_signature', false)) <span class="text-(--color-danger)">*</span>@endif</p>
                <canvas x-ref="pad" class="mt-1 h-[8rem] w-full touch-none rounded-(--radius-field) border border-(--color-border) bg-white"
                    aria-label="{{ __('service::field.handover_signature') }}"
                    x-on:pointerdown="down" x-on:pointermove="move" x-on:pointerup="up" x-on:pointerleave="up"></canvas>
                <input type="hidden" name="handover_signature" x-ref="out">
                <button type="button" class="mt-1 text-xs font-medium text-(--color-link) hover:underline" x-on:click="clear">{{ __('service::field.signature_clear') }}</button>
            </div>
        </section>
    @endif
    </form>
</x-layouts.app>
