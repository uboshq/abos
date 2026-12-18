<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\ConsentRecorder;
use App\Core\Support\CompanyContext;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Customer\Models\Customer;

/**
 * ক্রেতার নিজের মুখে বলা "হ্যাঁ/না" CRM-এর সম্মতির খাতায় ([[ConsentRecorder]]; কমার্স D6 — দোকানের চেকআউট আর অ্যাকাউন্ট পাতা)।
 *
 * ⭐ খাতা একটাই — [[ConsentRegister::record()]]: গ্রাহকের শাখায়, নতুন সারি, উৎস 'form', প্রমাণ দোকানের লেখা।
 * ⓘ CRM বন্ধ থাকলে canRecord() = false — দোকান তখন হ্যাঁ/না-র ঘরই দেখায় না।
 * ⓘ অতিথির পথ (লগইন নেই) — তাই গ্রাহক খোঁজা দেয়াল সরিয়ে, আর লেখক কেউ নন।
 * ⓘ গ্রাহক না মিললে বা পথ অচেনা হলে কিছুই লেখা হয় না — অন্য কারো খাতায় ভুল "হ্যাঁ" বসার চেয়ে না-লেখা ভালো।
 */
final class CrmConsentRecorder implements ConsentRecorder
{
    public function __construct(
        private readonly ConsentRegister $register,
        private readonly ModulesOn $modules,
    ) {}

    public function canRecord(): bool
    {
        return $this->modules->on('crm');
    }

    public function record(int $customerId, string $channel, bool $yes, string $proof, bool $byStaff = false): void
    {
        $road = match ($channel) {
            'sms' => ConsentChannel::SMS,
            'email' => ConsentChannel::EMAIL,
            default => null,
        };
        if ($road === null || ! $this->canRecord()) {
            return;
        }

        /* ⛔ চলতি কোম্পানির গ্রাহক — অন্য কোম্পানির id দিলে কিছুই লেখা হয় না (abos-64) */
        $customer = Customer::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->find($customerId);
        if ($customer === null) {
            return;
        }

        $this->register->record(
            channel: $road,
            state: $yes ? ConsentState::OPT_IN : ConsentState::OPT_OUT,
            source: $byStaff ? ConsentSource::BY_HAND : ConsentSource::FORM,
            customer: $customer,
            proof: mb_substr(trim($proof), 0, 1000) ?: null,
            saidByTheCustomer: ! $byStaff,
        );
    }
}
