<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerConsent;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Crm\Support\ModulesOn;
use App\Modules\Customer\Models\Customer;

/**
 * CRM-এর সম্মতির খাতা অন্য মডিউলের জন্য ([[CustomerConsent]]; কমার্সের কার্ট-রিমাইন্ডার CRM-এর "না" মানে)।
 *
 * ⭐ খাতা একটাই — [[ConsentRegister::standing()]]: এই গ্রাহক, শাখাপিছু, এই পথে বা "সব পথে" শেষ কথা।
 * ⓘ CRM বন্ধ থাকলে, গ্রাহক না মিললে বা পথ অচেনা হলে null ("জানা নেই") — তখন পাঠানেওয়ালা নিজের জায়গার স্পষ্ট সম্মতি দেখে।
 * ⛔ "না" (opt_out) মানে false — কোনো অবস্থাতেই পাঠানো নয়।
 */
final class CrmCustomerConsent implements CustomerConsent
{
    public function __construct(
        private readonly ConsentRegister $register,
        private readonly ModulesOn $modules,
    ) {}

    public function allows(int $customerId, string $channel): ?bool
    {
        $road = match ($channel) {
            'sms' => ConsentChannel::SMS,
            'email' => ConsentChannel::EMAIL,
            'whatsapp' => ConsentChannel::WHATSAPP,
            default => null,
        };
        if ($road === null || ! $this->modules->on('crm')) {
            return null;
        }
        /* ⓘ পাহারা, তালিকা নয় — দেয়াল সরিয়ে পড়া, যাতে অতিথির (দোকানের) পথেও গ্রাহকের "না" হারায় না */
        $customer = Customer::query()->withoutGlobalScopes()->find($customerId);
        if ($customer === null) {
            return null;
        }

        return match ($this->register->standing($customer, $road)?->state) {
            ConsentState::OPT_IN => true,
            ConsentState::OPT_OUT => false,
            default => null,
        };
    }
}
