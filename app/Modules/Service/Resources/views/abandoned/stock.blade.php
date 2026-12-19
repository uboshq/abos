{{-- ⭐ ফাঁক ৬৯ — পরিত্যক্ত যন্ত্র পুরনো মাল হিসেবে মজুদে ([[AbandonedController::stockForm()]], [[AbandonedToStock]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.abandoned_to_stock') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.abandoned_to_stock')" />
    <div data-boxed class="max-w-2xl rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="mb-1 font-medium">{{ $job->document_no }} · {{ $job->deviceName() }}</p>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ trim(($job->imei1 ?: $job->serial_no).' · '.$job->customer_name, ' ·') }}</p>
        <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('service::field.abandoned_to_stock_hint') }}</p>
        @if ($parts !== [] && $job->parts_issued_at === null)
            <p class="mb-3 text-sm">{{ __('service::field.abandoned_parts_go_in', ['count' => count($parts)]) }}</p>
        @endif
        {{-- ⭐ ফাঁক ১৪৭ — গ্রেড ধরে বিক্রির দামের ইঙ্গিত --}}
        @if (collect($price['hints'])->filter()->isNotEmpty())
            <div data-refurb-hints class="mb-3 text-sm">
                <p class="font-medium">{{ __('service::field.refurb_hint_title', ['cost' => \App\Core\Support\Money::format($price['cost'])]) }}</p>
                <ul class="mt-1">
                    @foreach ($price['hints'] as $gradeId => $hint)
                        @if ($hint !== null)
                            <li data-refurb-hint="{{ $gradeId }}">{{ $grades[$gradeId] ?? $gradeId }}: {{ \App\Core\Support\Money::format($hint) }}</li>
                        @endif
                    @endforeach
                </ul>
            </div>
        @endif
        <x-ui.errors />
        <form method="POST" action="{{ route('service.abandoned.stock', ['job' => $job->id]) }}" class="flex flex-col gap-3">
            @csrf
            <x-ui.select name="product_id" :label="__('service::field.abandoned_model')" required :options="$products"
                :placeholder="__('core.form.choose')" :selected="old('product_id')" />
            <x-ui.select name="grade_id" :label="__('service::field.abandoned_grade')" required :options="$grades"
                :placeholder="__('core.form.choose')" :selected="old('grade_id')" />
            <x-ui.select name="warehouse_id" :label="__('service::field.abandoned_warehouse')" required :options="$warehouses"
                :placeholder="__('core.form.choose')" :selected="old('warehouse_id', array_key_first($warehouses))" />
            <x-ui.form-actions :cancel="route('service.abandoned.index')" :save="__('service::field.abandoned_to_stock')" />
        </form>
    </div>
</x-layouts.app>
