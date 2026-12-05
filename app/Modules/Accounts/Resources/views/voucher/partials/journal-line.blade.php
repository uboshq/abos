{{--
    জাবেদার একটা সারি — পাতার সারিগুলো আর নতুন সারির ছাঁচ (`<template data-jv-row>`, সূচক `__I__`) দুইটাই এখান থেকে।

    ⛔ আগে সারিগুলো পাতায় একবারই আঁকা হত, `max(5, n + 1)`টা, আর নতুন সারির কোনো বোতাম ছিল না — নতুন জাবেদায় ছয় নম্বর সারি
    দেওয়াই যেত না (জাবেদার আন্তর্জাতিক নকশা, মালিক "ok", ২ ডিসেম্বর ২০২৬)। ⭐ এখন একটাই ছাঁচ: সার্ভার আর পর্দা একই সারি গড়ে,
    তাই দুইটা কখনো আলাদা হয় না।

    @var int|string $i  সারির সূচক — ছাঁচে '__I__'
    @var array $line  account_id, debit, credit, narration, party_type, party_id, cost_center_id
--}}
@php $n = is_int($i) ? $i + 1 : '__N__'; @endphp
<tr data-jv-line>
    <td class="tight num text-xs text-(--color-ink-muted)" data-jv-no>{{ $n }}</td>
    <td class="tight">
        {{-- ⭐ খোঁজা যায় — কোড বা নাম (মালিক, ৫ অক্টোবর ২০২৬); একই [[x-ui.party-search]], মান আগের নামেই যায় --}}
        <x-ui.party-search :name="'lines['.$i.'][account_id]'" :options="$accountOptions"
                           :selected="$line['account_id'] ?? null" clearable wide
                           :aria-label="__('accounts::field.account').' — '.$n"
                           class="min-w-48" data-journal-account />
        <span class="mt-0.5 block text-2xs text-(--color-ink-muted)" data-jv-hint></span>
    </td>

    <td class="tight">
        <input type="text" name="lines[{{ $i }}][narration]"
               aria-label="{{ __('accounts::field.narration') }} — {{ $n }}"
               value="{{ $line['narration'] ?? '' }}" data-jv-narration
               class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2">
    </td>

    {{-- সারির পক্ষ — কার নামে টাকাটা বসবে; ঐচ্ছিক, কেবল পাওনা-দেনার খাতে বাধ্যতামূলক ([[VoucherService::assertTemplate()]]) --}}
    <td class="tight" data-jv-col="party">
        <x-ui.party-search :name="'lines['.$i.'][party]'" :groups="$parties"
                           :selected="($line['party_type'] ?? null) && ($line['party_id'] ?? null) ? $line['party_type'].':'.$line['party_id'] : null"
                           clearable wide
                           :aria-label="__('accounts::field.party').' — '.$n"
                           data-journal-party />
    </td>

    @if ($costCenters->isNotEmpty())
        <td class="tight" data-jv-col="cost">
            <select name="lines[{{ $i }}][cost_center_id]" data-jv-cost
                    aria-label="{{ __('accounts::field.cost_center') }} — {{ $n }}"
                    class="h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2">
                <option value="">—</option>
                @foreach ($costCenters as $centre)
                    <option value="{{ $centre->id }}" @selected(($line['cost_center_id'] ?? null) == $centre->id)>{{ $centre->name() }}</option>
                @endforeach
            </select>
        </td>
    @endif

    {{-- ⓘ লেখার ঘর, সংখ্যার নয় — ঘর ছাড়লে কমা বসে (45,000.00); পাঠানোর আগে কমা ওঠে ([[journalForm.submit()]]) --}}
    <td class="tight">
        <input type="text" inputmode="decimal" autocomplete="off"
               name="lines[{{ $i }}][debit]" value="{{ $line['debit'] ?? '' }}" data-jv-amount="debit"
               aria-label="{{ __('accounts::field.debit') }} — {{ $n }}"
               class="num h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-end">
    </td>

    <td class="tight">
        <input type="text" inputmode="decimal" autocomplete="off"
               name="lines[{{ $i }}][credit]" value="{{ $line['credit'] ?? '' }}" data-jv-amount="credit"
               aria-label="{{ __('accounts::field.credit') }} — {{ $n }}"
               class="num h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-end">
    </td>

    {{-- ⭐ সারির কাজ — ছোট ⋯ (মালিক, ১৬ নভেম্বর ২০২৬: সারির কাজ কেবল ⋯); ভিতরে উপরে নতুন সারি, কপি, ডেবিট-ক্রেডিট উল্টানো, মুছুন --}}
    <td class="tight w-10">
        <details class="relative" data-jv-menu>
            <summary class="grid size-9 cursor-pointer list-none place-items-center rounded-(--radius-field) text-(--color-ink-muted) hover:bg-(--color-surface-hover)"
                     aria-label="{{ __('accounts::journal.row_actions') }} — {{ $n }}">⋯</summary>
            <div class="absolute end-0 z-20 mt-1 min-w-44 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-1 shadow-lg">
                <button type="button" data-row-act="above" class="block w-full rounded-(--radius-field) px-3 py-1.5 text-start text-sm hover:bg-(--color-surface-hover)">{{ __('accounts::journal.row_above') }}</button>
                <button type="button" data-row-act="dup" class="block w-full rounded-(--radius-field) px-3 py-1.5 text-start text-sm hover:bg-(--color-surface-hover)">{{ __('accounts::journal.row_copy') }}</button>
                <button type="button" data-row-act="flip" class="block w-full rounded-(--radius-field) px-3 py-1.5 text-start text-sm hover:bg-(--color-surface-hover)">{{ __('accounts::journal.row_flip') }}</button>
                <button type="button" data-row-act="del" class="block w-full rounded-(--radius-field) px-3 py-1.5 text-start text-sm text-(--color-danger) hover:bg-(--color-surface-hover)">{{ __('accounts::journal.row_delete') }}</button>
            </div>
        </details>
    </td>
</tr>
