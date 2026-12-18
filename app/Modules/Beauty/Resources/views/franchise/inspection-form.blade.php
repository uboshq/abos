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
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('beauty::franchise.insp.f.question') }}</th><th class="num">{{ __('beauty::franchise.insp.f.weight') }}</th><th class="text-start">{{ __('beauty::franchise.insp.f.answer') }}</th></tr></thead>
            <tbody>
                @foreach (array_values((array) $checklist->items) as $i => $item)
                    <tr class="border-t border-(--color-border)" data-question="{{ $i }}">
                        <td>{{ is_array($item) ? ($item['text'] ?? '') : (string) $item }}</td>
                        <td class="num tabular-nums">{{ is_array($item) ? ($item['weight'] ?? '1') : '1' }}</td>
                        <td>
                            <label class="me-3 inline-flex items-center gap-1"><input type="radio" name="answers[{{ $i }}]" value="1" required @checked(old('answers.'.$i) === '1')> {{ __('beauty::franchise.insp.yes') }}</label>
                            <label class="inline-flex items-center gap-1"><input type="radio" name="answers[{{ $i }}]" value="0" @checked(old('answers.'.$i) === '0')> {{ __('beauty::franchise.insp.no') }}</label>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <x-ui.list-totals :rows="count((array) $checklist->items)" />
        <label class="mt-3 flex max-w-xl flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.insp.f.note') }}</span>
            <textarea name="note" rows="3" maxlength="500" class="{{ $field }}">{{ old('note') }}</textarea></label>
        <div class="mt-3"><x-ui.button type="submit" tone="primary">{{ __('beauty::franchise.insp.save') }}</x-ui.button></div>
    </form>
</x-layouts.app>
