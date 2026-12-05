{{--
    জাবেদা ভাউচার — যত খুশি সারি।

    এখানে "ডেবিট" ও "ক্রেডিট" শব্দ দুটো আছে, আর থাকা উচিত: জাবেদা লেখেন হিসাবরক্ষক, আর তাঁর ভাষা ওটাই।

    ⭐ আন্তর্জাতিক নকশা — মালিক "ok", ২ ডিসেম্বর ২০২৬ (নমুনা: SAP FB50, Dynamics 365 General journal, Oracle, NetSuite-এর সাথে মেলানো):
      • সারি যোগ, উপরে নতুন সারি, কপি, ডেবিট-ক্রেডিট উল্টানো, মোছা — ⛔ আগে নতুন জাবেদায় ঠিক ৫টা সারি, ছয় নম্বর দেওয়াই যেত না
      • পোস্টিং তারিখ, কাগজের তারিখ, রেফারেন্স; জাবেদার ধরন (সাধারণ · মাসশেষের সমন্বয় · উল্টো দাখিলা)
      • "পার্থক্য শেষ সারিতে বসাও"; অঙ্কে কমা; খাতের জের সারিতে
      • ABOS-এর তিন রূপে ডানে পুরো উচ্চতার কলাম: মিলছে কি · অনুমোদনের পথ · পোস্টের আগে যাচাই · পোস্ট হলে জের; নিচে পুরো চওড়ায় কাজের সারি
    ⛔ নকল রূপগুলোয় (SAP, Dynamics …) নতুন সাজ নেই — ডানের কলাম কেবল `$abosLook`-এ ([[Ui::FOLD_MENU_LOOKS]]; মালিক, ২৮ নভেম্বর ২০২৬)।

    যোগফল সবসময় দেখা যায়, আর না মিললে সেভ বোতাম ধূসর — সার্ভারও একই যাচাই করে; এটা শুধু আগে জানানো, বদলে নয়।
--}}
@php
    $isNew = ! $voucher->exists;
    $abosLook = in_array(
        \App\Core\Support\LookRegistry::lookFor(\App\Core\Support\LookPreview::orChosen(auth()->user()?->ui)),
        \App\Core\Support\Ui::FOLD_MENU_LOOKS, true);
    // ⓘ খাতের খোঁজার তালিকা একবারই গড়া — প্রতিটা সারিতে নয় ([[x-ui.party-search]])
    $accountOptions = collect($allAccounts)->map(fn ($a) => [
        'id' => (int) $a->id, 'label' => $a->label(), 'hint' => '',
        'find' => mb_strtolower($a->label().' '.($a->name_bn ?? '').' '.($a->name_en ?? '').' '.($a->code ?? '')),
    ])->values()->all();
    // ⓘ পোস্ট হওয়া ভাউচারের সংশোধন — একই ফর্ম, অন্য দরজা আর কারণের ঘর ([[VoucherController::revise()]])
    $revising ??= false;

    $existing = old('lines', $voucher->lines->map(fn ($l) => [
        'account_id' => $l->account_id,
        'debit' => bccomp((string) $l->debit, '0', 4) > 0 ? $l->debit : '',
        'credit' => bccomp((string) $l->credit, '0', 4) > 0 ? $l->credit : '',
        'narration' => $l->narration,
        'party_type' => $l->party_type,
        'party_id' => $l->party_id,
        'cost_center_id' => $l->cost_center_id,
    ])->all());
    $existing = array_values($existing);

    // অন্তত পাঁচটা সারি — কম দিলে প্রতিটা জাবেদায় প্রথমেই "সারি যোগ" চাপতে হত
    $rows = max(5, count($existing) + 1);

    $kind = old('is_adjusting', $voucher->is_adjusting) ? 'a' : (old('reverse_on', $voucher->reverse_on) ? 'r' : 'n');
    $narrationRequired = (bool) app(\App\Core\Services\SettingsService::class)->get('accounts.require_narration', true);
    $fieldClass = ['h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3'];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('accounts::voucher.journal') }}</x-slot:title>
    <x-page-css name="journal" />

    <x-slot:header>
        <x-ui.page-header
            :title="__('accounts::voucher.journal')"
            :subtitle="__('accounts::message.journal_subtitle')">
            <x-slot:actions>
                <span class="num rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-sunken) px-3 py-1.5 text-sm text-(--color-ink-muted)">
                    {{ $isNew ? __('accounts::message.number_on_save') : $voucher->document_no }}
                </span>
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>

    {{-- ⛔ `enctype` ছাড়া ফাইলের ঘরটা নীরবে অকেজো — ১৫ সেপ্টেম্বর ২০২৬ --}}
    <form method="POST" enctype="multipart/form-data" data-page-kind="journal"
          action="{{ $revising ? route('accounts.voucher.revise.save', $voucher) : ($isNew ? route('accounts.voucher.store', 'journal') : route('accounts.voucher.update', $voucher)) }}"
          x-data="journalForm"
          @submit="submit"
          @input="recount"
          @change="recount"
          @focusout="tidyAmount($event)"
          @keydown="keyAdd($event)"
          data-simulate="{{ route('accounts.voucher.simulate') }}"
          data-now-word="{{ __('accounts::journal.effect_before') }}"
          data-dr-word="{{ __('accounts::journal.side_debit') }}"
          data-cr-word="{{ __('accounts::journal.side_credit') }}"
          data-count-tpl="{{ __('accounts::journal.lines_count', ['filled' => '§F', 'empty' => '§E']) }}"
          data-short-tpl="{{ __('accounts::journal.check_short', ['amount' => '§A', 'side' => '§S']) }}"
          data-diff-word="{{ __('accounts::message.difference') }}"
          data-word-debit="{{ __('core.table.debit') }}"
          data-word-credit="{{ __('core.table.credit') }}"
          @if ($abosLook) data-abos-journal @endif
          class="space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless
        <input type="hidden" name="type" value="journal">

        @include('accounts::voucher.partials.revision-reason')

        @if ($errors->any())
            <div role="alert" class="rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm text-(--color-badge-danger-ink)">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div data-jv-layout class="min-w-0">
            <div data-jv-work class="min-w-0 space-y-4">
                {{-- ── মাথা: পোস্টিং তারিখ · কাগজের তারিখ · রেফারেন্স · ধরন; তারপর পুরো চওড়া বিবরণ ── --}}
                <section data-boxed data-jv-head class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[9.5rem_9.5rem_minmax(0,1fr)_auto]" data-jv-head-row>
                        <x-ui.field name="trx_date" type="date" :label="__('accounts::field.date')"
                                    :value="old('trx_date', $voucher->trx_date?->format('Y-m-d') ?? now()->format('Y-m-d'))"
                                    :hint="__('accounts::journal.posting_date_hint')" required />

                        <x-ui.field name="ref_date" type="date" :label="__('accounts::journal.document_date')"
                                    :value="old('ref_date', $voucher->ref_date?->format('Y-m-d'))"
                                    :hint="__('accounts::journal.document_date_hint')" />

                        {{-- ⓘ আগের "চেক/লেনদেন নম্বর" ঘরটাই — ব্যাংক খাত থাকলে পোস্টে বাধ্যতামূলক, তাই নাম বদলালেও নিয়ম একই --}}
                        <x-ui.field name="instrument_no" :label="__('accounts::journal.reference')"
                                    :hint="__('accounts::journal.reference_hint')"
                                    :value="old('instrument_no', $voucher->instrument_no)" />

                        {{-- ⭐ জাবেদার ধরন — মাসশেষের সমন্বয় (ভাউচারের পরিকল্পনা ৩ঘ, ৭ অক্টোবর ২০২৬) আর নিজে-উল্টো দাখিলা --}}
                        <fieldset data-jv-kind>
                            <legend class="mb-1 text-sm font-medium">{{ __('accounts::journal.kind') }}</legend>
                            <input type="hidden" name="is_adjusting" value="0">
                            <div class="flex h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-0.5" role="radiogroup" data-adjusting-mark>
                                @foreach (['n' => 'kind_normal', 'a' => 'kind_adjusting', 'r' => 'kind_reversing'] as $k => $label)
                                    <label class="flex flex-1 cursor-pointer items-center justify-center whitespace-nowrap rounded-[calc(var(--radius-field)-2px)] px-3 text-sm has-[:checked]:bg-(--color-surface-hover) has-[:checked]:font-semibold" data-jv-kind-option="{{ $k }}">
                                        <input type="radio" name="jv_kind" value="{{ $k }}" class="sr-only" @checked($kind === $k)
                                               @if ($k === 'a') data-jv-adjusting @endif>
                                        {{ __('accounts::journal.'.$label) }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>

                    <div class="mt-3 grid gap-3 lg:grid-cols-[minmax(0,1fr)_12rem]">
                        <label class="block">
                            <span class="mb-1 block text-sm font-medium">{{ __('core.table.narration') }}@if ($narrationRequired)<span class="text-(--color-danger)" aria-hidden="true"> *</span><span class="sr-only">({{ __('core.form.required') }})</span>@endif</span>
                            <input type="text" name="narration" value="{{ old('narration', $voucher->narration) }}" @if ($narrationRequired) required @endif class="{{ $fieldClass[0] }}">
                        </label>

                        <div data-jv-reverse @if ($kind !== 'r') hidden @endif>
                            <x-ui.field name="reverse_on" type="date" :label="__('accounts::field.reverse_on')"
                                        :value="old('reverse_on', $voucher->reverse_on?->format('Y-m-d'))" />
                        </div>
                    </div>
                </section>

                {{-- ── সারি ── --}}
                <section data-boxed data-jv-grid class="flex min-w-0 max-w-full flex-col overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                    <div class="flex flex-wrap items-center gap-2 border-b border-(--color-border) px-3 py-2" data-jv-gridbar>
                        <h2 class="text-sm font-semibold">{{ __('accounts::journal.lines') }}</h2>
                        <span class="text-xs text-(--color-ink-muted)" data-jv-count
                              x-text="countText"></span>
                        <span class="flex-1"></span>
                        <button type="button" @click="fillDifference()" data-jv-fill
                                class="inline-flex h-(--spacing-field) items-center gap-2 rounded-(--radius-field) border border-(--color-border) px-3 text-sm font-medium hover:bg-(--color-surface-hover)">
                            <x-ui.licon name="scale" :size="16" /> {{ __('accounts::journal.fill_difference') }}
                        </button>
                        <span class="text-2xs text-(--color-ink-muted)">{{ __('accounts::journal.keys') }}</span>
                    </div>

                    <div class="min-w-0 max-w-full overflow-x-auto" data-jv-scroll>
                        <table class="ui-grid" @click="rowAction($event)">
                            <thead>
                                <tr>
                                    <th scope="col" class="w-8">#</th>
                                    <th scope="col">{{ __('core.print.account') }}</th>
                                    <th scope="col">{{ __('accounts::field.line_narration') }}</th>
                                    <th scope="col" style="width: 14rem">{{ __('accounts::field.party') }}</th>
                                    @if ($costCenters->isNotEmpty())
                                        <th scope="col" style="width: 11rem">{{ __('accounts::field.cost_center') }}</th>
                                    @endif
                                    <th scope="col" style="width: 10rem" class="num" data-jv-dr>{{ __('core.table.debit') }}</th>
                                    <th scope="col" style="width: 10rem" class="num" data-jv-cr>{{ __('core.table.credit') }}</th>
                                    <th scope="col" class="w-10"><span class="sr-only">{{ __('accounts::journal.row_actions') }}</span></th>
                                </tr>
                            </thead>

                            <tbody data-jv-lines>
                                @for ($i = 0; $i < $rows; $i++)
                                    @include('accounts::voucher.partials.journal-line', ['i' => $i, 'line' => $existing[$i] ?? []])
                                @endfor
                            </tbody>

                            {{-- ⚠️ পার্থক্য দেখানো হয়, তবে খালি ফর্মে নয় — কিছু লেখার আগেই লাল দেখালে সেটা ভুলের বার্তা হত --}}
                            <tfoot>
                                <tr class="bg-(--color-surface-app) font-semibold" data-jv-total>
                                    <td colspan="{{ $costCenters->isNotEmpty() ? 5 : 4 }}" class="text-end">
                                        <span x-show="touched && ! balanced" x-cloak class="me-2 text-2xs font-normal text-(--color-danger)"
                                              x-text="diffLine"></span>
                                        {{ __('core.print.total') }}
                                    </td>
                                    <td class="num" data-jv-total-dr x-text="format(debit)">0.00</td>
                                    <td class="num" data-jv-total-cr x-text="format(credit)">0.00</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    {{-- ⓘ ছাঁচ `script type="text/html"`-এ, `<template>`-এ নয় — চলে না, আর পাতার সারি গোনায় ঢোকে না (TheJournalRowsHadNoSearchTest) --}}
                    <script type="text/html" data-jv-row @nonce>
                        @include('accounts::voucher.partials.journal-line', ['i' => '__I__', 'line' => []])
                    </script>

                    <div class="flex flex-wrap items-center gap-2 border-t border-(--color-border) px-3 py-2" data-jv-addbar>
                        <button type="button" @click="addRows" data-count="1" data-jv-add
                                class="inline-flex h-(--spacing-field) items-center gap-1.5 rounded-(--radius-field) border border-(--color-border) px-3 text-sm font-medium hover:bg-(--color-surface-hover)">
                            <x-ui.licon name="list-plus" :size="16" /> {{ __('accounts::journal.add_row') }}
                        </button>
                        <button type="button" @click="addRows" data-count="5" data-jv-add5
                                class="inline-flex h-(--spacing-field) items-center gap-1.5 rounded-(--radius-field) border border-(--color-border) px-3 text-sm font-medium hover:bg-(--color-surface-hover)">
                            <x-ui.licon name="list-plus" :size="16" /> {{ __('accounts::journal.add_five') }}
                        </button>
                        <span class="flex-1"></span>
                        <span class="text-xs text-(--color-ink-muted)">{{ __('accounts::journal.empty_rows_drop') }}</span>
                    </div>

                    @unless ($abosLook)
                        <p x-show="balanced" x-cloak class="m-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">
                            {{ __('accounts::message.journal_balanced') }}
                        </p>
                    @endunless
                </section>

                {{-- ⭐ হিসাবের সারাংশ — প্রতিটা রূপে (মালিক, ৬–৭ নভেম্বর ২০২৬: "হিসাবের সারাংশ আসে না"; [[partials/preview-summary]]):
                     খাতার আগাম ছবি সার্ভার থেকে, মোট ডেবিট কথায়। ⛔ ABOS-রূপে ডানের প্যানেলের জন্য এটা লুকানো ছিল — মালিকের চাওয়াটা ফিরে এসেছিল
                     (EveryVoucherFormShowsItsSummaryTest, রিলিজ 1.4.0-এর Mac রান) --}}
                @include('accounts::voucher.partials.preview-summary', ['type' => 'journal'])
            </div>

            @if ($abosLook)
                {{-- ── ডানের কলাম — পুরো উচ্চতায়, চার প্যানেল, প্রতিটা নিজের রঙে ── --}}
                <aside data-jv-side aria-label="{{ __('accounts::journal.checks_title') }}">
                    <section data-jv-panel="balance">
                        <h2><span data-jv-chip><x-ui.licon name="scale" :size="17" /></span>{{ __('accounts::journal.balance_title') }}</h2>
                        <div data-jv-tiles>
                            <div data-jv-tile="debit"><small>{{ __('accounts::journal.total_debit') }}</small><b class="num" x-text="format(debit)">0.00</b></div>
                            <div data-jv-tile="credit"><small>{{ __('accounts::journal.total_credit') }}</small><b class="num" x-text="format(credit)">0.00</b></div>
                            <div data-jv-tile="gap" :data-state="gapState"><small>{{ __('accounts::journal.difference') }}</small><b class="num" x-text="gapText">—</b></div>
                        </div>
                    </section>

                    <section data-jv-panel="route">
                        <h2><span data-jv-chip><x-ui.licon name="route" :size="17" /></span>{{ __('accounts::journal.route_title') }}</h2>
                        <p data-jv-route><span data-me>{{ __('accounts::journal.route_you') }}</span></p>
                        <p class="mt-2 text-xs" data-jv-route-note>{{ __('accounts::journal.route_needs') }}</p>
                    </section>

                    <section data-jv-panel="checks">
                        <h2><span data-jv-chip><x-ui.licon name="list-checks" :size="17" /></span>{{ __('accounts::journal.checks_title') }}</h2>
                        <ul data-jv-checks>
                            <li :data-ok="balanced"><span>{{ __('accounts::journal.check_balanced') }}</span>
                                <small x-show="touched && ! balanced" x-cloak x-text="shortLine"></small></li>
                            <li :data-ok="oneSide"><span>{{ __('accounts::journal.check_one_side') }}</span></li>
                            <li :data-ok="accountsSet"><span>{{ __('accounts::journal.check_account') }}</span></li>
                            <li :data-ok="rulesOk"><span>{{ __('accounts::journal.check_rules') }}</span>
                                <small x-show="! rulesOk" x-cloak x-text="ruleMessage"></small></li>
                            <li :data-ok="periodOpen"><span>{{ __('accounts::journal.check_period') }}</span>
                                <small x-show="! periodOpen" x-cloak>{{ __('accounts::journal.check_period_closed') }}</small></li>
                        </ul>
                    </section>

                    <section data-jv-panel="effect">
                        <h2><span data-jv-chip><x-ui.licon name="chart-column" :size="17" /></span>{{ __('accounts::journal.effect_title') }}</h2>
                        <div data-jv-effect>
                            <table class="ui-list" x-show="hasEffect" x-cloak>
                                <thead><tr>
                                    <th scope="col">{{ __('accounts::journal.effect_account') }}</th>
                                    <th scope="col" class="num">{{ __('accounts::journal.effect_before') }}</th>
                                    <th scope="col" class="num">{{ __('accounts::journal.effect_change') }}</th>
                                    <th scope="col" class="num">{{ __('accounts::journal.effect_after') }}</th>
                                </tr></thead>
                                <tbody>
                                    <template x-for="row in effect" :key="row.account_id">
                                        <tr>
                                            <td x-text="row.account"></td>
                                            <td class="num"><span x-text="row.before"></span> <small x-text="sideWord(row.before_side)"></small></td>
                                            <td class="num" :data-up="row.raises"><span x-text="row.change_text"></span></td>
                                            <td class="num"><b x-text="row.after"></b> <small x-text="sideWord(row.after_side)"></small></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                            <p x-show="! hasEffect" class="text-xs">{{ __('accounts::journal.effect_waits') }}</p>
                        </div>
                    </section>
                </aside>
            @endif
        </div>

        {{-- ── শেষ সারি — পুরো চওড়ায়: সংযুক্তি আর কাজের বোতাম ── --}}
        <section data-boxed data-jv-foot class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-64">@include('accounts::voucher.partials.attachment-field')</div>
                <span class="flex-1"></span>

                <x-ui.button type="submit" tone="primary" data-jv-post
                             ::class="(busy || ! balanced) && 'pointer-events-none opacity-50'">
                    {{ __($revising ? 'accounts::revision.save' : 'accounts::action.save_and_post') }}
                </x-ui.button>

                {{-- ⓘ সংশোধনে খসড়া নেই — পোস্ট হওয়া কাগজ খসড়া হয় না --}}
                @unless ($revising)
                    <button type="submit" name="save_as_draft" value="1"
                            class="inline-flex min-h-(--spacing-touch) items-center rounded-(--radius-field) border border-(--color-border) px-4 text-sm font-medium transition-colors hover:bg-(--color-surface-hover)"
                            :class="busy && 'pointer-events-none opacity-70'">
                        {{ __('accounts::action.save_draft') }}
                    </button>
                @endunless

                <x-ui.button tone="secondary"
                             :href="$isNew ? route('accounts.voucher.index', 'journal') : route('accounts.voucher.show', $voucher)">
                    {{ __('core.action.cancel') }}
                </x-ui.button>
            </div>
            <p x-show="touched && ! balanced" x-cloak class="mt-2 text-sm text-(--color-danger)">{{ __('accounts::message.must_balance') }}</p>
        </section>
    </form>
</x-layouts.app>
