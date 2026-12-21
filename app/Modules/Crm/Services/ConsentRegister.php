<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Crm\Models\ContactConsent;
use App\Modules\Crm\Support\ConsentChannel;
use App\Modules\Crm\Support\ConsentSource;
use App\Modules\Crm\Support\ConsentState;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * কে কোন পথে প্রচারের বার্তা চান না, বা চান (CRM ধাপ C1; NEXUS V609 crm_contact_consents)।
 *
 * ⭐ নিয়ম:
 *  - প্রতিটা কথা নতুন সারি। একই পথে সবচেয়ে নতুন সারিটাই মানা হয়। "সব পথ" (ALL)-এর সারিও প্রতিটা পথের ওপর খাটে।
 *  - "না" শুধু **প্রচার** থামায়। বিল, আদায়ের রসিদ, ডেলিভারি আর বাকির কথা ([[mayTell()]], service) যেতেই থাকে।
 *  - কোম্পানি আগে-হ্যাঁ চাইলে (`$strictOptIn`), কোনো সারি না থাকলে প্রচার যায় না; নইলে যায়।
 *  - গ্রাহক-ID আর ফোন/মেইল দুটো দিয়েই খোঁজা হয়: গ্রাহক হওয়ার আগে একটা নম্বর "না" বলে থাকলে সেটাও মানা হয়।
 *
 * ⛔ শাখার নিয়ম (মালিক, ১২ ডিসেম্বর): ফোন বা মেইল ধরে খোঁজা হয় **এই গ্রাহকের শাখার ভেতরেই**। অন্য শাখায় একই নম্বরের
 * "না" এখানে খাটে না — সেখানে সে অন্য গ্রাহক, অন্য হিসাব।
 */
final class ConsentRegister
{
    public function record(
        ConsentChannel $channel,
        ConsentState $state,
        ConsentSource $source,
        ?Customer $customer = null,
        ?int $branchId = null,
        ?string $phone = null,
        ?string $email = null,
        ?string $proof = null,
        ?string $reason = null,
        ?int $recordedBy = null,
        ?CarbonImmutable $saidAt = null,
        /* ⓘ মানুষটা নিজে বললেন (দোকান, ফর্ম) — কোনো কর্মী লেখক নন, লগইন থাকলেও */
        bool $saidByTheCustomer = false,
    ): ContactConsent {
        $branchId = $customer?->branch_id !== null ? (int) $customer->branch_id : $branchId;
        /*
         * ⛔ কোম্পানি-জোড়া গ্রাহক (branch_id null — ডেমোর সবাই, শাখা ছাড়া খোলা যেকোনো গ্রাহক): আগে এখানে ছুড়ত, ফলে দোকানের
         * চেকআউটে "অফার চাই" বা সম্মতির ফাইল নামানো ভেঙে পড়ত (rt21v2, 21 Dec 2026)। কথাটা গ্রাহক-ID ধরেই খাটে
         * ([[standing()]]), তাই সারিটা হাতের শাখায় রাখা হয় — নইলে কোম্পানির মূল শাখায়।
         */
        if ($branchId === null && $customer !== null) {
            $branchId = CompanyContext::branchId()
                ?? Company::query()->find($customer->company_id)?->defaultBranch()?->id;
            $branchId = $branchId !== null ? (int) $branchId : null;
        }
        if ($branchId === null) {
            throw new InvalidArgumentException('A consent belongs to one branch: give the customer or the branch.');
        }

        $phone = self::phone($phone ?? $customer?->phone);
        $email = self::email($email ?? $customer?->email);
        if ($customer === null && $phone === null && $email === null) {
            throw new InvalidArgumentException('A consent needs a customer, a phone or an email.');
        }

        return ContactConsent::query()->create([
            'branch_id' => $branchId,
            'customer_id' => $customer?->getKey(),
            'phone' => $phone,
            'email' => $email,
            'channel' => $channel,
            'state' => $state,
            'source' => $source,
            'proof' => $proof,
            'reason' => $reason,
            'said_at' => $saidAt ?? CarbonImmutable::now(),
            'recorded_by' => $saidByTheCustomer ? null : ($recordedBy ?? auth()->id()),
        ]);
    }

    /** ⓘ এই পথে এখন যে কথা খাটে, না থাকলে null। */
    public function standing(Customer $customer, ConsentChannel $channel): ?ContactConsent
    {
        $phone = self::phone($customer->phone);
        $email = self::email($customer->email);
        $branchId = $customer->branch_id;

        /* ⓘ এটা পাহারা, তালিকা নয়: ডিলারের দেয়াল সরিয়ে পড়া হয়, যাতে নম্বর-ধরা "না" (গ্রাহক-ID ছাড়া) কেউ না হারায়। */
        return ContactConsent::query()->withoutGlobalScope(ContactConsent::DEALER_WALL)
            ->whereIn('channel', [$channel->value, ConsentChannel::ALL->value])
            ->where(function (Builder $q) use ($customer, $phone, $email, $branchId) {
                $q->where('customer_id', $customer->getKey());
                if ($branchId !== null && ($phone !== null || $email !== null)) {
                    $q->orWhere(function (Builder $q) use ($phone, $email, $branchId) {
                        $q->where('branch_id', $branchId)->where(function (Builder $q) use ($phone, $email) {
                            if ($phone !== null) {
                                $q->orWhere('phone', $phone);
                            }
                            if ($email !== null) {
                                $q->orWhere('email', $email);
                            }
                        });
                    });
                }
            })
            ->orderByDesc('said_at')->orderByDesc('id')
            ->first();
    }

    /** ⭐ এই পথে প্রচারের বার্তা পাঠানো যায় কি। */
    public function mayPromote(Customer $customer, ConsentChannel $channel, bool $strictOptIn = false): bool
    {
        $word = $this->standing($customer, $channel);

        if ($word === null) {
            return ! $strictOptIn;
        }

        return $word->state === ConsentState::OPT_IN;
    }

    /**
     * ⓘ যেকোনো বার্তা: `promotion` হলে সম্মতি দেখা হয়, `service` (বিল, রসিদ, ডেলিভারি, বাকি) সবসময় যায়।
     */
    public function mayTell(Customer $customer, ConsentChannel $channel, string $purpose, bool $strictOptIn = false): bool
    {
        return $purpose === 'service' || $this->mayPromote($customer, $channel, $strictOptIn);
    }

    /** ⓘ শুধু অঙ্ক; +880/880 সামনে থাকলে বাদ দিয়ে দেশের ১১ অঙ্কে আনা হয়, যাতে একই নম্বর দুই রূপে না থাকে। */
    public static function phone(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';
        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            $digits = substr($digits, 2);
        }

        return $digits === '' ? null : $digits;
    }

    public static function email(?string $raw): ?string
    {
        $email = strtolower(trim((string) $raw));

        return $email === '' ? null : $email;
    }
}
