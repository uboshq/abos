<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Requests;

use App\Core\Support\PhoneInput;
use App\Modules\Inventory\Support\Imei;
use App\Modules\Service\Models\JobCard;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ⓘ জব কার্ডের ফর্ম। ⛔ ১৫ অঙ্কের IMEI Luhn মেলাতে হবে ([[Imei::valid()]]) — ভুল এক অঙ্কে অন্য যন্ত্রের ওয়ারেন্টি খুলে যেত।
 * ⛔ শর্তাবলি মানা বাধ্যতামূলক — ডেটা হারানোর দায় দোকানের নয়, এটা গ্রাহক জেনে দেন (পরিকল্পনার অংশ ১)।
 */
class JobCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = fn ($v) => is_string($v) ? (trim($v) === '' ? null : preg_replace('/\s+/', '', trim($v))) : $v;
        $this->merge([
            'imei1' => $clean($this->input('imei1')),
            'imei2' => $clean($this->input('imei2')),
        ]);
    }

    /** @return array<string, mixed> */
    /** @return array<string, string> */
    public function messages(): array
    {
        // ⭐ ফাঁক ২৪৪ — ওয়ারেন্টির কাজে ছবি না থাকলে কেন লাগবে তা বলা
        return in_array($this->input('intake_kind'), [JobCard::BRAND_WARRANTY, JobCard::SHOP_WARRANTY], true)
            ? ['intake_photos.required' => (string) __('service::validation.warranty_proof_needed')] : [];
    }

    public function rules(): array
    {
        $imei = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && preg_match('/^\d{15}$/', $value) === 1 && ! Imei::valid($value)) {
                $fail(__('service::validation.imei_check_digit'));
            }
        };

        return [
            'customer_name' => ['required', 'string', 'max:200'],
            'customer_phone' => ['required', 'string', 'max:30', 'regex:/^[+0-9০-৯ \-]{6,30}$/u'],
            'device_type' => ['required', Rule::in(JobCard::DEVICE_TYPES)],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:120'],
            'imei1' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z]{8,20}$/', $imei],
            'imei2' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z]{8,20}$/', $imei, 'different:imei1'],
            'serial_no' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:40'],
            'intake_kind' => ['nullable', Rule::in(JobCard::KINDS)],
            'express' => ['nullable', 'boolean'],
            'accessories' => ['nullable', 'array'],
            'accessories.*' => [Rule::in(JobCard::ACCESSORIES)],
            'conditions' => ['nullable', 'array'],
            'conditions.*' => [Rule::in(JobCard::CONDITIONS)],
            // ⭐ ফাঁক ১৬২ — জায়গা × চিহ্ন; অচেনা জায়গা ফেরে
            'condition_zones' => ['nullable', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_array($value) && array_diff(array_keys($value), JobCard::ZONES) !== []) {
                    $fail(__('service::validation.zone_unknown'));
                }
            }],
            'condition_zones.*' => ['array'],
            'condition_zones.*.*' => [Rule::in(JobCard::ZONE_MARKS)],
            'pre_checks' => ['nullable', 'array'],
            'pre_checks.*' => [Rule::in(JobCard::CHECK_RESULTS)],
            'condition_note' => ['nullable', 'string', 'max:2000'],
            'problem' => ['required', 'string', 'max:2000'],
            'passcode_kind' => ['nullable', Rule::in(JobCard::PASSCODE_KINDS)],
            'passcode' => ['nullable', 'string', 'max:60'],
            'estimate_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'preapproved_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999'], // ⭐ ফাঁক ৬৬ — জমার সই ছাড়া নয় (নিচে)
            // ⭐ ফাঁক ৬৭ — যন্ত্রের ধরনের নিজস্ব ঘর (custom[{ধরন}][{key}]); আসল যাচাই ঘরের ইঞ্জিনে ([[JobFields::save()]])
            'custom' => ['nullable', 'array'],
            'custom.*' => ['nullable', 'array', 'max:'.\App\Modules\Service\Services\JobFields::MAX_FIELDS],
            'custom.*.*' => ['nullable', 'max:1000'],
            'promised_on' => ['nullable', 'date', 'after_or_equal:today'],
            'terms_accepted' => ['accepted'],
            // ⭐ ফাঁক ৪৩ — ডেটার কথা (সেটিং `service.data_consent` চালু থাকলে বাধ্যতামূলক)
            'data_backup' => [(bool) app(\App\Core\Services\SettingsService::class)->get('service.data_consent', true) ? 'required' : 'nullable', Rule::in(JobCard::DATA_BACKUP)],
            // ⭐ S6 ধাপ ৪ — CRM-এর টিকিট থেকে এলে কোথা থেকে, কোন নম্বর
            // ⭐ ফাঁক ১০০ — জমার সময়ের ছবি (সেটিং `service.intake_photo_required` চালু হলে অন্তত একটা)
            // ⭐ ফাঁক ২৪৪ — ওয়ারেন্টির কাজে কেনার রসিদ / ওয়ারেন্টি কার্ডের ছবি (সেটিং `service.intake.warranty_proof` চালু হলে)
            'intake_photos' => [(bool) app(\App\Core\Services\SettingsService::class)->get('service.intake_photo_required', false)
                || ((bool) app(\App\Core\Services\SettingsService::class)->get('service.intake.warranty_proof', false)
                    && in_array($this->input('intake_kind'), [JobCard::BRAND_WARRANTY, JobCard::SHOP_WARRANTY], true)) ? 'required' : 'nullable', 'array', 'max:4'],
            // ⓘ কেবল এই চার ধরন (abos-64: .bmp-এ কাজ হয়ে ৫০০); ছবিপ্রতি ৪MB, চারটায় ১৬MB — সার্ভারের post_max_size এর ওপরে রাখতে হবে
            'intake_photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            // ⭐ ফাঁক ২০ — জমার সই (সেটিং `service.intake_signature` চালু হলে বাধ্যতামূলক)
            'intake_signature' => [(bool) app(\App\Core\Services\SettingsService::class)->get('service.intake_signature', false) ? 'required' : 'nullable',
                'required_with:preapproved_limit', // ⭐ ফাঁক ৬৬ — সীমা দিলে সই লাগবেই (abos-64)
                'string', 'max:'.\App\Modules\Service\Services\FieldService::SIGNATURE_MAX,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && $value !== '' && ! \App\Modules\Service\Services\FieldService::isSignature($value)) {
                        $fail(__('service::validation.signature_needed'));
                    }
                }],
            'intake_signer' => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', Rule::in(JobCard::SOURCES)],
            // ⭐ ফাঁক ১৩৭ — কোথা থেকে চিনলেন; সেটিং চালু থাকলে বাধ্যতামূলক
            'heard_from' => [(bool) app(\App\Core\Services\SettingsService::class)->get('service.heard_from_required', false) ? 'required' : 'nullable', Rule::in(JobCard::HEARD_FROM)],
            'source_ref' => ['nullable', 'required_with:source', 'string', 'max:60'],
            'duplicate_ok' => ['nullable', 'boolean'],
            // ⭐ ফাঁক ১১২ — অ্যাক্টিভেশন-লক (iCloud/Google FRP); সেটিং চালু থাকলে ফোন-ট্যাবলেট-ঘড়িতে বাধ্যতামূলক
            'seal_broken' => ['nullable', 'boolean'], // ⭐ ফাঁক ১৩৬
            'battery_in' => ['nullable', 'integer', 'min:0', 'max:100'], // ⭐ ফাঁক ১৩৮
            'cycles_in' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'activation_lock' => [(bool) app(\App\Core\Services\SettingsService::class)->get('service.activation_lock_required', false)
                && in_array(PhoneInput::posted($this, 'device_type'), JobCard::LOCKABLE_TYPES, true) ? 'required' : 'nullable', Rule::in(JobCard::ACTIVATION_LOCKS)],
            'sms_locale' => ['nullable', Rule::in(JobCard::SMS_LOCALES)], // ⭐ ফাঁক ৫৪
        ];
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৩০ — একই IMEI/সিরিয়ালের কাজ এখনো খোলা থাকলে থামানো (ভুলে দুবার জমা, বা চুরির যন্ত্র)।
     *   ⓘ কাউন্টার জেনে-বুঝে এগোতে চাইলে "তবুও নিন" টিক দেয় — তখন আগের মতোই।
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            // ⭐ ফাঁক ১১২ — চুরি/হারানো তালিকায় থাকা যন্ত্র নেওয়া হয় না ("তবুও নিন" দিয়েও না); তালিকা থেকে সরাতে পারেন ম্যানেজার
            $blocked = \App\Modules\Service\Models\BlockedDevice::matching([$this->input('imei1'), $this->input('imei2'), $this->input('serial_no')]);
            if ($blocked !== null) {
                $field = trim(PhoneInput::posted($this, 'imei1')) !== '' ? 'imei1' : (trim(PhoneInput::posted($this, 'imei2')) !== '' ? 'imei2' : 'serial_no');
                $validator->errors()->add($field, __('service::validation.device_blocked', ['reason' => __('service::field.blocked_reason_is.'.$blocked->reason)]));

                return;
            }
            if ($this->boolean('duplicate_ok')) {
                return;
            }
            $open = JobCard::openWithCodes([$this->input('imei1'), $this->input('imei2'), $this->input('serial_no')]);
            if ($open !== null) {
                $field = trim(PhoneInput::posted($this, 'imei1')) !== '' ? 'imei1' : (trim(PhoneInput::posted($this, 'imei2')) !== '' ? 'imei2' : 'serial_no');
                $validator->errors()->add($field, __('service::validation.device_already_open',
                    ['no' => $open->document_no, 'state' => __('service::field.state_is.'.$open->status)]));
                $validator->errors()->add('duplicate_ok', __('service::validation.device_already_open_hint'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function validatedWithChecks(): array
    {
        $data = $this->validated();
        // ⓘ পরীক্ষার ঘর কেবল চেনা নামগুলো — অচেনা চাবি ফেলে দেওয়া
        $data['pre_checks'] = array_intersect_key($data['pre_checks'] ?? [], array_flip(JobCard::PRE_CHECKS));

        return $data;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return collect(['customer_name', 'customer_phone', 'device_type', 'brand', 'model', 'imei1', 'imei2', 'serial_no', 'color',
            'problem', 'passcode', 'estimate_amount', 'preapproved_limit', 'promised_on', 'terms_accepted', 'intake_kind', 'data_backup', 'battery_in', 'cycles_in'])
            ->mapWithKeys(fn (string $f) => [$f => __('service::field.'.$f)])->all();
    }
}
