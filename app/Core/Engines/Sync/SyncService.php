<?php

declare(strict_types=1);

namespace App\Core\Engines\Sync;

use App\Core\Support\CompanyContext;
use App\Models\SyncChange;
use App\Models\SyncConflict;
use App\Models\SyncDevice;
use App\Models\SyncState;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * অফলাইন সিঙ্কের সব বইখাতা — ডিভাইস, ওয়াটারমার্ক, দুইবার বসা ঠেকানো,
 * আর দ্বন্দ্ব।
 *
 * ── এই শ্রেণিটা কী **নয়** ───────────────────────────────────────────
 * এটা কোনো মডিউলের সংরক্ষণের নিয়ম বদলায় না। একটা অর্ডার কীভাবে বসে
 * সেটা [[SalesOrderService]]-এর কাজ, আর সেটাই থাকে — এখানে কেবল
 * ডিভাইস, কিউ আর দ্বন্দ্বের হিসাবটা মোড়া হয়।
 *
 * কারণটা গুরুত্বপূর্ণ: নিয়মগুলো এখানে আবার লিখলে **ওয়েব আর ফোন দুইটা
 * আলাদা উত্তর দিত**, আর কোনটা সত্যি তা বলার উপায় থাকত না।
 *
 * ── কেন প্রতিটা বদল নিজের লেনদেনে ──────────────────────────────────
 * পুরো ব্যাচকে একটা লেনদেনে মুড়লে একটা খারাপ সারি বাকি ঊনপঞ্চাশটাকেও
 * ফিরিয়ে দিত। সেলসম্যানের দিক থেকে দেখতে হত: সকালের সব অর্ডার আটকে
 * আছে, কারণ একটা দোকান ক্রেডিট সীমা পেরিয়েছে।
 *
 * তাই প্রতিটা বদল আলাদা লেনদেনে, আর প্রতিটার নিজের পরিণতি।
 */
final class SyncService
{
    /** ⓘ ফেরানো সারির ঘরহীন কারণের চাবি — কোনো ঘরে বাঁধা নয় (চাবি নেই, অফলাইনে চলে না, খাতা থামাল); চুক্তি §৭.২ */
    public const NO_FIELD = '_';

    public function __construct(private readonly SyncRegistry $registry) {}

    /**
     * হ্যান্ডসেটটাকে চেনা — প্রতিটা সিঙ্ক কলের শুরুতে।
     *
     * ── ⚠️ কোম্পানি বদলালে ওয়াটারমার্ক শূন্য ────────────────────────
     * একই ফোনে অন্য কোম্পানির কেউ ঢুকলে আগের ওয়াটারমার্ক রেখে দেওয়া
     * মানে: নতুন কোম্পানির ক্যাটালগের যে অংশটা ওই তারিখের আগে বদলেছিল
     * সেটা **কোনোদিন নামত না**। ফোনে তখন আগের কোম্পানির ডেটা বসে
     * থাকত আর নতুনটার অর্ধেক — টেন্যান্টের দেয়ালে একটা ফুটো, যেটা
     * কোনো পর্দায় দেখা যেত না।
     *
     * ফোনের দিকেও একই সিদ্ধান্ত: `ReferenceCache.clearAll()` সাইন-আউটে।
     */
    public function register(
        User $user,
        string $deviceId,
        ?string $appVersion = null,
        ?string $platform = null,
    ): SyncDevice {
        $companyId = CompanyContext::id();

        /*
         * ⚠️ কোম্পানির স্কোপ ছাড়া খোঁজা — আর এটাই এখানকার একমাত্র জায়গা
         * যেখানে সেটা করা হয়।
         *
         * ── কেন, আর কী ভেঙেছিল ──────────────────────────────────────
         * [[BelongsToCompany]] স্বাভাবিকভাবে চলতি কোম্পানির সারিগুলোই
         * দেখায় — যা প্রায় সবখানে ঠিক। কিন্তু ঠিক এখানে **প্রশ্নটাই
         * হলো "এই হ্যান্ডসেট কি অন্য কোম্পানির ছিল"**, আর স্কোপ থাকলে
         * উত্তরটা সবসময় "না" হত: সারিটা দেখাই যেত না।
         *
         * ফল: `first()` null দিত, কোড নতুন সারি বসাতে যেত, আর
         * `device_id`-র unique ইনডেক্সে ধাক্কা খেয়ে **পুরো সিঙ্ক কলটা
         * ৫০০ দিত**। সেলসম্যান কেবল দেখতেন "পাঠানো গেল না", বারবার।
         *
         * ধরা পড়েছে `test_switching_company_on_a_handset_clears_its_watermark`
         * লিখে — কোড পড়ে নয়। ইনডেক্সটা কোম্পানি-নিরপেক্ষ, তাই খোঁজাটাও
         * তা-ই হতে হবে; দুইটার একটা বদলালে অন্যটাও বদলাতে হবে।
         */
        $device = SyncDevice::query()->withoutGlobalScopes()->where('device_id', $deviceId)->first();

        if ($device !== null && (int) $device->company_id !== (int) $companyId) {
            /*
             * স্কোপ ছাড়া মোছা, আর ঠিক একই কারণে: ওয়াটারমার্কগুলো
             * **আগের** কোম্পানির, আর চলতি স্কোপ ওগুলো দেখতেই পায় না।
             *
             * স্কোপসহ লিখলে কোয়েরিটা চলত, কিছুই মুছত না, আর কোনো ভুল
             * দেখাত না — ফোনে আগের কোম্পানির ক্যাটালগ থেকে যেত আর
             * নতুনটার পুরনো অংশ কোনোদিন নামত না। **নীরব ফুটো**, ঠিক
             * যে ধরনেরটা এই প্রকল্প সবচেয়ে ভয় পায়।
             */
            SyncState::query()->withoutGlobalScopes()->where('device_id', $deviceId)->delete();
            $device->company_id = $companyId;
        }

        if ($device === null) {
            $device = new SyncDevice(['device_id' => $deviceId]);
            $device->company_id = $companyId;
        }

        $device->user_id = $user->id;
        $device->app_version = $appVersion;
        $device->platform = $platform;
        $device->last_seen_at = now();
        $device->save();

        return $device;
    }

    /**
     * `POST /sync/{module}/push` — ফোন যা পাঠিয়েছে।
     *
     * ফেরত দেয় প্রতিটা বদলের পরিণতি, **যে ক্রমে এসেছে সেই ক্রমে**।
     * ফোন তবু `changeId` ধরে মেলায়, ক্রম ধরে নয় — দুই পাশ একে অন্যের
     * উপর নির্ভর না করলে একটা পাশ বদলালে অন্যটা ভাঙে না।
     *
     * ⓘ সারি = ফোনের JSON-এর যা-ই এসেছে — নিয়ন্ত্রক কেবল দেখে বাইরেরটা তালিকা কি না ([[SyncController]] array_is_list),
     *   ভেতরের সারি সংখ্যা বা লেখাও হতে পারে; তাই নিচের is_array পরখ সত্যি কাজের।
     *
     * @param  list<mixed>  $rows
     * @return list<array{changeId: string, status: string, message?: string, entityId?: string}>
     */
    public function push(User $user, string $deviceId, string $module, array $rows): array
    {
        $outcomes = [];

        foreach ($rows as $row) {
            /*
             * সারিটা ব্যাখ্যাই করা গেল না — `changeId` ছাড়া ফোনকে
             * কিছু বলার উপায়ও নেই, কারণ সে উত্তর মেলায় ওই চাবি ধরে।
             * তাই যা পাওয়া গেছে তা-ই ফেরত, আর বার্তায় কারণ।
             */
            try {
                $change = PushedChange::fromArray(is_array($row) ? $row : []);
            } catch (ValidationException $refused) {
                $outcomes[] = [
                    'changeId' => is_array($row) && is_string($row['changeId'] ?? null)
                        ? $row['changeId']
                        : '',
                    'status' => SyncChange::REJECTED,
                    'message' => $this->firstMessage($refused),
                    /*
                     * ⭐ ফেরানো সারির একই আকার — ঘর ধরে কারণ (`changeId`, `entityType`, `operation` …), ঘর না জানা গেলে [[NO_FIELD]]
                     * (a4-এর পরখ, 1de6b0897; [[refuse()]]-এর একই চুক্তি)। ⓘ পুরনো `message` থাকে — পুরনো ফোন সেটাই পড়ে।
                     */
                    'errors' => $refused->errors() !== [] ? $refused->errors() : [self::NO_FIELD => [$this->firstMessage($refused)]],
                ];

                continue;
            }

            /*
             * ⛔ একটা সারির অপ্রত্যাশিত ভাঙন বাকিদের আটকায় না (পুরো-ERP অডিট, ফোন; fe, ১০ অক্টোবর ২০২৬;
             * [[OneBadChangeDoesNotHoldTheQueueTest]])।
             *
             * ⚠️ আগে ভাঙনটা ছুঁড়ে দেওয়া হত, তাই গোটা পুশ ৫০০ — আর যে সারি প্রতিবার ভাঙে (একটা বাগ), সে প্রতিবার কিউয়ের মাথায় বসে
             * পরের সব অর্ডার আর আদায় চিরকাল আটকে রাখত। ⓘ এখন ওই সারির **কোনো উত্তর** যায় না — ফোনের চুক্তিতে উত্তরহীন সারি
             * যেমন ছিল তেমনই থাকে, পরের বার আবার যায় (mobile sync_engine.dart: "left exactly as it was, retried next
             * flush")। ⛔ নতুন কোনো অবস্থা (যেমন ERROR) পাঠানো যায় না: আজকের ফোন অচেনা অবস্থাকে "হয়ে গেছে" ধরে সারিটা মুছে
             * ফেলত। ⓘ সারিটা REJECTED-ও লেখা হয় না — সাময়িক ভাঙন চিরকালের "না" নয় ([[applyOne()]]-এর সেই একই কারণ);
             * ভুলটা ত্রুটির খাতায় যায় ([[report()]])।
             */
            try {
                $outcomes[] = $this->applyOne($user, $deviceId, $module, $change);
            } catch (Throwable $failure) {
                report($failure);
            }
        }

        return $outcomes;
    }

    /**
     * একটা বদল — আর এখানেই দুইবার বসা ঠেকে।
     *
     * @return array{changeId: string, status: string, message?: string, entityId?: string}
     */
    private function applyOne(
        User $user,
        string $deviceId,
        string $module,
        PushedChange $change,
    ): array {
        /*
         * আগেই এসেছে কি না — সারিটা ডাটাবেজে খুঁজে।
         *
         * ── কেন আগে দেখা হয়, unique key-র উপর ছেড়ে দেওয়া হয় না ─────
         * দুইটাই লাগে, আলাদা কাজে। এই পড়াটা **স্বাভাবিক** পুনরাবৃত্তি
         * সামলায় — ফোন উত্তর না পেয়ে এক সেকেন্ড পরে আবার পাঠাল — আর
         * ফোনকে আগের পরিণতিটাই ফেরত দেয়, নতুন করে অর্ডার না বসিয়ে।
         *
         * unique key সামলায় **একই মুহূর্তের** দুইটা অনুরোধ, যেখানে
         * দুইজনেই "নেই" দেখে ফেলেছে। ওটা নিচে ধরা হয়।
         */
        // ⛔ কোম্পানি ছাড়া — অনন্য চাবি (যন্ত্র + changeId) কোম্পানি মানে না; কোম্পানি বদলের পরে আগের কোম্পানিতে বসা বদল আবার
        // এলে আগে এই পড়া দেখত না, বসাতে গিয়ে চাবিতে ধাক্কা আর উত্তর ছাড়া — ফোনে সারিটা চিরকাল "অপেক্ষায়", কোম্পানি বদলও আটকে
        // (ফোন লাইন-ধরে নিরীক্ষা, ১৫ অক্টোবর ২০২৬; [[AChangeFromTheLastCompanyIsAnsweredTest]])
        $existing = SyncChange::query()->withoutGlobalScope('company')
            ->where('device_id', $deviceId)
            ->where('change_id', $change->changeId)
            ->first();

        if ($existing !== null) {
            /*
             * ⛔ একই চাবি, অন্য লেখা — উত্তর না আসার পরে মানুষ অঙ্ক বদলে আবার পাঠালেন। আগে আগের ফলটাই "হয়ে গেছে" বলে ফিরত, আর
             * পর্দা নতুন অঙ্কের সাফল্য ভাবত, অথচ বসেছে আগেরটা (ফোন লাইন-ধরে নিরীক্ষা §৭, ১৫ অক্টোবর ২০২৬;
             * [[AChangedResendIsNotTakenForTheFirstTest]])। এখন স্পষ্ট ফেরানো: আগেরটা বসে আছে, তালিকা দেখে নিন।
             */
            if ($existing->isSettled() && json_decode((string) $existing->payload_json, true) != json_decode($change->payloadJson, true)) {
                return ['changeId' => $change->changeId, 'status' => SyncChange::CONFLICT,
                    'message' => __('sync.same_key_other_content'), 'entityId' => $existing->applied_entity_id];
            }

            // ⭐ একই বদল দ্বিতীয়বার — প্রথমবারের মতোই উত্তর, বাড়তি তথ্যসহ ([[AnswersAfterSync]]; নেট গেলে আবার চাপলেও একটাই)
            $answer = array_filter([
                'changeId' => $change->changeId,
                'status' => $existing->isSettled() ? SyncChange::DUPLICATE : $existing->status,
                'message' => $existing->message,
                'entityId' => $existing->applied_entity_id,
            ], fn ($value) => $value !== null);

            // ⓘ আগে ফেরানো সারি আবার এলে — ঘর আর রাখা নেই, কেবল প্রথম কথা; তাই ঘরহীন চাবিতে (প্রতিটা ফেরানো সারির একই আকার, চুক্তি §৭.২)
            if (($answer['status'] ?? null) === SyncChange::REJECTED) {
                $answer['errors'] = [self::NO_FIELD => [(string) $existing->message]];
            }

            return $this->withAnswer($answer, $this->registry->forEntityType($change->entityType));
        }

        $handler = $this->registry->forEntityType($change->entityType);

        if ($handler === null || $handler::module() !== $module) {
            return $this->refuse($user, $deviceId, $module, $change, __('sync.unknown_entity_type', [
                'type' => $change->entityType,
            ]));
        }

        /*
         * ⚠️ পড়ার চেয়ে লেখার পাহারা কম হতে পারে না।
         *
         * চাবির যাচাইটা এতদিন কেবল `pull()`-এ ছিল — অর্থাৎ গ্রাহকের নাম
         * *পড়তে* অনুমতি লাগত, কিন্তু সেই নামে একটা আদায় *বসাতে* লাগত না।
         * উল্টো, আর কোনো যুক্তিতে দাঁড়ায় না। তাই push-ও একই চাবি চায়।
         *
         * ── কেন এখানে REJECTED, `pull()`-এর মতো চুপচাপ বাদ নয় ──────────
         * `pull()`-এ অনুমতি না থাকলে সারিটা চুপচাপ বাদ পড়ে — "আমার জন্য নয়",
         * আর সেটা ঠিক। কিন্তু push-এ ঠিক সেই যুক্তিই উল্টো ফল দেয়: চুপচাপ
         * ফেলে দিলে ফোন ভাবত সিঙ্ক হয়ে গেছে, সেলসম্যান টাকা তুলে দোকান থেকে
         * বেরিয়ে যেতেন, খাতায় কিছুই বসত না, আর তিন দিন পরে হিসাব মিলত না।
         * তাই সৎ প্রত্যাখ্যান — বার্তাসহ, ফোনের পর্দায় দেখা যায়।
         *
         * ⓘ ঘোষিত অথচ অপ্রযুক্ত চাবি সবচেয়ে বিপজ্জনক: পড়ে মনে হয় পাহারা
         * আছে। হ্যান্ডলারগুলো বহুদিন `requiredPermission()` লিখে রেখেছিল,
         * অথচ push সেটা কোনোদিন পড়েনি।
         */
        $permission = $handler::requiredPermission();

        if ($permission !== null && ! $user->can($permission)) {
            /*
             * ⭐ দেয়ালের বিক্রয়কর্মীকে কারণটা নিজের ভাষায় — হ্যান্ডলার নিজে বলে ([[CollectionSync::walledRefusal()]]):
             * *"টাকা নেবে কেবল অফিস"* (মালিকের উত্তর "খ", ৩ অক্টোবর ২০২৬; ⛔১৬)।
             */
            if (method_exists($handler, 'walledRefusal') && app(\App\Core\Services\DealerScope::class)->walled($user)) {
                return $this->refuse($user, $deviceId, $module, $change, (string) $handler::walledRefusal());
            }

            return $this->refuse($user, $deviceId, $module, $change, __('sync.push_needs_permission'));
        }

        /*
         * ⛔ লেখার চাবিও — পড়ার চাবিতে লেখা নয় (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, ফোন ⛔১): অফলাইন আদেশের পড়ার চাবি
         * `sales.order.view`, আর দেখার চাবিওয়ালা ম্যানেজার এই দরজায় আদেশ লিখতেন। ⓘ ফোন-থেকে-না-আসা ধরনে null — নিচের
         * `acceptsPush()` তাদের ফেরায়।
         */
        $writeKey = $handler::requiredPushPermission();

        // ⓘ দেয়ালের বিক্রয়কর্মী এখানে পৌঁছান না — দেয়াল আদেশ ছাড়া সব তৈরির চাবি কাড়ে ([[DealerScope::mayDo()]]),
        // তাই আদায়ের পড়ার চাবিতেই উপরে নিজের-ভাষার কারণসহ ফেরেন
        if ($writeKey !== null && ! $user->can($writeKey)) {
            return $this->refuse($user, $deviceId, $module, $change, __('sync.push_needs_permission'));
        }

        /*
         * এই ধরনটা কি আদৌ ফোন থেকে আসতে পারে?
         *
         * মালিকের সিদ্ধান্ত: **নেট না থাকলে শুধু অর্ডার**। বাকি সব
         * ধরনের হ্যান্ডলার `acceptsPush()`-এ false বলে, আর এখানে সেটা
         * একটা সৎ প্রত্যাখ্যান হয়ে ফেরে — নীরব উপেক্ষা নয়। একটা পুরনো
         * বিল্ড যদি এমন কিছু পাঠায় যা আজ আর অনুমোদিত নয়, সেলসম্যান
         * কারণটা পর্দায় দেখবেন।
         */
        if (! $handler->acceptsPush()) {
            return $this->refuse($user, $deviceId, $module, $change, __('sync.not_allowed_offline', [
                'type' => $change->entityType,
            ]));
        }

        /*
         * ⛔ কাজ আর তার দাগ **এক লেনদেনে** — ৩০ সেপ্টেম্বর ২০২৬ (নিরাপত্তা-অডিট খোঁজ ৯)।
         *
         * আগে অর্ডারটা নিজের লেনদেনে পাকা হত, আর দাগটা বসত পরে। দুর্বল নেটে ফোন একই
         * বদল একসাথে দুইবার পাঠালে দুইজনেই "আগে আসেনি" দেখত, দুইজনেই অর্ডার বসাত;
         * দ্বিতীয়জনের **দাগ** unique-এ আটকাত, কিন্তু অর্ডারটা ততক্ষণে থেকে গেছে —
         * দুইটা অর্ডার, আর ফোন পেত ৫০০। ⭐ এখন দাগ না বসলে অর্ডারও ফিরে যায়, আর
         * ফোন পায় আগেরজনের উত্তর ([[TwoPushesOfOneOrderAtOnceLandOnceTest]])।
         */
        try {
            $record = DB::transaction(function () use ($handler, $user, $deviceId, $module, $change) {
                $entityId = $handler->apply($user, $change);

                return $this->record(
                    $user, $deviceId, $module, $change,
                    status: SyncChange::APPLIED,
                    appliedEntityId: $entityId,
                );
            });
        } catch (UniqueConstraintViolationException $clash) {
            // ⓘ ভাগের তালায় পড়া — অন্যজনের সদ্য-পাকা সারিটা দেখা চাই, পুরনো ছবি নয়
            $first = SyncChange::query()->withoutGlobalScope('company')
                ->where('device_id', $deviceId)
                ->where('change_id', $change->changeId)
                ->sharedLock()
                ->first();

            // ⚠️ অন্য কোনো unique-এর ধাক্কা (দলিল নম্বর ইত্যাদি) "আগেই এসেছে" নয়
            if ($first === null) {
                throw $clash;
            }

            return array_filter([
                'changeId' => $change->changeId,
                'status' => $first->isSettled() ? SyncChange::DUPLICATE : $first->status,
                'message' => $first->message,
                'entityId' => $first->applied_entity_id,
            ], fn ($value) => $value !== null);
        } catch (SyncRejection $rejection) {
            return $this->refuse(
                $user, $deviceId, $module, $change, $rejection->getMessage(),
                isConflict: $rejection->isConflict,
                serverSnapshot: $rejection->serverSnapshot,
            );
        } catch (ValidationException $refused) {
            // ⭐ ঘর ধরে সব কারণ — ওয়েবের ৪২২-এর একই ঘর আর কথা (চুক্তি §৪, §৭.২), প্রথম কথার পাশে
            return $this->refuse($user, $deviceId, $module, $change, $this->firstMessage($refused), errors: $refused->errors());
        } catch (\App\Core\Engines\Posting\PostingException $refused) {
            /*
             * ⛔ খাতার "না" একটা উত্তর, ক্ষণিকের ব্যর্থতা নয় — বন্ধ মাস, অন্য শাখার পক্ষ, অমিল দাখিলা; আবার পাঠালেও একই উত্তর।
             * ⓘ a4-এর পর্যালোচনা, ১৯ অক্টোবর ২০২৬: আগে নিচের Throwable-এ পড়ত — ফোন চিরকাল আবার পাঠাত, SR কিছুই জানতেন না,
             * টাকা হাতে অথচ খাতায় নেই। এখন কারণসহ ফেরত, বাংলায় ([[PostingException::forPeople()]])।
             */
            return $this->refuse($user, $deviceId, $module, $change, $refused->forPeople());
        } catch (Throwable $failure) {
            /*
             * ⚠️ এখানে সারিটা REJECTED করা হয় **না**, আর সেটা ইচ্ছাকৃত।
             *
             * একটা অপ্রত্যাশিত ব্যর্থতা মানে "এই বদলটা কখনো নেওয়া যাবে
             * না" নয় — ডাটাবেজ এক মুহূর্তের জন্য ব্যস্ত ছিল, বা একটা
             * বাগ, যেটা কাল সারানো হবে। REJECTED লিখে দিলে সারিটা
             * চিরতরে মরে যেত আর সেলসম্যানকে হাতে আবার লিখতে বলা হত —
             * একটা সাময়িক সমস্যার জন্য।
             *
             * কোনো সারি না বসিয়ে ছুঁড়ে দেওয়া হয়, তাই পুরো পুশটা ব্যর্থ
             * হয় আর ফোন কিউ ধরে রেখে পরে আবার চেষ্টা করে। ভুলটা
             * [[ErrorJournal]]-এ লেখা থাকে, তাই কেউ জানতে পারে।
             */
            throw $failure;
        }

        return $this->withAnswer([
            'changeId' => $change->changeId,
            'status' => $record->status,
            'entityId' => $record->applied_entity_id,
        ], $handler);
    }

    /**
     * ⭐ বসার উত্তরে জিনিসটার নিজের বাড়তি তথ্য — যে জিনিস [[AnswersAfterSync]] মানে (আদায়: নম্বর, অবস্থা, টাকা কথায়, রসিদ…)।
     *
     * ⓘ উত্তরের চার নাম (`changeId`, `status`, `entityId`, `message`) বদলায় না — বাড়তিগুলো কেবল পাশে বসে। ⛔ বানাতে ভাঙলে
     * বাড়তিটা বাদ, বসাটা নয় — ফোন যেন "বসেছে" খবর হারিয়ে একই টাকা আবার না পাঠায়।
     *
     * @param  array<string, mixed>  $outcome
     * @return array<string, mixed>
     */
    private function withAnswer(array $outcome, mixed $handler): array
    {
        $id = $outcome['entityId'] ?? null;

        if (! $handler instanceof \App\Core\Contracts\AnswersAfterSync || ! is_string($id) || $id === ''
            || ! in_array($outcome['status'] ?? null, [SyncChange::APPLIED, SyncChange::DUPLICATE], true)) {
            return $outcome;
        }

        try {
            $extra = $handler->answerFor($id);
        } catch (Throwable $failure) {
            report($failure);

            return $outcome;
        }

        return [...array_diff_key($extra, array_flip(['changeId', 'status', 'entityId', 'message'])), ...$outcome];
    }

    /**
     * `GET /sync/{module}/pull` — এই ডিভাইস যা এখনো পায়নি।
     *
     * ── কেন `since` প্যারামিটার নেই ─────────────────────────────────
     * ওয়াটারমার্ক সার্ভার রাখে ([[SyncState]])। তাই পরপর দুইবার ডাকলে
     * **হুবহু একই ব্যাচ** ফেরে, আর সেটাই একটা হারিয়ে যাওয়া উত্তরের পর
     * আবার চেষ্টা করাকে নিরাপদ করে।
     *
     * ── কেন একটা হ্যান্ডলার ভাঙলে পুরোটা ভাঙে না ────────────────────
     * একটা ধরনের হ্যান্ডলার ছুঁড়লে আগে পুরো পুল ৫০০ দিত, অর্থাৎ ফোনে
     * **কিছুই** নামত না। এখন যেটা পড়া গেছে সেটা যায়, আর যেটা যায়নি
     * তার নাম `unreadable`-এ যায়।
     *
     * ⚠️ আর তখন ওয়াটারমার্ক **এগোয় না** — নাহলে যে ধরনটা পড়া যায়নি
     * সেটা "সিঙ্ক হয়ে গেছে" ধরে নেওয়া হত আর কোনোদিন আসত না।
     *
     * @return array{records: list<array<string, mixed>>, hasMore: bool, unreadable: list<string>}
     */
    /**
     * ⛔ নতুন লগইন = গোড়া থেকে টানা — গভীর অডিট ২৯ সেপ্টেম্বর ২০২৬।
     *
     * বেরোনোর সময় অ্যাপ নিজের জমানো তথ্য মোছে (ReferenceCache::clearAll), কিন্তু
     * এই যন্ত্রের জলচিহ্ন এখানে রয়ে যেত — আর মুছত কেবল কোম্পানি বদলালে
     * ([[register()]])। ফলে আবার লগইনের পরে টানায় আসত কেবল নতুন বদল; আগের
     * গ্রাহক, পণ্য, বকেয়া আর কোনোদিন না, কোনো ত্রুটিও না। ⚠️ টোকেন নবায়নে
     * ডাকা হয় না — নইলে প্রতি নবায়নে পুরো তালিকা আবার আসত।
     */
    public function startOver(string $deviceId): void
    {
        SyncState::query()->withoutGlobalScopes()->where('device_id', $deviceId)->delete();
    }

    /**
     * ── ⭐ পাতা ধরে — Inventory অডিট গ১৮, ৪ অক্টোবর ২০২৬ ────────────────────
     * আগে পরের পাতা চাওয়ার উপায় ছিল না: প্রতি ডাকে জলচিহ্নের পরের একই প্রথম `$limit` সারি, আর "আরও আছে" —
     * ১,০০০-এর বেশি পণ্য বা গ্রাহকের দোকানে বাকিগুলো ফোনে কোনোদিন আসত না, আর জলচিহ্ন কোনোদিন লেখা হত না।
     * ⭐ এখন প্রতিটা উত্তরে `cursor` — প্রতিটা হ্যান্ডলারের (সময়, id) অবস্থান ([[SyncPosition]]), বা "শেষ"।
     *   · নতুন অ্যাপ সেটা ফেরত পাঠায় (`$paged`): সার্ভার কিছু মনে রাখে না, একই কার্সরে একই পাতা — হারানো উত্তরের পরে
     *     আবার চাওয়া নিরাপদ, ঠিক আগের মতো।
     *   · পুরনো অ্যাপ (০.৪.১০ পর্যন্ত) কার্সর চেনে না: কার্সরটা এই যন্ত্রের `sync_states.page_cursor`-এ থাকে, আর প্রতি
     *     টানায় পরের পাতা আসে। ⚠️ দাম: একটা উত্তর হারালে ঐ পাতাটা এই পালায় আর আসে না (সারিগুলো পরের বদলে আসে) —
     *     নতুন অ্যাপে এই দাম নেই।
     * ⓘ জলচিহ্ন (`since`) এক পালা জুড়ে নড়ে না — কেবল পুরোটা পেলে ([[recordSuccessfulPull()]]), আর তখন কার্সর মোছে।
     *
     * @return array{records: list<array<string, mixed>>, hasMore: bool, unreadable: list<string>, cursor: ?string}
     */
    public function pull(User $user, string $deviceId, string $module, int $limit, ?string $cursor = null, bool $paged = false): array
    {
        $view = $this->viewKey($user);

        /*
         * ⛔ দেখার শাখা বদলেছে অথচ যন্ত্র জানে না — মালিক, ৬ অক্টোবর ২০২৬: *"অ্যাপে অন্য ব্রাঞ্চের কাস্টমার আর কাস্টমার
         * ব্যালেন্সও হিসাবে ঢুকেছে"*। শাখা থাকে মানুষের একটাই সারিতে, তাই ওয়েবের হেডারে বদলালে ফোনের দেখাও বদলায় — আর
         * আগের জলচিহ্ন থেকে টানায় আসত কেবল নতুন দেখার বদলগুলো, ক্যাশে আগের শাখার সারি রয়ে যেত। ⭐ এখন যন্ত্রের
         * কোনো জলচিহ্ন অন্য দেখায় লেখা হলে সবগুলো মোছে, গোড়া থেকে; উত্তরের `view` দেখে ফোন নিজের ক্যাশও মোছে।
         */
        if ($this->sawAnotherView($deviceId, $view)) {
            $this->startOver($deviceId);
            $cursor = $paged ? null : $cursor;
        }

        $since = $this->cursorFor($deviceId, $module);
        $handlers = $this->registry->forModule($module);

        $positions = $this->decodeCursor($paged ? $cursor : $this->storedPageCursor($deviceId, $module));
        // ⓘ পালার প্রথম পাতা — শুরুর সময় মনে রাখা, ওয়াটারমার্ক সেখান থেকে ([[recordSuccessfulPull()]])
        if ($positions === []) {
            \Illuminate\Support\Facades\Cache::put($this->passKey($deviceId, $module), now()->toIso8601String(), 86400);
        }
        $next = [];

        $records = [];
        $unreadable = [];
        $hasMore = false;

        foreach ($handlers as $handler) {
            /*
             * ── ⚠️ ছাঁকনির মোটা দাগটা এখানে, এক জায়গায় ─────────────
             * সিঙ্কের দরজায় রুট-স্তরে `can:` নেই (এক অ্যাপ, সব রোল),
             * তাই এই যাচাইটাই সেই ভারটা বহন করে।
             *
             * আগে এটা প্রতিটা হ্যান্ডলারের `pull()`-এর ভেতরে ছিল।
             * সরানো হয়েছে কারণ ওভাবে **ভোলা যেত**: দশম হ্যান্ডলারটা
             * আগেরগুলো নকল করে লিখলে, আর লাইনটা বাদ পড়লে, কিছুই লাল
             * হত না। এখন চাবিটা চুক্তির পদ্ধতি
             * ([[SyncsToDevices::requiredPermission()]]) — না লিখলে
             * ক্লাসটাই তৈরি হয় না — আর প্রয়োগটা এই তিন লাইনে।
             *
             * `unreadable`-এ যায় না: অনুমতি না থাকা কোনো ব্যর্থতা নয়।
             * ওখানে ফেললে ফোন ধরে নিত সিঙ্ক অসম্পূর্ণ, আর ওয়াটারমার্ক
             * কোনোদিন এগোত না — একজন ডিলারের ফোন চিরকাল "সিঙ্ক
             * চলছে" দেখাত।
             */
            $permission = $handler::requiredPermission();

            if ($permission !== null && ! $user->can($permission)) {
                continue;
            }

            $type = $handler::entityType();

            // ⓘ এই পালায় এই ধরন শেষ — আবার টানলে একই সারি দ্বিতীয়বার আসত
            if (($positions[$type] ?? null) === self::DONE) {
                $next[$type] = self::DONE;

                continue;
            }

            $after = SyncPosition::fromArray($positions[$type] ?? null);

            try {
                $batch = $handler->pull($user, $since, $limit, $after);
            } catch (Throwable $failure) {
                report($failure);
                $unreadable[] = $type;
                // ⓘ পড়া গেল না — অবস্থান যেখানে ছিল সেখানেই, পরের টানায় একই পাতা আবার
                $next[$type] = $positions[$type] ?? null;

                continue;
            }

            /*
             * ঠিক `$limit`টা ফিরলে ধরে নেওয়া হয় আরও আছে।
             *
             * এটা একটু রক্ষণশীল — শেষ ব্যাচটা যদি ঠিক `$limit` সমান হয়
             * তাহলে একটা বাড়তি খালি পুল হবে। উল্টোটার চেয়ে ভালো:
             * "আর নেই" ভুল করে বললে ওয়াটারমার্ক এগিয়ে যেত আর বাকি
             * রেকর্ডগুলো চিরতরে বাদ পড়ত।
             */
            if ($batch->full && $batch->last !== null) {
                $hasMore = true;
                $next[$type] = $batch->last->toArray();
            } else {
                $next[$type] = self::DONE;
            }

            foreach ($batch->records as $record) {
                $records[] = $record->toArray();
            }
        }

        $nextCursor = $hasMore || $unreadable !== [] ? $this->encodeCursor($next) : null;

        if (! $paged) {
            $this->storePageCursor($deviceId, $module, $nextCursor);
        }

        return [
            'records' => $records,
            'hasMore' => $hasMore,
            'unreadable' => $unreadable,
            'cursor' => $nextCursor,
            // ⭐ কোন দেখার তথ্য — ফোন আগেরটার সাথে না মিললে নিজের ক্যাশ মুছে সব আবার টানে
            'view' => $view,
        ];
    }

    /**
     * ⭐ দেখার চাবি — কোম্পানি আর দেখার শাখাগুলো ([[DataScope::viewBranchIds()]]); শাখাহীন সারিও দেখলে `+`।
     * ⓘ এক শাখা বাছা, "সব শাখা", বা নাগাল বদলানো — যেকোনোটায় চাবি বদলায়।
     */
    public function viewKey(User $user): string
    {
        $scope = app(\App\Core\Services\DataScope::class);
        $ids = $scope->viewBranchIds($user);
        if ($ids !== null) {
            sort($ids);
        }

        return CompanyContext::id().':'.($ids === null ? '*' : implode(',', $ids)).($scope->viewsOneBranch($user) ? '' : '+')
            .$this->dealerKey($user)
            .($ids === null ? '' : $this->movedKey());
    }

    /**
     * ⛔ গ্রাহকের শাখা-বদলের শেষ দাগ — শাখায় ছাঁকা দেখায় (Customer নিরীক্ষা, ১৩ অক্টোবর ২০২৬; fe-র সিদ্ধান্ত;
     * [[AShopMovedBranchAndStayedOnThePhoneTest]])।
     *
     * ⚠️ গ্রাহক অন্য শাখায় গেলে ফোনের এই শাখার টানায় সে আর আসে না — জলচিহ্নের টানা "বদল" পাঠায়, "চলে যাওয়া" নয়, তাই ফোনের
     * ক্যাশে দোকান আর তার বকেয়া থেকে যেত। ⓘ তারে মোছার আলাদা সংকেত নেই (পুরনো APK চেনে না); তাই শাখা-বদল দেখার চাবি
     * বদলায় — যন্ত্র ক্যাশ মুছে গোড়া থেকে টানে ([[sawAnotherView()]])। দাগটা নিরীক্ষার খাতা থেকে (`branch_id`-এর শেষ
     * বদলের সারি), নতুন কোনো ঘর নয়; শাখা-বদল বিরল, তাই পুরো টানাও বিরল। ⓘ "সব শাখা"-র কোম্পানি-জোড়া দেখায় কিছু লুকায় না, যোগও হয় না।
     */
    private function movedKey(): string
    {
        /*
         * ⓘ পক্ষের ধরন মডিউলের ঘোষণা থেকে ([[PartyRegistry]]), কোরে হাতে লেখা নয় (§১৯.৭; ১৭ অক্টোবর ২০২৬,
         * [[TheDealerPaidTheCompanyNotMeTest]])। ⓘ সব পক্ষ — সরবরাহকারীও শাখা বদলালে ফোনের ক্যাশে একই ফাঁক থাকত।
         */
        $map = app(\App\Core\Engines\Drill\DrillResolver::class)->map();
        $classes = array_values(array_filter(array_map(
            fn (string $type) => $map[$type] ?? null,
            app(\App\Core\Services\PartyRegistry::class)->types(),
        )));

        if ($classes === []) {
            return '';
        }

        $last = DB::table('audit_field_changes as f')
            ->join('audit_trails as t', 't.id', '=', 'f.audit_trail_id')
            ->where('f.company_id', CompanyContext::id())
            ->where('f.field', 'branch_id')
            ->whereIn('t.auditable_type', $classes)
            ->max('f.id');

        return $last === null ? '' : '|m:'.$last;
    }

    /**
     * ⛔ দেয়ালের ভিতরের বিক্রয়কর্মীর আজকের ডিলারের ছাপ — বাঁধন, হাতবদল বা শেষ হওয়ায় ডিলারের সারি বদলায় না, তাই জলচিহ্নের
     * টানায় নতুন ডিলার আসত না আর পুরনোরা ক্যাশে থেকে যেত (Customer নিরীক্ষা, ১৩ অক্টোবর ২০২৬;
     * [[AHandoverNeverReachedThePhoneTest]])। ⓘ ছাপ বদলালে দেখা বদলেছে — যন্ত্র গোড়া থেকে, ক্যাশ মুছে ([[sawAnotherView()]])।
     * ⓘ দেয়ালের বাইরে (সব ডিলার) কিছুই যোগ হয় না। ⓘ ঘর ১৯১ — শাখার তালিকার পরে ৪৩ অক্ষর।
     */
    private function dealerKey(User $user): string
    {
        $dealers = app(\App\Core\Services\DealerScope::class);

        if (! $dealers->walled($user)) {
            return '';
        }

        $ids = $dealers->dealerIds($user)->distinct()->pluck('customer_id')->map(fn ($id) => (int) $id)->sort()->values()->implode(',');

        return '|d:'.sha1($ids);
    }

    /**
     * ⓘ এই যন্ত্রের কোনো জলচিহ্ন অন্য দেখায় লেখা। চাবিহীন জলচিহ্ন (যে ডাকে মানুষ নেই) অমিল নয়; আজকের মিশে থাকা
     * ক্যাশ সারায় মাইগ্রেশন — সব যন্ত্র একবার গোড়া থেকে।
     */
    private function sawAnotherView(string $deviceId, string $view): bool
    {
        return SyncState::query()->withoutGlobalScopes()->where('device_id', $deviceId)
            ->whereNotNull('view_key')->where('view_key', '<>', $view)
            ->exists();
    }

    private const DONE = 'done';

    /** @param  array<string, mixed>  $positions */
    private function encodeCursor(array $positions): string
    {
        return rtrim(strtr(base64_encode(json_encode(['v' => 1, 'p' => $positions], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /**
     * ⓘ অচেনা বা ভাঙা কার্সর মানে গোড়া থেকে — ভুল কার্সরে সারি বাদ পড়ার চেয়ে দ্বিতীয়বার আসা ভালো (ফোনের ক্যাশ
     * `entityType:entityId` ধরে বসায়, দ্বিতীয়বার এলে একই ঘরে একই মান)।
     *
     * @return array<string, mixed>
     */
    private function decodeCursor(?string $cursor): array
    {
        if ($cursor === null || $cursor === '') {
            return [];
        }

        $json = base64_decode(strtr($cursor, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true);

        return is_array($data) && ($data['v'] ?? null) === 1 && is_array($data['p'] ?? null) ? $data['p'] : [];
    }

    private function storedPageCursor(string $deviceId, string $module): ?string
    {
        return SyncState::query()->where('device_id', $deviceId)->where('module', $module)->value('page_cursor');
    }

    private function storePageCursor(string $deviceId, string $module, ?string $cursor): void
    {
        $state = SyncState::query()->where('device_id', $deviceId)->where('module', $module)->first();

        if ($state === null) {
            if ($cursor === null) {
                return;
            }

            SyncState::query()->create([
                'company_id' => CompanyContext::id(), 'device_id' => $deviceId, 'module' => $module, 'page_cursor' => $cursor,
            ]);

            return;
        }

        if ($state->page_cursor !== $cursor) {
            $state->forceFill(['page_cursor' => $cursor])->save();
        }
    }

    private function passKey(string $deviceId, string $module): string
    {
        return 'sync-pass:'.CompanyContext::id().':'.$deviceId.':'.$module;
    }

    /**
     * ফোন বলল "পুরোটা পেয়েছি" — ওয়াটারমার্ক এগোয়।
     *
     * ── ⚠️ কেন "এখন", শেষ রেকর্ডের সময় নয় ──────────────────────────
     * শেষ রেকর্ডের `updatedAt` বসালে ওই মুহূর্তে চলতে থাকা একটা
     * লেনদেন — যেটা একই সেকেন্ডে কমিট হচ্ছে — চিরতরে বাদ পড়তে পারত।
     *
     * "এখন" বসানো নিরাপদ **কেবল এই শর্তে** যে ফোন এটা ডাকে যখন সে
     * সত্যিই পুরোটা পেয়েছে। সেই শর্তটা ফোনের দিকে লেখা
     * (`reference_sync.dart`: `!hasMore && unreadable.isEmpty`), আর
     * সার্ভারও নিজের দিকে একই কথা ধরে — দুই পাশে একই নিয়ম, ইচ্ছে করে।
     */
    public function recordSuccessfulPull(string $deviceId, string $module, ?User $user = null): void
    {
        /*
         * ⛔ ওয়াটারমার্ক পালার শুরু থেকে, শেষ থেকে নয় — ফোন লাইন-ধরে নিরীক্ষা, ১৫ অক্টোবর ২০২৬ ([[ARowChangedDuringAPullComesNextTimeTest]])।
         * ⓘ লম্বা পালায় (১০০ পাতা পর্যন্ত) একটা ধরনের পাতা আগেই শেষ; তার পরে সেই ধরনের সারি বদলালে আর পালা শেষে "এখন" বসলে,
         * পরের টানা শুরু হত এখন−৬০ সেকেন্ড থেকে — বদলটা কোনোদিন আসত না: দোকানের বকেয়া বা মজুদ ফোনে চিরকাল পুরনো।
         */
        $started = \Illuminate\Support\Facades\Cache::pull($this->passKey($deviceId, $module));
        $mark = is_string($started) ? Carbon::parse($started)->min(now()) : now();

        SyncState::query()->updateOrCreate(
            ['device_id' => $deviceId, 'module' => $module],
            // ⓘ পালা শেষ — কার্সরও শেষ ([[pull()]], গ১৮); ⭐ কোন দেখায় পাওয়া, তা-ও ([[sawAnotherView()]])
            ['company_id' => CompanyContext::id(), 'last_synced_at' => $mark, 'page_cursor' => null,
                'view_key' => $user === null ? null : $this->viewKey($user)],
        );
    }

    /**
     * ⚠️ হ্যান্ডলারদের যে সময়টা দেওয়া হয় — ওয়াটারমার্ক নয়, তার **এক
     * মিনিট আগে**।
     *
     * ── কেন, আর এটা না থাকলে কী নীরবে ভাঙত ──────────────────────────
     * ওয়াটারমার্ককে একটা ছুরির ধার ধরলে দুইটা জিনিস চিরতরে হারায়, আর
     * **দুইটাই কোনো ভুল না দেখিয়ে**।
     *
     * **এক — লেনদেনের দৃশ্যমানতা।** `created_at` বসে INSERT চলার
     * মুহূর্তে, কিন্তু সারিটা অন্য সংযোগের চোখে পড়ে **COMMIT-এর পরে**।
     * একটা বিল পোস্ট হতে ৪০০ মিলিসেকেন্ড লাগলে তার খতিয়ান-সারিগুলোয়
     * সময় বসে T, আর দেখা যায় T+০.৪-এ। সিঙ্ক যদি T+০.২-তে পড়ে, সে
     * কিছুই দেখে না, কার্সারটা T পেরিয়ে যায়, আর **ওই সারিগুলো
     * কোনোদিন পাঠানো হয় না**। কোনো ত্রুটি নয়, ফোনে দেখার মতো কোনো
     * ফাঁকও নয় — শুধু ওই দোকানের বকেয়া ওই যন্ত্রে চিরকাল ভুল, আর
     * নিজে থেকে ঠিক হয় কেবল যদি দোকানটা আবার লেনদেন করে।
     *
     * **দুই — একই সেকেন্ডের সীমানা।** `created_at` সেকেন্ড-নিখুঁত।
     * একই সেকেন্ডে তিনটা সারি বসলে আর কার্সার `> $last` হলে যেগুলো
     * পড়া হয়েছে সেগুলো থাকে, বাকিগুলো হারায়।
     *
     * ── কেন `MAX(id)` দিয়ে সারানো যায় না ────────────────────────────
     * auto-increment মান দেওয়া হয় insert-এর সময়, আর commit হতে পারে
     * এলোমেলো ক্রমে — একই গর্ত, অন্য চেহারায়।
     *
     * ── সমাধানটা ইতিমধ্যেই তৈরি ছিল ─────────────────────────────────
     * এক মিনিট পিছিয়ে পড়া হয়, আর ওই ওভারল্যাপটা পাঠিয়ে দেওয়া হয়।
     * পুনরাবৃত্তি ক্ষতিকর নয়: ফোনের ক্যাশ `entityType:entityId` ধরে
     * বসায়, তাই একই রেকর্ড দ্বিতীয়বার এলে একই ঘরে একই মান বসে।
     * পুশের দিকে দুইবার-বসা ঠেকানোর যে ব্যবস্থাটা আছে, এটা তার
     * পড়ার-দিকের যমজ — একই সিদ্ধান্ত, দ্বিতীয়বার মূল্য দিচ্ছে।
     *
     * এক মিনিট উদার: ABOS-এর দীর্ঘতম পোস্টিং লেনদেন এর ধারেকাছেও নয়।
     * দাম প্রতি সিঙ্কে গুটিকয় বাড়তি সারি।
     *
     * ⚠️ এটা এখানে, প্রতিটা হ্যান্ডলারে নয় — কারণ হ্যান্ডলারে রাখলে
     * দশম হ্যান্ডলারটা লিখবেন এমন কেউ যিনি আগেরগুলো নকল করছেন, আর
     * তিনি বাদ দিলে **কিছুই লাল হত না**।
     */
    private const OVERLAP_SECONDS = 60;

    private function cursorFor(string $deviceId, string $module): ?Carbon
    {
        return $this->lastSync($deviceId, $module)?->copy()->subSeconds(self::OVERLAP_SECONDS);
    }

    public function lastSync(string $deviceId, string $module): ?Carbon
    {
        $state = SyncState::query()
            ->where('device_id', $deviceId)
            ->where('module', $module)
            ->first();

        return $state?->last_synced_at;
    }

    /**
     * মানুষের সিদ্ধান্তের অপেক্ষায় থাকা দ্বন্দ্বগুলো — এক পাতা, নতুনটা আগে।
     *
     * ⛔ আগে সবগুলো একবারে (পুরো-ERP অডিট, ফোন; fe, ১০ অক্টোবর ২০২৬; [[TheConflictListComesInPagesTest]]) — হাজার দ্বন্দ্ব
     * জমলে ফোন আর সার্ভার দুজনেই এক উত্তরে সব টানত। ⓘ পাতার মাপ [[CONFLICTS_PER_PAGE]]; আরও আছে কি না সঙ্গে ফেরে।
     *
     * @return array{rows: list<SyncConflict>, total: int, hasMore: bool}
     */
    public function conflicts(int $page = 1): array
    {
        $page = max(1, $page);
        $query = SyncConflict::query()->where('status', SyncConflict::PENDING);
        $total = (clone $query)->count();

        $rows = $query->orderByDesc('detected_at')->orderByDesc('id')
            ->forPage($page, self::CONFLICTS_PER_PAGE)
            ->get()
            ->all();

        return ['rows' => $rows, 'total' => $total, 'hasMore' => $page * self::CONFLICTS_PER_PAGE < $total];
    }

    public const CONFLICTS_PER_PAGE = 100;

    /**
     * ⛔ কেবল অপেক্ষমাণ দ্বন্দ্ব মেটে, একবারই (৩০ সেপ্টেম্বর ২০২৬, নিরাপত্তা-অডিট খোঁজ ৮)।
     *
     * আগে মেটানো দ্বন্দ্ব আবার মেটালে "কে মেটালেন" আর নোট বদলে যেত — প্রথম
     * সিদ্ধান্তের দাগ মুছত। ⓘ শর্তসহ UPDATE, তালা নয়: একসাথে দুইজন চাপলেও ডাটাবেজ
     * একটাকেই বসতে দেয়, আর দ্বিতীয়জন কারণসহ ফেরত পান।
     */
    public function resolveConflict(SyncConflict $conflict, User $user, ?string $note = null): void
    {
        $settled = SyncConflict::query()
            ->whereKey($conflict->getKey())
            ->where('status', SyncConflict::PENDING)
            ->update([
                'status' => SyncConflict::RESOLVED,
                'resolved_at' => now(),
                'resolved_by' => $user->id,
                'note' => $note,
            ]);

        if ($settled === 0) {
            throw ValidationException::withMessages([
                'conflict' => __('sync.conflict_already_resolved'),
            ]);
        }

        $conflict->refresh();
    }

    /**
     * প্রত্যাখ্যান লিখে রাখা, আর ফোনকে কারণ জানানো।
     *
     * @param  array<string, mixed>|null  $serverSnapshot
     * @return array{changeId: string, status: string, message: string}
     */
    private function refuse(
        User $user,
        string $deviceId,
        string $module,
        PushedChange $change,
        string $message,
        bool $isConflict = false,
        ?array $serverSnapshot = null,
        array $errors = [],
    ): array {
        $status = $isConflict ? SyncChange::CONFLICT : SyncChange::REJECTED;

        $this->record($user, $deviceId, $module, $change, $status, message: $message);

        if ($isConflict) {
            /*
             * দুইটা রূপই রাখা হয় — ফোনেরটা আর সার্ভারেরটা। একটা ছাড়া
             * অন্যটা দেখে "কোনটা রাখব" সিদ্ধান্ত নেওয়া যায় না।
             */
            SyncConflict::query()->create([
                'company_id' => CompanyContext::id(),
                'device_id' => $deviceId,
                'module' => $module,
                'entity_type' => $change->entityType,
                'entity_id' => $change->entityId,
                'reason' => $message,
                'client_payload_json' => $change->payloadJson,
                'server_snapshot_json' => $serverSnapshot === null
                    ? null
                    : json_encode($serverSnapshot, JSON_UNESCAPED_UNICODE),
                'status' => SyncConflict::PENDING,
                'detected_at' => now(),
            ]);
        }

        return [
            'changeId' => $change->changeId,
            'status' => $status,
            'message' => $message,
            /*
             * ⭐ প্রতিটা ফেরানো সারিতে `errors: {ঘর: [কথা, …]}` — পুরনো প্রথম কথার পাশে (a4-এর চাওয়া, পরিশোধে-মোট-টাকা-চুক্তি §৭.২)।
             * ⓘ যাচাইয়ের ভুলে ঘরের নাম ওয়েবের ৪২২-এর মতোই (`gross_amount`, `bills.0.amount` …); ঘরহীন কারণে (চাবি নেই, অফলাইনে চলে না,
             * খাতা থামাল) [[NO_FIELD]]। ⓘ গ্রহণ করা সারির উত্তর বদলায় না।
             */
            ...($status === SyncChange::REJECTED ? ['errors' => $errors !== [] ? $errors : [self::NO_FIELD => [$message]]] : []),
        ];
    }

    private function record(
        User $user,
        string $deviceId,
        string $module,
        PushedChange $change,
        string $status,
        ?string $message = null,
        ?string $appliedEntityId = null,
    ): SyncChange {
        return SyncChange::query()->create([
            'company_id' => CompanyContext::id(),
            'device_id' => $deviceId,
            'change_id' => $change->changeId,
            'module' => $module,
            'entity_type' => $change->entityType,
            'entity_id' => $change->entityId,
            'operation' => $change->operation,
            'payload_json' => $change->payloadJson,
            'client_version' => $change->clientVersion,
            'status' => $status,
            'message' => $message,
            'applied_entity_id' => $appliedEntityId,
            'user_id' => $user->id,
            'received_at' => now(),
        ]);
    }

    /**
     * ভ্যালিডেশনের প্রথম বার্তাটা — ফোনে একটা বাক্যই যায়।
     *
     * ঘরের নামগুলো বাদ দেওয়া হয়, কারণ ফোনের পর্দায় ঘরগুলোর নাম আলাদা
     * (বা ঘরটাই নেই — অফলাইন অর্ডারের ফর্ম ওয়েবের ফর্ম নয়)।
     */
    private function firstMessage(ValidationException $exception): string
    {
        $messages = $exception->validator->errors()->all();

        return $messages[0] ?? __('sync.refused_without_reason');
    }
}
