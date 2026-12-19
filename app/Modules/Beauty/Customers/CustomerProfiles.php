<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Customers;

use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Beauty\Models\FamilyMember;
use App\Modules\Beauty\Models\ProfileConsent;
use App\Modules\Beauty\Models\ProfileMerge;
use App\Modules\Beauty\Models\Wallet;
use App\Modules\Customer\Models\Customer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিউটির এক প্রোফাইল (নকশা §0, CRM-এর অংশ) — দুটো প্রোফাইল এক করা, পরিবারের অ্যাকাউন্ট, আর বার্তার সম্মতি।
 *
 * ⛔ মেলানো কেবল বিউটির নিজের টেবিলে: বুকিং, অপেক্ষা, টোকেন, চিকিৎসার সম্মতি, প্যাকেজ, সদস্যপদ, ওয়ালেট, পরিবার,
 *    রঙের ইতিহাস, মতামত, অফার, পে-লিংক, ওয়েব-অর্ডার, নবায়ন; আর প্রোফাইল (এলার্জি) মেলে, হারায় না।
 *    গ্রাহকের সারি, বিক্রি, বাকি আর খাতা যেমন ছিল তেমন — "প্রতি শাখায় আলাদা গ্রাহক" নিয়ম ছোঁয়া হয় না।
 * ⓘ শুধু-নতুন-সারির খাতা (আগাম ব্যবহার, সম্মতি) সরে না: সেগুলো যা ঘটেছিল তার সাক্ষী।
 */
final class CustomerProfiles
{
    /** বিউটির যে টেবিলগুলোর `customer_id` সরে — নতুন টেবিল এলে এখানে। */
    public const MOVES = ['bw_appointments', 'bw_waitlist', 'bw_queue_tickets', 'bw_consents', 'bw_packages', 'bw_memberships',
        'bw_colour_formulas', 'bw_reviews', 'bw_retention_offers', 'bw_retention_sends', 'bw_pay_links', 'bw_web_orders',
        'bw_membership_renewals'];

    /** ⓘ দুটো প্রোফাইলের লেখা জোড়ার মাঝে */
    private const JOIN = '; ';

    /**
     * `$dropId`-এর বিউটির সব কিছু `$keepId`-তে; ওয়ালেটের বাকি জের রেখে-দেওয়াটার ওয়ালেটে। একবারই (একটা প্রোফাইল একবার মেশে)।
     *
     * @return array<string, int> কোন টেবিলে কয়টা সারি সরল
     */
    public function merge(int $keepId, int $dropId, User $by, string $reason): array
    {
        if (! $by->can('beauty.customer.merge')) {
            throw new AuthorizationException;
        }

        $reason = trim($reason);
        $this->mustBe($keepId !== $dropId, 'customer', 'merge_same');
        $this->mustBe($reason !== '', 'reason', 'merge_reason');

        return DB::transaction(function () use ($keepId, $dropId, $by, $reason): array {
            // ⓘ দুটোই এই কোম্পানির (মডেলের দেয়াল), ছোট id আগে তালা — দুজন উল্টো দিকে মেলালেও আটকে যায় না
            $ids = [$keepId, $dropId];
            sort($ids);
            $found = Customer::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $this->mustBe(count($found) === 2, 'customer', 'merge_unknown');
            $this->mustBe(! ProfileMerge::query()->whereIn('merged_customer_id', $ids)->exists(), 'customer', 'merge_already');

            $company = (int) CompanyContext::id();
            $moved = [];

            foreach (self::MOVES as $table) {
                $moved[$table] = DB::table($table)->where('company_id', $company)->where('customer_id', $dropId)
                    ->update(['customer_id' => $keepId, 'updated_at' => now()]);
            }

            $moved['bw_customer_profiles'] = $this->mergeProfile($keepId, $dropId);
            $moved['bw_wallets'] = $this->mergeWallets($keepId, $dropId);
            $moved['bw_family_members'] = $this->mergeFamily($keepId, $dropId);

            ProfileMerge::query()->create([
                'kept_customer_id' => $keepId, 'merged_customer_id' => $dropId, 'moved' => $moved,
                'reason' => mb_substr($reason, 0, 255), 'merged_by' => $by->id,
            ]);

            return $moved;
        });
    }

    /** মেশানো প্রোফাইল হলে যেটায় মিশেছে তার id, নইলে নিজেরটাই। */
    public function current(int $customerId): int
    {
        for ($i = 0; $i < 5; $i++) {
            $next = ProfileMerge::query()->where('merged_customer_id', $customerId)->value('kept_customer_id');

            if ($next === null) {
                break;
            }
            $customerId = (int) $next;
        }

        return $customerId;
    }

    /** পরিবারে একজনকে যোগ (বা অনুমতি বদল) — প্রধানের আগাম জিনিস তিনি ব্যবহার করতে পারবেন কি না। */
    public function addFamily(int $headId, int $memberId, ?string $relation, bool $mayUse, User $by): FamilyMember
    {
        if (! $by->can('beauty.customer.family')) {
            throw new AuthorizationException;
        }

        $this->mustBe($headId !== $memberId, 'member', 'family_self');
        $this->mustBe(Customer::query()->whereKey([$headId, $memberId])->count() === 2, 'member', 'merge_unknown');

        return DB::transaction(function () use ($headId, $memberId, $relation, $mayUse, $by): FamilyMember {
            $row = FamilyMember::query()->where('head_customer_id', $headId)->where('member_customer_id', $memberId)->lockForUpdate()->first()
                ?? new FamilyMember(['head_customer_id' => $headId, 'member_customer_id' => $memberId, 'created_by' => $by->id]);
            $row->fill(['relation' => $relation !== null ? mb_substr(trim($relation), 0, 20) : null, 'may_use' => $mayUse])->save();

            return $row;
        });
    }

    public function removeFamily(int $headId, int $memberId, User $by): void
    {
        if (! $by->can('beauty.customer.family')) {
            throw new AuthorizationException;
        }

        FamilyMember::query()->where('head_customer_id', $headId)->where('member_customer_id', $memberId)->get()->each->delete();
    }

    /** সম্মতির নতুন সারি — মত বদলালে আরেকটা সারি, আগেরটা থাকে। */
    public function consent(int $customerId, string $channel, bool $granted, string $source, ?int $branchId, ?int $by): ProfileConsent
    {
        $this->mustBe(in_array($channel, ProfileConsent::CHANNELS, true), 'channel', 'consent_channel');
        $this->mustBe(in_array($source, ProfileConsent::SOURCES, true), 'source', 'consent_source');
        $this->mustBe(Customer::query()->whereKey($customerId)->exists(), 'customer', 'merge_unknown');

        return ProfileConsent::query()->create([
            'customer_id' => $this->current($customerId), 'channel' => $channel, 'granted' => $granted,
            'source' => $source, 'branch_id' => $branchId, 'recorded_by' => $by,
        ]);
    }

    /** এই পথে বার্তা পাঠানো যায় কি — সবচেয়ে নতুন সারি "হ্যাঁ" হলে তবেই; কিছু না বলা মানে "না"। */
    public function may(int $customerId, string $channel): bool
    {
        return (bool) ProfileConsent::query()->where('customer_id', $this->current($customerId))->where('channel', $channel)
            ->orderByDesc('id')->value('granted');
    }

    /**
     * ⛔ নিরাপত্তা: এলার্জি আর গোপন নোট কখনো হারায় না — দুটো জোড়া (একই লেখা হলে একবার); প্যাচ টেস্ট যেটা নতুন;
     * বাকি ঘরে রেখে-দেওয়াটার মান, খালি হলে মেশানোটার। প্রোফাইল গ্রাহক-প্রতি একটা (`bwcp_customer_uq`), তাই সরানো নয়, মেলানো।
     * ⓘ মেশানোটার সারি যেমন ছিল থাকে (সাক্ষী); কার্ড [[current()]] দিয়ে রেখে-দেওয়াটাই পড়ে।
     */
    private function mergeProfile(int $keepId, int $dropId): int
    {
        $drop = CustomerProfile::query()->where('customer_id', $dropId)->lockForUpdate()->first();

        if ($drop === null) {
            return 0;
        }

        $keep = CustomerProfile::query()->where('customer_id', $keepId)->lockForUpdate()->first();

        if ($keep === null) {
            $drop->forceFill(['customer_id' => $keepId])->save();

            return 1;
        }

        $attrs = [
            'allergies' => $this->joined($keep->allergies, $drop->allergies, 500),
            'sensitive_note' => $this->joined($keep->sensitive_note, $drop->sensitive_note, 1000),
            'preferences' => $this->filled($keep->preferences) ? $keep->preferences : $drop->preferences,
            'favourite_professional_id' => $keep->favourite_professional_id ?? $drop->favourite_professional_id,
        ];

        $keepTest = $keep->patch_test_on?->toDateString();
        $dropTest = $drop->patch_test_on?->toDateString();

        if ($dropTest !== null && ($keepTest === null || strcmp($dropTest, $keepTest) > 0)) {
            $attrs['patch_test_on'] = $dropTest;
            $attrs['patch_test_result'] = $drop->patch_test_result;
        }

        $keep->forceFill($attrs)->save();

        return 1;
    }

    /** দুটো লেখা জোড়া — একটা খালি হলে অন্যটা; একটার ভেতরে অন্যটা থাকলে (বড়-ছোট হাতের অক্ষর বাদে) বড়টা একবার। */
    private function joined(?string $keep, ?string $drop, int $max): ?string
    {
        $keep = $this->filled($keep) ? trim((string) $keep) : null;
        $drop = $this->filled($drop) ? trim((string) $drop) : null;

        if ($keep === null || $drop === null) {
            return $keep ?? $drop;
        }

        if (str_contains(mb_strtolower($keep), mb_strtolower($drop))) {
            return $keep;
        }

        if (str_contains(mb_strtolower($drop), mb_strtolower($keep))) {
            return $drop;
        }

        return mb_substr($keep.self::JOIN.$drop, 0, $max);
    }

    private function filled(?string $text): bool
    {
        return $text !== null && trim($text) !== '';
    }

    /**
     * গ্রাহক এই পথ নিজে বন্ধ করেছেন কি — বিউটির সবচেয়ে নতুন সারি "না", কিংবা CRM-এর খাতায় "না" ([[CustomerConsent]])।
     * ⓘ [[may()]]-এর উল্টো নয়: কিছু না বলা মানে বিজ্ঞাপন নয়, কিন্তু সেবার খবর (মতামত, নবায়ন) যায়; কেবল স্পষ্ট "না" থামায়।
     */
    public function optedOut(int $customerId, string $channel): bool
    {
        $id = $this->current($customerId);
        $last = ProfileConsent::query()->where('customer_id', $id)->where('channel', $channel)->orderByDesc('id')->value('granted');
        if ($last !== null && ! (bool) $last) {
            return true;
        }

        return app(\App\Core\Contracts\CustomerConsent::class)->allows($id, $channel) === false;
    }

    /** ওয়ালেট কোম্পানিতে একটাই: রেখে-দেওয়াটার না থাকলে সরে; দুটো থাকলে মেশানোটার বাকি জের রেখে-দেওয়াটায়, মেশানোটা বন্ধ। */
    private function mergeWallets(int $keepId, int $dropId): int
    {
        $drop = Wallet::query()->where('customer_id', $dropId)->lockForUpdate()->first();

        if ($drop === null) {
            return 0;
        }

        $keep = Wallet::query()->where('customer_id', $keepId)->lockForUpdate()->first();

        if ($keep === null) {
            $drop->forceFill(['customer_id' => $keepId])->save();

            return 1;
        }

        // ⓘ একই দায়ের খাত (২১৫১) — খাতায় কিছু বসে না, কেবল কোন ওয়ালেটে জের
        $left = bcsub((string) $drop->loaded, (string) $drop->released, 4);
        $keep->forceFill(['loaded' => bcadd((string) $keep->loaded, $left, 4)])->save();
        $drop->forceFill(['loaded' => bcadd((string) $drop->released, '0', 4), 'state' => 'merged'])->save();

        return 1;
    }

    /** পরিবারের সারি রেখে-দেওয়াটার নামে; নিজের সাথে নিজে বা দুবার একই জোড়া হলে বাদ। */
    private function mergeFamily(int $keepId, int $dropId): int
    {
        $n = 0;

        foreach (FamilyMember::query()->where('head_customer_id', $dropId)->orWhere('member_customer_id', $dropId)->lockForUpdate()->get() as $row) {
            $head = (int) $row->head_customer_id === $dropId ? $keepId : (int) $row->head_customer_id;
            $member = (int) $row->member_customer_id === $dropId ? $keepId : (int) $row->member_customer_id;
            $twin = FamilyMember::query()->where('head_customer_id', $head)->where('member_customer_id', $member)->whereKeyNot($row->id)->exists();

            if ($head === $member || $twin) {
                $row->delete();
            } else {
                $row->forceFill(['head_customer_id' => $head, 'member_customer_id' => $member])->save();
            }
            $n++;
        }

        return $n;
    }

    private function mustBe(bool $ok, string $field, string $key): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$field => __('beauty::profile.'.$key)]);
        }
    }
}
