<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\SettingsService;
use App\Modules\Commerce\Models\PaymentGateway;

/**
 * ⭐ নতুন ক্রেতা কি আদৌ অর্ডার দিতে পারবেন — CO, 20 Dec 2026 (ডেমো হাঁটায় পাওয়া)।
 *
 * ⓘ চালু অনলাইন gateway না থাকলে দোকানে টাকার পথ কেবল ক্যাশ অন ডেলিভারি; নিয়ম ক-তে (বা "সবসময়") COD বাকির সীমায় মাপা হয়,
 *   আর নতুন ক্রেতার শুরুর সীমা ([[WebBuyers::startingLimit()]]) 0 হলে প্রতিটা নতুন ক্রেতার অর্ডার ফেরে। দোকানের তালিকা আর
 *   দোকানের পাতায় তখন সতর্কতা — কিছু আটকায় না, শুধু জানায়।
 */
final class NewBuyerReadiness
{
    public function __construct(private readonly SettingsService $settings, private readonly WebBuyers $buyers) {}

    public function newBuyersCannotOrder(): bool
    {
        if ($this->settings->get('commerce.online_credit_rule', 'prepaid_free') === 'never') {
            return false;
        }

        if ($this->buyers->startingLimit() !== null) {
            return false;
        }

        return ! PaymentGateway::query()->where('is_active', true)->whereIn('gateway', OnlinePayments::DRIVERS)->exists();
    }
}
