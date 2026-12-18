{{--
    ⭐ নতুন জব কার্ড — যন্ত্র জমা নেওয়া (সার্ভিস ম্যানেজমেন্ট S2, পরিকল্পনার অংশ ১ আর ২)।

    ⓘ ধাপ: IMEI/সিরিয়াল দিয়ে যাচাই (পাতা ফেরে, জাভাস্ক্রিপ্ট নেই) → গ্রাহক → যন্ত্র → সাথে কী আর অবস্থা → পরীক্ষা → সমস্যা,
      পাসকোড, খরচ → শর্তাবলি। ⓘ ধরন সার্ভার ঠিক করে; কেবল ওয়ারেন্টিতে থাকলে "নিজেরা/ব্র্যান্ডে" বাছা যায়।
--}}
@php
    use App\Modules\Service\Models\JobCard;

    $v = $verdict;
    $kinds = $v['kinds'] ?? JobCard::KINDS;
    $kindOptions = collect($v === null ? [JobCard::OUTSIDE, JobCard::OWN_PAID] : $kinds)
        ->mapWithKeys(fn ($k) => [$k => __('service::field.kind_is.'.$k)])->all();
    $code15 = preg_match('/^\d{15}$/', (string) $code) === 1;
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $area = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $checks = old('pre_checks', []);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.new_job') }}</x-slot:title>

    <x-ui.page-header :title="__('service::menu.new_job')" :subtitle="__('service::message.check_first')" />

    {{-- ১ · যাচাই --}}
    <form method="GET" action="{{ route('service.job.create') }}" data-boxed class="{{ $box }}">
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-64 flex-1">
                <x-ui.field name="code" :label="__('service::field.code')" :value="$code" :hint="__('service::field.code_hint')" />
            </div>
            <x-ui.button type="submit" tone="secondary" icon="check">{{ __('service::field.check') }}</x-ui.button>
        </div>

        @if ($v !== null)
            <div role="status" class="mt-3 space-y-1 text-sm">
                @if ($v['imei_valid'] === false)
                    <p class="text-(--color-danger)">{{ __('service::field.imei_bad') }}</p>
                @elseif ($v['imei_valid'] === true)
                    <p>✓ {{ __('service::field.imei_ok') }}</p>
                @endif

                @if ($v['own_sale'])
                    <p><x-ui.badge tone="info">{{ __('service::field.own_sale') }}</x-ui.badge>
                        {{ __('service::field.sold_on') }}: {{ $v['sold_on']?->format('d/m/Y') ?? '—' }}
                        @if ($v['warranty_kind']) · {{ __('service::field.warranty_kind_is.'.$v['warranty_kind']) }} @endif
                        · {{ __('service::field.warranty_to') }}: {{ $v['warranty_to']?->format('d/m/Y') ?? '—' }}</p>
                    <p>
                        @if ($v['under_warranty'])
                            <x-ui.badge tone="success">{{ __('service::field.under_warranty') }}</x-ui.badge>
                        @else
                            <x-ui.badge tone="pending">{{ __('service::field.out_of_warranty') }}</x-ui.badge>
                        @endif
                        <span class="text-(--color-ink-muted)">{{ __('service::field.voids_hint') }}</span>
                    </p>
                @else
                    <p><x-ui.badge tone="draft">{{ __('service::field.not_own_sale') }}</x-ui.badge></p>
                @endif
                {{-- ⭐ ফাঁক ৭ — আমাদের আগের মেরামতের ওয়ারেন্টিতে ফেরত --}}
                @if (($v['rework_of'] ?? null) !== null)
                    <p data-rework>
                        <x-ui.badge :tone="$v['rework_void'] ? 'pending' : 'success'">{{ __('service::field.rework_of') }}</x-ui.badge>
                        {{ $v['rework_of']->document_no }} · {{ __('service::field.repair_warranty_to') }} {{ $v['rework_of']->repair_warranty_to?->format('d/m/Y') }}
                        @if ($v['rework_void']) · <span class="text-(--color-ink-muted)">{{ __('service::field.rework_void') }}</span> @endif
                    </p>
                @endif
            </div>
        @endif
    </form>

    <form method="POST" action="{{ route('service.job.store') }}" enctype="multipart/form-data" class="mt-4 space-y-4" x-data="{ dtype: @js(old('device_type', $from['device_type'] ?? 'phone')) }">
        @csrf
        @if (($from['batch_of'] ?? null) !== null)<input type="hidden" name="batch_of" value="{{ $from['batch_of'] }}" data-batch-of>@endif
        @if (($from['equipment_id'] ?? null) !== null)<input type="hidden" name="equipment_id" value="{{ $from['equipment_id'] }}" data-equipment-of>@endif
        {{-- ⭐ ফাঁক ১৩৬ — আগের মেরামতের সিল: ভাঙা হলে দোকানের ওয়ারেন্টি নেই --}}
        @if (($v['rework_of'] ?? null) !== null && $v['rework_of']->seal_no)
            <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm" data-seal-check>
                <input type="checkbox" name="seal_broken" value="1" @checked(old('seal_broken')) class="size-4 rounded-(--radius-field) border-(--color-border)">
                {{ __('service::field.seal_broken_q', ['no' => $v['rework_of']->seal_no]) }}
            </label>
        @endif

        {{-- ২ · গ্রাহক --}}
        <section data-boxed class="{{ $box }}">
            <h2 class="mb-3 font-semibold">{{ __('service::field.customer') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.field name="customer_name" :label="__('service::field.customer_name')" :value="old('customer_name', $from['name'] ?? null)" required />
                <x-ui.field name="customer_phone" type="tel" :label="__('service::field.customer_phone')" :value="old('customer_phone', $from['phone'] ?? null)" required />
            </div>
        </section>

        {{-- ৩ · যন্ত্র --}}
        <section data-boxed class="{{ $box }}">
            <h2 class="mb-3 font-semibold">{{ __('service::field.device') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.select name="device_type" :label="__('service::field.device_type')"
                             :options="collect(JobCard::DEVICE_TYPES)->mapWithKeys(fn ($t) => [$t => __('service::field.device_type_is.'.$t)])->all()"
                             :selected="old('device_type', $from['device_type'] ?? 'phone')" required x-model="dtype" />
                <x-ui.field name="brand" :label="__('service::field.brand')" :value="old('brand', $v['brand'] ?? $from['brand'] ?? null)" />
                <x-ui.field name="model" :label="__('service::field.model')" :value="old('model', $v['model'] ?? $from['model'] ?? null)" />
                <x-ui.field name="color" :label="__('service::field.color')" :value="old('color', $v['color'] ?? null)" />
                <x-ui.field name="imei1" :label="__('service::field.imei1')" :value="old('imei1', $code15 ? $code : null)" />
                <x-ui.field name="imei2" :label="__('service::field.imei2')" :value="old('imei2')" />
                <x-ui.field name="serial_no" :label="__('service::field.serial_no')" :value="old('serial_no', ($code !== '' && ! $code15) ? $code : null)" />
                {{-- ⭐ ফাঁক ৩০ — একই যন্ত্রের কাজ খোলা থাকলে জেনে-বুঝে এগোনো --}}
                @if ($errors->has('duplicate_ok'))
                    <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm sm:col-span-2" data-duplicate-ok>
                        <input type="checkbox" name="duplicate_ok" value="1" class="size-4"> {{ $errors->first('duplicate_ok') }}</label>
                @endif
                <x-ui.select name="intake_kind" :label="__('service::field.intake_kind')" :options="$kindOptions"
                             :selected="old('intake_kind', $v['kind'] ?? JobCard::OUTSIDE)" required />
            </div>
        </section>

        @include('service::job.partials.custom-fields')

        {{-- ৪ · সাথে যা দিলেন, বাইরের অবস্থা --}}
        <section data-boxed class="{{ $box }}">
            <div class="grid gap-4 lg:grid-cols-2">
                <fieldset>
                    <legend class="mb-2 font-semibold">{{ __('service::field.accessories') }}</legend>
                    <div class="flex flex-wrap gap-x-4">
                        @foreach (JobCard::ACCESSORIES as $a)
                            <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                                <input type="checkbox" name="accessories[]" value="{{ $a }}" @checked(in_array($a, old('accessories', []), true))
                                       class="size-4 rounded-(--radius-field) border-(--color-border)">
                                {{ __('service::field.accessory_is.'.$a) }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="mb-2 font-semibold">{{ __('service::field.conditions') }}</legend>
                    <div class="flex flex-wrap gap-x-4">
                        @foreach (JobCard::CONDITIONS as $c)
                            <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                                <input type="checkbox" name="conditions[]" value="{{ $c }}" @checked(in_array($c, old('conditions', []), true))
                                       class="size-4 rounded-(--radius-field) border-(--color-border)">
                                {{ __('service::field.condition_is.'.$c) }}
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.voids_hint') }}</p>
                </fieldset>
            </div>
            {{-- ⭐ ফাঁক ১৬২ — দাগ-ফাটল কোথায় (জায়গা × চিহ্ন) --}}
            <fieldset class="mt-3" data-condition-zones>
                <legend class="mb-2 font-semibold">{{ __('service::field.condition_zones') }}</legend>
                <div class="overflow-x-auto">
                    <table class="text-sm">
                        <thead><tr>
                            <th class="px-2 py-1 text-start text-xs font-medium text-(--color-ink-muted)">{{ __('service::field.zone') }}</th>
                            @foreach (JobCard::ZONE_MARKS as $mark)
                                <th class="px-2 py-1 text-xs font-medium text-(--color-ink-muted)">{{ __('service::field.zone_mark_is.'.$mark) }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach (JobCard::ZONES as $zone)
                                <tr class="border-t border-(--color-border)">
                                    <td class="px-2 py-1">{{ __('service::field.zone_is.'.$zone) }}</td>
                                    @foreach (JobCard::ZONE_MARKS as $mark)
                                        <td class="px-2 py-1 text-center">
                                            <input type="checkbox" name="condition_zones[{{ $zone }}][]" value="{{ $mark }}" class="size-4"
                                                   aria-label="{{ __('service::field.zone_is.'.$zone) }} — {{ __('service::field.zone_mark_is.'.$mark) }}"
                                                   @checked(in_array($mark, (array) (old('condition_zones')[$zone] ?? []), true))>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </fieldset>
            <label for="condition_note" class="mt-3 block text-sm font-medium">{{ __('service::field.condition_note') }}</label>
            <textarea id="condition_note" name="condition_note" rows="2" class="{{ $area }}">{{ old('condition_note') }}</textarea>
        </section>

        {{-- ৫ · জমার আগের পরীক্ষা --}}
        <section data-boxed class="{{ $box }}">
            <h2 class="mb-3 font-semibold">{{ __('service::field.pre_checks') }}</h2>
            <div class="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @foreach (JobCard::PRE_CHECKS as $check)
                    <x-ui.select name="pre_checks[{{ $check }}]" :id="'pre_check_'.$check" :label="__('service::field.check_is.'.$check)"
                                 :options="collect(JobCard::CHECK_RESULTS)->mapWithKeys(fn ($r) => [$r => __('service::field.result_is.'.$r)])->all()"
                                 :selected="$checks[$check] ?? 'untested'" />
                @endforeach
            </div>
        </section>

        {{-- ৬ · সমস্যা, পাসকোড, খরচ --}}
        <section data-boxed class="{{ $box }}">
            <label for="problem" class="block text-sm font-medium">{{ __('service::field.problem') }} <span aria-hidden="true">*</span></label>
            <textarea id="problem" name="problem" rows="3" required class="{{ $area }}">{{ old('problem', $from['problem'] ?? null) }}</textarea>
            {{-- ⭐ ফাঁক ১০০ — জমার সময়ের ছবি (দাগ-ফাটলের প্রমাণ) --}}
            @php($photoRequired = (bool) app(\App\Core\Services\SettingsService::class)->get('service.intake_photo_required', false))
            <label for="intake_photos" class="mt-3 block text-sm font-medium">{{ __('service::field.intake_photos') }}@if ($photoRequired) <span aria-hidden="true">*</span>@endif</label>
            <input id="intake_photos" type="file" name="intake_photos[]" accept="image/jpeg,image/png,image/webp" capture="environment" multiple data-intake-photos-input @required($photoRequired)
                   class="mt-1 block w-full text-sm">
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.intake_photos_hint') }}</p>
            @error('intake_photos')<p class="mt-1 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
            @error('intake_photos.*')<p class="mt-1 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
            {{-- ⭐ S6 ধাপ ৪ — CRM-এর টিকিট থেকে এলে উৎস সঙ্গে যায় --}}
            @if (old('source', $from['source'] ?? null))
                <input type="hidden" name="source" value="{{ old('source', $from['source'] ?? null) }}">
                <input type="hidden" name="source_ref" value="{{ old('source_ref', $from['source_ref'] ?? null) }}">
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.from_source.'.old('source', $from['source'] ?? null)) }}: {{ old('source_ref', $from['source_ref'] ?? null) }}</p>
            @endif

            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.select name="passcode_kind" :label="__('service::field.passcode_kind')"
                             :options="collect(JobCard::PASSCODE_KINDS)->mapWithKeys(fn ($k) => [$k => __('service::field.passcode_kind_is.'.$k)])->all()"
                             :selected="old('passcode_kind', 'pin')" />
                <x-ui.field name="passcode" type="password" :label="__('service::field.passcode')" :hint="__('service::field.passcode_hint')" />
                <x-ui.field name="estimate_amount" type="number" numeric :label="__('service::field.estimate_amount')"
                            :value="old('estimate_amount', $from['estimate'] ?? null)" :hint="__('service::field.estimate_hint')" />
                {{-- ⭐ ফাঁক ৬৬ — এত টাকার মধ্যে হলে ফোন না করেই সারানো --}}
                <x-ui.field name="preapproved_limit" type="number" numeric :label="__('service::field.preapproved_limit')"
                            :value="old('preapproved_limit')" :hint="__('service::field.preapproved_hint')" />
                <x-ui.field name="promised_on" type="date" :label="__('service::field.promised_on')" :value="old('promised_on')" />
                {{-- ⭐ ফাঁক ৫৪ — গ্রাহকের SMS কোন ভাষায় --}}
                <x-ui.select name="sms_locale" :label="__('service::field.sms_locale')" placeholder="{{ __('service::field.sms_locale_default') }}"
                             :options="['bn' => 'বাংলা', 'en' => 'English']" :selected="old('sms_locale')" />
                {{-- ⭐ ফাঁক ১৩৭ — কোথা থেকে চিনলেন --}}
                <x-ui.select name="heard_from" :label="__('service::field.heard_from')" placeholder="—"
                             :options="collect(\App\Modules\Service\Models\JobCard::HEARD_FROM)->mapWithKeys(fn ($k) => [$k => __('service::field.heard_from_is.'.$k)])->all()" :selected="old('heard_from')" />
            </div>
            <label class="mt-2 flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                <input type="checkbox" name="express" value="1" @checked(old('express')) class="size-4 rounded-(--radius-field) border-(--color-border)">
                {{ __('service::field.express') }}
            </label>
        </section>

        {{-- ৭ · শর্তাবলি --}}
        <section data-boxed class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('service::field.terms') }}</h2>
            <p class="whitespace-pre-line text-sm text-(--color-ink-muted)">{{ $terms }}</p>
            <label class="mt-2 flex min-h-(--spacing-touch) items-center gap-2 text-sm font-medium">
                <input type="checkbox" name="terms_accepted" value="1" required @checked(old('terms_accepted'))
                       class="size-4 rounded-(--radius-field) border-(--color-border)">
                {{ __('service::field.terms_accepted') }}
            </label>
            {{-- ⭐ ফাঁক ৪৩ — ডেটার কথা --}}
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

            {{-- ⭐ ফাঁক ১৩৮ — ব্যাটারির স্বাস্থ্য জমার সময় (ঐচ্ছিক) --}}
            <div class="mt-3 grid gap-3 sm:grid-cols-4" data-battery-in>
                <x-ui.field type="number" name="battery_in" :label="__('service::field.battery_in')" :value="old('battery_in')" min="0" max="100" />
                <x-ui.field type="number" name="cycles_in" :label="__('service::field.cycles_in')" :value="old('cycles_in')" min="0" max="9999" />
            </div>

            {{-- ⭐ ফাঁক ১১২ — অ্যাক্টিভেশন-লক (iCloud/Google FRP) --}}
            <fieldset class="mt-3" data-activation-lock>
                <legend class="text-sm font-medium">{{ __('service::field.activation_lock') }}</legend>
                <div class="mt-1 flex flex-wrap gap-x-4">
                    @foreach (JobCard::ACTIVATION_LOCKS as $l)
                        <label class="flex min-h-(--spacing-touch) items-center gap-2 text-sm">
                            <input type="radio" name="activation_lock" value="{{ $l }}" @checked(old('activation_lock') === $l) class="size-4 border-(--color-border)">
                            {{ __('service::field.activation_lock_is.'.$l) }}
                        </label>
                    @endforeach
                </div>
                <p class="text-xs text-(--color-ink-muted)">{{ __('service::field.activation_lock_hint') }}</p>
                @error('activation_lock')<p class="text-xs text-(--color-danger)">{{ $message }}</p>@enderror
            </fieldset>

            {{-- ⭐ ফাঁক ২০ — জমার সই: অবস্থা, আনুষঙ্গিক আর শর্ত মেনে নেওয়া --}}
            <div x-data="signaturePad" class="mt-3" data-intake-signature>
                <x-ui.field name="intake_signer" :label="__('service::field.signer_name')" :value="old('intake_signer')" />
                <p class="mt-2 text-sm font-medium">{{ __('service::field.intake_signature') }}@if ($signRequired) <span class="text-(--color-danger)">*</span>@endif</p>
                <canvas x-ref="pad" class="mt-1 h-40 w-full touch-none rounded-(--radius-field) border border-(--color-border) bg-white"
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
