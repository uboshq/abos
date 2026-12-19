{{-- ⭐ সার্ভিসের ফাঁক ১৫ — প্রতিষ্ঠানের অনেক যন্ত্র একসাথে জমা ([[BatchIntakeController]]); গ্রাহক আর শর্ত একবার, যন্ত্র সারি ধরে --}}
@php
    use App\Modules\Service\Models\JobCard;

    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $types = collect(JobCard::DEVICE_TYPES)->mapWithKeys(fn ($t) => [$t => __('service::field.device_type_is.'.$t)])->all();
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::field.batch_title') }}</x-slot:title>

    <x-ui.page-header :title="__('service::field.batch_title')" />

    <form method="POST" action="{{ route('service.batch.store') }}" class="grid gap-4" data-batch-form>
        @csrf
        @if ($errors->any())
            <div role="alert" class="rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2.5 text-sm text-(--color-badge-danger-ink)">
                <ul class="ui-list">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <section data-boxed class="{{ $box }} grid gap-3 sm:grid-cols-3">
            <x-ui.field name="customer_name" :label="__('service::field.customer_name')" :value="old('customer_name')" required />
            <x-ui.field name="customer_phone" type="tel" :label="__('service::field.customer_phone')" :value="old('customer_phone')" required />
            <x-ui.field name="promised_on" type="date" :label="__('service::field.promised_on')" :value="old('promised_on')" />
            {{-- ⭐ ফাঁক ৫৪ (abos-64) — দলের গ্রাহকের SMS-এর ভাষা --}}
            <x-ui.select name="sms_locale" :label="__('service::field.sms_locale')" placeholder="{{ __('service::field.sms_locale_default') }}"
                         :options="['bn' => 'বাংলা', 'en' => 'English']" :selected="old('sms_locale')" />
        </section>

        <section data-boxed class="{{ $box }}">
            <h2 class="font-semibold">{{ __('service::field.batch_devices') }}</h2>
            <p class="mb-2 text-sm text-(--color-ink-muted)">{{ __('service::field.batch_hint') }}</p>
            <div class="grid gap-3">
                @for ($i = 0; $i < $rows; $i++)
                    <fieldset data-batch-row class="grid gap-2 border-t border-(--color-border) pt-2 sm:grid-cols-6">
                        <legend class="text-xs text-(--color-ink-muted)">{{ __('service::field.row_no') }}{{ $i + 1 }}</legend>
                        <x-ui.select :name="'devices['.$i.'][device_type]'" :id="'dt'.$i" :label="__('service::field.device_type')" :options="$types" :selected="old('devices.'.$i.'.device_type', 'phone')" />
                        <x-ui.field :name="'devices['.$i.'][brand]'" :id="'br'.$i" :label="__('service::field.brand')" :value="old('devices.'.$i.'.brand')" />
                        <x-ui.field :name="'devices['.$i.'][model]'" :id="'mo'.$i" :label="__('service::field.model')" :value="old('devices.'.$i.'.model')" />
                        <x-ui.field :name="'devices['.$i.'][imei1]'" :id="'im'.$i" :label="__('service::field.imei1')" :value="old('devices.'.$i.'.imei1')" />
                        <x-ui.field :name="'devices['.$i.'][serial_no]'" :id="'sn'.$i" :label="__('service::field.serial_no')" :value="old('devices.'.$i.'.serial_no')" />
                        <x-ui.field :name="'devices['.$i.'][problem]'" :id="'pr'.$i" :label="__('service::field.problem')" :value="old('devices.'.$i.'.problem')" />
                    </fieldset>
                @endfor
            </div>
        </section>

        <section data-boxed class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.terms') }}</h2>
            <p class="whitespace-pre-line text-sm text-(--color-ink-muted)">{{ $terms }}</p>
            <label class="mt-2 flex min-h-(--spacing-touch) items-center gap-2 text-sm font-medium">
                <input type="checkbox" name="terms_accepted" value="1" required @checked(old('terms_accepted')) class="size-4 rounded-(--radius-field) border-(--color-border)">
                {{ __('service::field.terms_accepted') }}
            </label>
            {{-- ⭐ ফাঁক ৪৩ — ডেটার কথা, দলের সব যন্ত্রে একই --}}
            <fieldset class="mt-3">
                <legend class="text-sm font-medium">{{ __('service::field.data_backup') }}</legend>
                <div class="mt-1 flex flex-wrap gap-x-4">
                    @foreach (JobCard::DATA_BACKUP as $d)
                        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                            <input type="radio" name="data_backup" value="{{ $d }}" @checked(old('data_backup') === $d) class="size-4 border-(--color-border)">
                            {{ __('service::field.data_backup_is.'.$d) }}
                        </label>
                    @endforeach
                </div>
                @error('data_backup')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
            </fieldset>

            {{-- ⭐ ফাঁক ৬৬গ — ফোন না করে সারানোর সীমা (প্রতিটা যন্ত্রে), আর জমার সই --}}
            <div class="mt-3 max-w-xs">
                <x-ui.field name="preapproved_limit" type="number" numeric :label="__('service::field.preapproved_limit')"
                            :value="old('preapproved_limit')" :hint="__('service::field.preapproved_hint')" />
            </div>
            <div x-data="signaturePad" class="mt-3" data-intake-signature>
                <x-ui.field name="intake_signer" :label="__('service::field.signer_name')" :value="old('intake_signer')" />
                <p class="mt-2 text-sm font-medium">{{ __('service::field.intake_signature') }}@if ($signRequired) <span class="text-(--color-danger)">*</span>@endif</p>
                <canvas x-ref="pad" class="mt-1 h-[10rem] w-full touch-none rounded-(--radius-field) border border-(--color-border) bg-white"
                    aria-label="{{ __('service::field.intake_signature') }}"
                    x-on:pointerdown="down" x-on:pointermove="move" x-on:pointerup="up" x-on:pointerleave="up"></canvas>
                <input type="hidden" name="intake_signature" x-ref="out">
                <button type="button" class="mt-1 text-xs font-medium text-(--color-link) hover:underline" x-on:click="clear">{{ __('service::field.signature_clear') }}</button>
                @error('intake_signature')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
            </div>
        </section>

        <x-ui.form-actions :cancel="route('service.job.index')" :save="__('service::menu.new_job')" />
    </form>
</x-layouts.app>
