{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — একটা পরিদর্শনের পাতা: প্রশ্ন, উত্তর, স্কোর ([[FranchiseOpsController::inspection()]]) --}}
@php
    $tone = bccomp((string) $inspection->score, '80', 2) >= 0 ? 'success' : (bccomp((string) $inspection->score, '60', 2) >= 0 ? 'pending' : 'danger');
    $answers = (array) $inspection->answers;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $inspection->checklist?->name }}</x-slot:title>
    <x-ui.page-header :title="($inspection->checklist?->name ?? '').' — '.$branchName"
        :subtitle="$inspection->inspected_at?->format('d/m/Y H:i').($agreement ? ' · '.$agreement->document_no : '')" />

    <p class="mb-3"><x-ui.badge :tone="$tone" data-inspection-score>{{ __('beauty::franchise.insp.f.score') }} {{ $inspection->score }}</x-ui.badge></p>

    <section data-boxed data-inspection class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <table class="ui-list w-full">
            <thead><tr class="text-xs text-(--color-ink-muted)"><th class="text-start">{{ __('beauty::franchise.insp.f.question') }}</th><th class="num">{{ __('beauty::franchise.insp.f.weight') }}</th><th class="text-start">{{ __('beauty::franchise.insp.f.answer') }}</th></tr></thead>
            <tbody>
                @foreach (array_values((array) $inspection->checklist?->items) as $i => $item)
                    <tr class="border-t border-(--color-border)">
                        <td>{{ is_array($item) ? ($item['text'] ?? '') : (string) $item }}</td>
                        <td class="num tabular-nums">{{ is_array($item) ? ($item['weight'] ?? '1') : '1' }}</td>
                        <td>@if ($answers[$i] ?? false)<x-ui.badge tone="success">{{ __('beauty::franchise.insp.yes') }}</x-ui.badge>@else<x-ui.badge tone="danger">{{ __('beauty::franchise.insp.no') }}</x-ui.badge>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <x-ui.list-totals :rows="count((array) $inspection->checklist?->items)" />
        @if ($inspection->note)
            <p class="mt-3"><span class="font-medium">{{ __('beauty::franchise.insp.f.note') }}:</span> {{ $inspection->note }}</p>
        @endif
    </section>
</x-layouts.app>
