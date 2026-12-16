{{-- ⭐ S6 — লোনার যন্ত্র ([[LoanerController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.loaner') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.loaner')" />

    <form method="POST" action="{{ $loaner->exists ? route('service.loaner.update', ['loaner' => $loaner->id]) : route('service.loaner.store') }}">
        @csrf
        @if ($loaner->exists) @method('PUT') @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                <x-ui.field name="name" :label="__('service::field.loaner')" :value="old('name', $loaner->name)" required />
                <x-ui.field name="imei" label="IMEI" :value="old('imei', $loaner->imei)" />
                <x-ui.select name="branch_id" :label="__('service::field.branch')" :options="$branches" :selected="old('branch_id', $loaner->branch_id)" placeholder="—" />
                <x-ui.field name="deposit_amount" type="number" numeric :label="__('service::field.deposit')" :value="old('deposit_amount', $loaner->deposit_amount)" />
                <div class="sm:col-span-2"><x-ui.field name="condition_note" :label="__('service::field.condition_note')" :value="old('condition_note', $loaner->condition_note)" /></div>
            </div>
            @if ($loaner->status !== \App\Modules\Service\Models\Loaner::OUT)
                <label class="mt-2 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                    <input type="checkbox" name="retired" value="1" @checked(old('retired', $loaner->status === \App\Modules\Service\Models\Loaner::RETIRED)) class="size-4">
                    {{ __('service::field.loaner_retired') }}
                </label>
            @endif
        </section>

        <x-ui.form-actions :cancel="route('service.loaner.index')" />
    </form>
</x-layouts.app>
