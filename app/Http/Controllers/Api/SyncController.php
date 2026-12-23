<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Engines\Sync\SyncRegistry;
use App\Core\Engines\Sync\SyncService;
use App\Core\Services\PhoneModules;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\SyncConflict;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * ফোনের সাথে সার্ভারের একমাত্র কথোপকথন — `/api/v1/sync/**`।
 *
 * ── কেন প্রতিটা দরজায় `deviceId` ─────────────────────────────────────
 * সিঙ্কের সব হিসাব ডিভাইস ধরে, ব্যবহারকারী ধরে নয়। একজনের দুইটা ফোন
 * থাকলে ব্যবহারকারী ধরে হিসাব রাখলে একটা ফোন অন্যটার ওয়াটারমার্ক
 * এগিয়ে দিত, আর দ্বিতীয় ফোনটা এমন রেকর্ড কোনোদিন পেত না যা প্রথমটা
 * ইতিমধ্যে নামিয়ে ফেলেছে।
 *
 * ── কেন এখানে কোনো ব্যবসার নিয়ম নেই ─────────────────────────────────
 * কন্ট্রোলার কেবল যাচাই করে আর ডাকে (সেকশন ১৯.১)। অর্ডারটা কীভাবে বসে
 * সেটা মডিউলের সার্ভিসের কাজ, আর সেটাই থাকে — নাহলে ওয়েব আর ফোন দুইটা
 * আলাদা উত্তর দিত।
 */
class SyncController extends Controller
{
    /** একবারের পুশে সর্বোচ্চ বদল — আজকের ফোনের ৫০-এর চারগুণ ([[push()]]) */
    public const MAX_CHANGES_PER_PUSH = 200;

    public function __construct(
        private readonly SyncService $sync,
        private readonly SyncRegistry $registry,
    ) {}

    /**
     * `GET /sync/capabilities` — এই সার্ভার কী সিঙ্ক করতে পারে।
     *
     * ফোন এখান থেকেই নিজের পরিকল্পনা বানায়, হাতে লেখা তালিকা থেকে নয়।
     * তাই সার্ভারে একটা হ্যান্ডলার যোগ বা বাদ দিলে **নতুন মোবাইল রিলিজ
     * ছাড়াই** সেটা কার্যকর হয় — আর সেটাই দরকার, কারণ কোন জিনিস অফলাইনে
     * যাবে সেটা ব্যবসার সিদ্ধান্ত, আর ব্যবসার সিদ্ধান্ত বদলায়।
     */
    public function capabilities(): JsonResponse
    {
        /*
         * ⭐ ফোনে বন্ধ মডিউল তালিকায় নেই — ফোন যা টানার পরিকল্পনা করে, দরজাও ঠিক
         * তা-ই খোলে ([[RefuseModulesOffOnThePhone]], [[PhoneModules]])। ⓘ নইলে ফোন বন্ধ
         * মডিউল টানতে গিয়ে প্রতিবার ৪০৩ পেত।
         */
        $phone = app(PhoneModules::class);

        return response()->json(array_values(array_filter(
            $this->registry->capabilities(),
            fn (array $row): bool => $phone->isReachable((string) $row['module']),
        )));
    }

    /**
     * `POST /sync/{module}/push` — ফোনের কিউ থেকে যা এসেছে।
     *
     * ── কেন ২০০, প্রত্যাখ্যানের পরেও ────────────────────────────────
     * একটা ব্যাচে পঞ্চাশটা বদল থাকতে পারে, আর তার কিছু বসবে কিছু বসবে
     * না। HTTP-র একটামাত্র স্ট্যাটাস দিয়ে সেটা বলা যায় না।
     *
     * তাই অনুরোধটা সফল (সার্ভার শুনেছে ও উত্তর দিয়েছে), আর **প্রতিটা
     * বদলের নিজের পরিণতি শরীরের ভেতরে**। ফোন `changeId` ধরে মিলিয়ে
     * নেয়, ক্রম ধরে নয়।
     */
    public function push(Request $request, string $module): JsonResponse
    {
        $user = $this->staff($request);
        $deviceId = $this->deviceId($request);

        if (! $this->registry->knowsModule($module)) {
            return response()->json([
                'message' => __('sync.module_unknown', ['module' => $module]),
            ], 404);
        }

        // ⛔ বন্ধ মডিউলের সিঙ্কও বন্ধ — কোম্পানির বা এই শাখার সুইচে; আগে মেনু লুকাত, অথচ পুশ-পুল চলত (Api/Sync নিরীক্ষা,
        // ১৪ অক্টোবর ২০২৬; [[ASwitchedOffModuleStillSyncedTest]])
        app(PhoneModules::class)->refuseUnlessReachable($module);

        $this->sync->register($user, $deviceId, $request->header('X-App-Version'), $request->header('X-Platform'));

        /*
         * শরীরটা একটা তালিকা, বস্তু নয় — `sync_engine.dart` সরাসরি
         * `changes` অ্যারেটাই পাঠায়।
         *
         * ── ⛔ কেন `all()` নয়, `json()->all()` — ১৫ সেপ্টেম্বর ২০২৬ ──
         * `$request->all()` **শরীর আর query string একসাথে** দেয়
         * (`getInputSource()->all() + $this->query->all()`)। আর এই
         * দরজায় query-তে সবসময় `?deviceId=` থাকে, কারণ চুক্তির §২
         * সেটা বাধ্যতামূলক করেছে।
         *
         * ⚠️ ফল: শরীর `[0 => {…}]` আর query `['deviceId' => '…']` মিলে
         * হত `[0 => {…}, 'deviceId' => '…']` — যা আর **তালিকা নয়**।
         * নিচের পাহারাটা তখন ৪২২ দিত।
         *
         * ⛔ অর্থাৎ **নিয়ম মেনে চললেই ব্যর্থ** — ফোন যত সঠিকভাবে ডাকত,
         * তত নিশ্চিতভাবে ৪২২ পেত। আর ব্যর্থতাটা নীরব: কিউতে সারিটা
         * "অপেক্ষমাণ" থেকে যেত, কোনো লাল বার্তা নেই। ⓘ সেলসম্যান
         * ভাবতেন নেট নেই।
         *
         * ⭐ ধরা পড়েছে লাইভে, আসল ফোন থেকে — কোনো সার্ভার-সাইড পরীক্ষা
         * এটা ধরেনি, কারণ পরীক্ষাগুলো query প্যারামিটার ছাড়া ডাকত।
         * [[TheSyncPushNeverWorkedForARealPhoneTest]] এখন সেটাই ধরে।
         */
        $rows = $request->json()->all();

        if (! array_is_list($rows)) {
            return response()->json([
                'message' => __('sync.change_needs_payload'),
            ], 422);
        }

        /*
         * ⛔ একবারের পুশে সীমা — প্রতিটা সারি একটা খোঁজা, এক-দুটো লেখা আর একটা লেনদেন; সীমা ছাড়া একটা টোকেন একবারে
         * হাজারো সারি পাঠিয়ে PHP আর ডাটাবেজ আটকে রাখতে পারত, থ্রটল গোনে অনুরোধ, সারি নয় (Api/Sync নিরীক্ষা, ১৪ অক্টোবর ২০২৬;
         * [[OnePushCarriedTenThousandChangesTest]])। ⓘ আজকের ফোন ৫০টা করে পাঠায় (`AppConfig.syncBatchSize`)।
         */
        if (count($rows) > self::MAX_CHANGES_PER_PUSH) {
            return response()->json([
                'message' => __('sync.too_many_changes', ['max' => self::MAX_CHANGES_PER_PUSH]),
            ], 422);
        }

        return response()->json([
            'outcomes' => $this->sync->push($user, $deviceId, $module, $rows),
        ]);
    }

    /**
     * `GET /sync/{module}/pull` — এই ডিভাইস যা এখনো পায়নি।
     *
     * ── কেন `since` নেওয়া হয় না ─────────────────────────────────────
     * ওয়াটারমার্ক সার্ভার রাখে। তাই পরপর দুইবার ডাকলে হুবহু একই ব্যাচ
     * ফেরে — আর সেটাই একটা হারিয়ে যাওয়া উত্তরের পর আবার চেষ্টা করাকে
     * নিরাপদ করে। ফোনের ঘড়ির উপরও ভরসা করতে হয় না, যেটা ভুল হলে
     * রেকর্ড **নীরবে** বাদ পড়ত।
     */
    public function pull(Request $request, string $module): JsonResponse
    {
        $user = $this->staff($request);
        $deviceId = $this->deviceId($request);

        if (! $this->registry->knowsModule($module)) {
            return response()->json([
                'message' => __('sync.module_unknown', ['module' => $module]),
            ], 404);
        }

        // ⛔ বন্ধ মডিউলের সিঙ্কও বন্ধ — কোম্পানির বা এই শাখার সুইচে; আগে মেনু লুকাত, অথচ পুশ-পুল চলত (Api/Sync নিরীক্ষা,
        // ১৪ অক্টোবর ২০২৬; [[ASwitchedOffModuleStillSyncedTest]])
        app(PhoneModules::class)->refuseUnlessReachable($module);

        $this->sync->register($user, $deviceId, $request->header('X-App-Version'), $request->header('X-Platform'));

        /*
         * ১ থেকে ১০০০ — উপরের সীমাটা সার্ভারের, ফোনের চাওয়া নয়। একটা
         * ফোন `limit=100000` চাইলে সার্ভারের স্মৃতি ফুরাত, আর সেটা
         * ফোনের নয় সার্ভারের সমস্যা হত।
         */
        $limit = max(1, min(1000, (int) $request->query('limit', '500')));

        /*
         * ⭐ পরের পাতা — গ১৮ (৪ অক্টোবর ২০২৬)। নতুন অ্যাপ `cursor` পাঠায় (প্রথম পাতায় খালি) — সার্ভার কিছু মনে রাখে না;
         * পুরনো অ্যাপ ঘরটা পাঠায়ই না, তখন কার্সর এই যন্ত্রের `sync_states`-এ ([[SyncService::pull()]])।
         */
        $paged = $request->query->has('cursor');
        $cursor = $paged ? PhoneInput::text($request, 'cursor', '') : null;

        return response()->json($this->sync->pull($user, $deviceId, $module, $limit, $cursor, $paged));
    }

    /**
     * `POST /sync/{module}/pull-complete` — "পুরোটা পেয়েছি"।
     *
     * ── ⚠️ ফোনকে বিশ্বাস করা হচ্ছে, আর সেটা জেনেবুঝে ────────────────
     * সার্ভার জানে না ফোন সত্যিই সব লিখতে পেরেছে কি না। কিন্তু
     * বিকল্পটা আরও খারাপ: সার্ভার নিজে থেকে ওয়াটারমার্ক এগিয়ে দিলে
     * একটা হারিয়ে যাওয়া উত্তরের পর রেকর্ডগুলো **চিরতরে** বাদ পড়ত।
     *
     * ভুল করে না-ডাকার শাস্তি কেবল একই ডেটা আবার নামা। ভুল করে
     * ডাকার শাস্তি হারানো ডেটা। তাই সিদ্ধান্তটা ফোনের হাতে, আর নিয়মটা
     * দুই পাশেই লেখা।
     */
    public function pullComplete(Request $request, string $module): JsonResponse
    {
        $user = $this->staff($request);
        $deviceId = $this->deviceId($request);

        if (! $this->registry->knowsModule($module)) {
            return response()->json([
                'message' => __('sync.module_unknown', ['module' => $module]),
            ], 404);
        }

        // ⛔ বন্ধ মডিউলের সিঙ্কও বন্ধ — কোম্পানির বা এই শাখার সুইচে; আগে মেনু লুকাত, অথচ পুশ-পুল চলত (Api/Sync নিরীক্ষা,
        // ১৪ অক্টোবর ২০২৬; [[ASwitchedOffModuleStillSyncedTest]])
        app(PhoneModules::class)->refuseUnlessReachable($module);

        $this->sync->recordSuccessfulPull($deviceId, $module, $user);

        return response()->json(['ok' => true]);
    }

    /**
     * `GET /sync/{module}/last-sync` — এই ডিভাইস শেষ কবে পেয়েছে।
     *
     * সহায়তার জন্য: "আমার তালিকা পুরনো" অভিযোগ এলে প্রথম প্রশ্নটাই এটা।
     */
    public function lastSync(Request $request, string $module): JsonResponse
    {
        $this->staff($request);
        $deviceId = $this->deviceId($request);

        $at = $this->sync->lastSync($deviceId, $module);

        return response()->json([
            'lastSyncedAt' => $at?->toIso8601String(),
        ]);
    }

    /**
     * `GET /sync/conflicts` — যা নিয়ে মানুষ সিদ্ধান্ত নেবেন।
     *
     * ⚠️ **অডিট-স্তরের অনুমতি, মডিউলের নয়** — সারিটায় ফোনের রূপ আর
     * সার্ভারের রূপ **দুইটাই** আছে, অর্থাৎ ওটা দুই পাশের যোগফলের চেয়ে
     * বেশি গোপন। যিনি অর্ডার দেখতে পান তিনি এটা দেখতে পাওয়ার কথা নয়।
     */
    public function conflicts(Request $request): JsonResponse
    {
        $this->staff($request);

        /*
         * ⓘ উত্তরটা আগের মতোই একটা তালিকা — আজকের ফোন `List` পড়ে (mobile sync_history_api.dart); তাই পাতার খবর মাথায়
         * (`X-Total-Count`, `X-Has-More`), শরীরে নয়। পুরনো ফোন প্রথম পাতা, অর্থাৎ নতুন ১০০টা পায় (পুরো-ERP অডিট, ফোন)।
         */
        $page = $this->sync->conflicts($request->integer('page', 1));

        $rows = array_map(fn (SyncConflict $conflict) => [
            'id' => $conflict->public_id,
            'module' => $conflict->module,
            'entityType' => $conflict->entity_type,
            'entityId' => $conflict->entity_id,
            'reason' => $conflict->reason,
            'status' => $conflict->status,
            'detectedAt' => $conflict->detected_at->toIso8601String(),
        ], $page['rows']);

        return response()->json($rows)->withHeaders([
            'X-Total-Count' => (string) $page['total'],
            'X-Has-More' => $page['hasMore'] ? '1' : '0',
        ]);
    }

    public function resolveConflict(Request $request, string $conflict): JsonResponse
    {
        $user = $this->staff($request);

        $row = SyncConflict::query()->where('public_id', $conflict)->firstOrFail();

        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->sync->resolveConflict($row, $user, $validated['note'] ?? null);

        return response()->json(['ok' => true]);
    }

    /**
     * কর্মী, ডিলার নয়।
     *
     * `auth:sanctum` টোকেনধারীকে ঢুকতে দেয়; এটা নিশ্চিত করে তিনি একজন
     * `User` — কারণ [[SyncService]] আর হ্যান্ডলারগুলো `User`-এর জিনিস
     * ধরে নিয়েছে (`current_company_id`, রোল)। ডিলারের পোর্টাল আলাদা
     * গার্ডে চলে, আর সেই দিকটা এখনো টোকেন পায় না।
     */
    private function staff(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * প্রতিটা সিঙ্ক কলে `deviceId` — না থাকলে কিছুই করা যায় না।
     *
     * ৪২২ নয়, ৪০০: এটা ব্যবহারকারীর ভুল নয়, অ্যাপের। কোনো মানুষ এই
     * ঘরটা টাইপ করেন না।
     */
    private function deviceId(Request $request): string
    {
        $asked = trim(PhoneInput::text($request, 'deviceId', ''));

        /*
         * ⛔ যন্ত্রের নাম টোকেনের নিজের নাম থেকে — `sync:<deviceId>` ([[AuthController::issue()]]), কর্মক্ষেত্র-দরজার মতো
         * ([[WorkspaceApiController::deviceOf()]])। পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, ফোন ⚠️৭: আগে নাম আসত কেবল `?deviceId=`
         * থেকে — অন্যের যন্ত্রের নাম জানলে তার জলছাপ মোছা, pull-complete করে সারি হারানো, বা যন্ত্রটা নিজের নামে সরানো
         * যেত। ⓘ ফোন একই নাম পাঠায় (লগইনের যন্ত্রই), তাই অ্যাপে কিছু বদলায় না; অন্য নাম পাঠালে ফেরে। `?deviceId=` আগের
         * মতোই লাগে ([[TheSyncPushNeverWorkedForARealPhoneTest]]); নামহীন টোকেনে (পরীক্ষার Sanctum::actingAs) কেবল সেটাই।
         */
        abort_if($asked === '' || mb_strlen($asked) > 64, 400, __('sync.device_unknown'));

        $token = $request->user()?->currentAccessToken();
        $prefix = AuthController::ACCESS.':';

        if ($token instanceof PersonalAccessToken && str_starts_with((string) $token->name, $prefix)) {
            abort_if($asked !== substr((string) $token->name, strlen($prefix)), 403, __('sync.device_not_yours'));
        }

        return $asked;
    }
}
