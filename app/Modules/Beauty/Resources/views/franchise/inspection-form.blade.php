{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — একটা পরিদর্শন: প্রতিটা প্রশ্নে হ্যাঁ/না ([[FranchiseOpsController::createInspection()]]) --}}
@php
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $checklist->name }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::franchise.insp.start').' — '.$checklist->name" />

    <form method="POST" action="{{ route('beauty.franchise.inspections.store') }}" data-inspection-form
          class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        @csrf
        <input type="hidden" name="checklist_id" value="{{ $checklist->id }}">
        <div class="mb-3 flex flex-wrap items-end gap-2">
            <x-ui.select name="branch_id" :label="__('beauty::franchise.insp.f.branch')" :selected="old('branch_id')" :options="$branches" required />
            <x-ui.select name="agreement_id" :label="__('beauty::franchise.insp.f.agreement')" :selected="old('agreement_id')" placeholder="—" :options="$agreements" />
        </div>
        <x-ui.errors />
        {{-- ⓘ ফর্ম, তালিকা নয় — প্রতিটা প্রশ্নের হ্যাঁ/না; ওজন প্রশ্নের পাশে --}}
        <ol class="divide-y divide-(--color-border) border-y border-(--color-border)" data-questions>
            @foreach (array_values((array) $checklist->items) as $i => $item)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-question="{{ $i }}">
                    <span>{{ is_array($item) ? ($item['text'] ?? '') : (string) $item }}
                        <span class="ms-1 text-xs text-(--color-ink-muted) tabular-nums">{{ __('beauty::franchise.insp.f.weight') }} {{ is_array($item) ? ($item['weight'] ?? '1') : '1' }}</span></span>
                    <span role="radiogroup" aria-label="{{ __('beauty::franchise.insp.f.answer') }}">
                        <label class="me-3 inline-flex items-center gap-1"><input type="radio" name="answers[{{ $i }}]" value="1" required @checked(old('answers.'.$i) === '1')> {{ __('beauty::franchise.insp.yes') }}</label>
                        <label class="inline-flex items-center gap-1"><input type="radio" name="answers[{{ $i }}]" value="0" @checked(old('answers.'.$i) === '0')> {{ __('beauty::franchise.insp.no') }}</label>
                    </span>
                </li>
            @endforeach
        </ol>
        <x-ui.list-totals :rows="count((array) $checklist->items)" />
        <label for="note" class="mt-3 flex max-w-xl flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.insp.f.note') }}</span>
            <textarea id="note" name="note" rows="3" maxlength="500" class="{{ $field }}">{{ old('note') }}</textarea></label>
        <x-ui.form-actions :cancel="route('beauty.franchise.inspections')" :save="__('beauty::franchise.insp.save')" />
    </form>
</x-layouts.app>
