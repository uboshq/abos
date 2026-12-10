<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Engines\Audit\AuditEngine;
use App\Http\Controllers\Controller;
use App\Models\SyncDevice;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * ⭐ "আমার ফোনগুলো" — কোন কোন ফোনে আমি ঢোকা, আর একটা থেকে বের করে দেওয়া (প্রোফাইল মেনু, অ্যাপ ০.৪.৪১; a6, ২০ অক্টোবর ২০২৬)।
 *
 * ── এক সারি = এক ফোন, টোকেন নয় ────────────────────────────────────────
 * প্রতিটা লগইনে [[AuthController::issue()]] দুইটা টোকেন বানায় — `sync:<deviceId>` (access, ৩০ মিনিট) আর
 * `refresh:<deviceId>` (৩০ দিন)। ⓘ নামের `:`-এর পরের অংশটাই ফোনের নিজের id (অ্যাপের `TokenStorage.deviceId()`), তাই
 * ঐ অংশ ধরে জোড়া বাঁধা হয়। ⛔ টোকেন ধরে সারি দিলে এক ফোন দুইবার দেখাত, আর একটা মুছলে অন্যটা বেঁচে থাকত।
 *
 * ── ⛔ id অস্বচ্ছ ─────────────────────────────────────────────────────
 * ফোনের কাঁচা deviceId বা টোকেনের সারি-নম্বর বাইরে যায় না: id = মানুষ + deviceId-র HMAC (অ্যাপের চাবিতে)। ⓘ টোকেনের
 * সারি-নম্বর প্রতিটা নবায়নে বদলায় (পুরনো মুছে নতুন), তাই সেটা id হলে তালিকা খোলা থাকতেই "বের করুন" ৪০৪ দিত।
 *
 * ── ⚠️ নাম কোথা থেকে ──────────────────────────────────────────────────
 * লগইন কেবল `platform` (android/ios) আর `appVersion` পাঠায়, ফোনের মডেল নয় ([[SyncService::register()]] → `sync_devices`)।
 * তাই নাম = "Android ফোন · ০.৪.৪০ · #AB12" — শেষের চার অক্ষর id-র, যাতে একই রকম দুইটা ফোন আলাদা চেনা যায়।
 *
 * ⓘ কেবল ফোনের টোকেন — ওয়েবের সেশন এখানে নয়; সেগুলোর নিজের পাতা আছে (governance, "বের করে দিন"), ছোঁয়া হয়নি।
 */
final class MeDevicesController extends Controller
{
    public function __construct(private readonly AuditEngine $audit) {}

    public function index(Request $request): JsonResponse
    {
        $user = $this->staff($request);
        $current = $this->currentDeviceOf($user);

        /*
         * ⭐ পাতা ভাগ করা — এক ফোন এক সারি, তাই পাতাটা **refresh টোকেনের** উপর (a6, ২০ অক্টোবর ২০২৬)।
         * ⓘ প্রতিটা লগইন আর নবায়ন ঠিক একটা refresh টোকেন বানায় ([[AuthController::issue()]]), আর তার মেয়াদ (৩০ দিন)
         * access-এর (৩০ মিনিট) চেয়ে লম্বা — তাই "ঢোকা ফোন" = মেয়াদ না-ফুরোনো refresh টোকেন, এক সারি করে।
         * ⭐ সাজানো "শেষ ব্যবহার" ধরে: জোড়ার দুই টোকেনের সবচেয়ে নতুন ব্যবহার (না থাকলে বানানোর সময়), উপ-কোয়েরিতে।
         */
        $refreshPrefix = AuthController::REFRESH.':';
        $page = $user->tokens()
            ->where('name', 'like', $refreshPrefix.'%')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->select('personal_access_tokens.*')
            ->selectSub(fn ($q) => $q->from('personal_access_tokens as pair')
                ->selectRaw('MAX(COALESCE(pair.last_used_at, pair.created_at))')
                ->whereColumn('pair.tokenable_type', 'personal_access_tokens.tokenable_type')
                ->whereColumn('pair.tokenable_id', 'personal_access_tokens.tokenable_id')
                ->whereRaw('pair.name IN (CONCAT(?, SUBSTRING(personal_access_tokens.name, ?)), personal_access_tokens.name)',
                    [AuthController::ACCESS.':', strlen($refreshPrefix) + 1]),
                'pair_used_at')
            ->orderByDesc('pair_used_at')
            ->orderByDesc('personal_access_tokens.id')
            ->paginate(20);

        $devices = $page->getCollection()
            ->map(fn (PersonalAccessToken $token): ?string => $this->deviceIn((string) $token->name))
            ->filter()
            ->values()
            ->all();

        $found = collect($this->devicesOf($user, $devices))->keyBy('device');

        $rows = collect($devices)
            ->map(fn (string $device): ?array => $found->get($device))
            ->filter()
            ->map(fn (array $device): array => [
                'id' => $device['id'],
                'name' => $device['name'],
                'platform' => $device['platform'],
                'app_version' => $device['app_version'],
                'last_used_at' => $device['last_used_at']?->toIso8601String(),
                'created_at' => $device['created_at']?->toIso8601String(),
                'current' => $current !== null && $device['device'] === $current,
            ])
            ->values()
            ->all();

        // ⓘ ফোনের অন্য তালিকার একই ঘর ([[PhonePaperApiController::index()]])
        return response()->json([
            'data' => $rows,
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    /**
     * ⛔ একটা ফোন থেকে বের করে দেওয়া — access আর refresh দুইটাই (চুরি যাওয়া ফোনের উত্তর)।
     *
     * ⓘ কেবল নিজের: খোঁজা হয় নিজের টোকেনের মধ্যেই, তাই অন্যের id এখানে মেলেই না → ৪০৪। ⭐ নিজের এই ফোনটাও বের করা
     * যায় — তখন এই ফোনেরই পরের অনুরোধ ৪০১। ⚠️ refresh টোকেনও যায়, নাহলে ঐ ফোন ৪০১ পেয়ে নবায়ন করে আবার ঢুকে পড়ত।
     */
    public function destroy(Request $request, string $device): Response
    {
        abort_unless($this->signOut($this->staff($request), $device), 404);

        return response()->noContent();
    }

    /**
     * ⭐ ওয়েবের "আমার প্রোফাইল"-এর "আমার ফোনগুলো" — একই তালিকা, নতুনটা আগে (২০ নভেম্বর ২০২৬, মালিকের ok — প্রোফাইলের নমুনা গ)।
     * ⓘ ফোনের তালিকার মতো পাতা নেই — একজনের ফোন হাতে গোনা।
     *
     * @return list<array{id: string, name: string, platform: ?string, app_version: ?string, last_used_at: ?Carbon, pin: bool}>
     */
    public function listFor(User $user): array
    {
        return collect($this->devicesOf($user))
            ->sortByDesc(fn (array $d) => $d['last_used_at']?->getTimestamp() ?? 0)
            ->map(fn (array $d): array => [
                'id' => $d['id'], 'name' => $d['name'], 'platform' => $d['platform'],
                'app_version' => $d['app_version'], 'last_used_at' => $d['last_used_at'], 'pin' => $d['pin'],
            ])
            ->values()
            ->all();
    }

    /**
     * ⛔ একটা ফোন বের করা — ফোনের `DELETE /me/devices/{id}` আর ওয়েবের "বাদ দিন" একই পথে। নিজের টোকেনের মধ্যেই খোঁজা; না মিললে false।
     */
    public function signOut(User $user, string $device): bool
    {
        $found = collect($this->devicesOf($user))->firstWhere('id', $device);

        if ($found === null) {
            return false;
        }

        $user->tokens()
            ->whereIn('name', [
                AuthController::ACCESS.':'.$found['device'],
                AuthController::REFRESH.':'.$found['device'],
            ])
            ->delete();

        // ⓘ লগআউটের মতোই — বের হওয়া ফোনে আর ঘণ্টার খবর যায় না ([[AuthController::logout()]])
        SyncDevice::query()->withoutGlobalScopes()
            ->where('device_id', $found['device'])->where('user_id', $user->id)
            ->update(['push_token' => null, 'push_token_at' => null]);

        // ⓘ কারণের ঘরে কেবল ফোনের নাম — টোকেন বা কাঁচা deviceId খাতায় নয়
        $this->audit->recordAction($user, 'device_signed_out', $found['name']);

        return true;
    }

    private function staff(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403, 'staff-token-only');

        return $user;
    }

    /**
     * @param  list<string>|null  $only  কেবল এই deviceId-গুলো (তালিকার এক পাতা); null = সব (বের করার খোঁজ)
     * @return list<array{id: string, device: string, name: string, platform: ?string, app_version: ?string,
     *     pin: bool, last_used_at: ?Carbon, created_at: ?Carbon}>
     */
    private function devicesOf(User $user, ?array $only = null): array
    {
        $tokens = $user->tokens()
            ->when($only !== null, fn ($q) => $q->whereIn('name', collect($only)->flatMap(fn (string $device): array => [
                AuthController::ACCESS.':'.$device, AuthController::REFRESH.':'.$device,
            ])->all()))
            ->where(fn ($q) => $q->where('name', 'like', AuthController::ACCESS.':%')
                ->orWhere('name', 'like', AuthController::REFRESH.':%'))
            ->get(['id', 'name', 'last_used_at', 'created_at']);

        $byDevice = $tokens->groupBy(fn (PersonalAccessToken $token): string => (string) $this->deviceIn((string) $token->name))
            ->forget('');

        if ($byDevice->isEmpty()) {
            return [];
        }

        $phones = SyncDevice::query()->withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->whereIn('device_id', $byDevice->keys()->all())
            ->get(['device_id', 'platform', 'app_version', 'pin_hash'])
            ->keyBy('device_id');

        // ⓘ সারির ধরন এক জায়গায় — [[deviceRow()]]-এর @return; ফেরে সাধারণ list (listFor()-এর মতো ->values()->all()), কারণ এই
        //   Laravel-এর Collection-এর TValue invariant — Collection<int, shape> ঘোষণা হুবহু একই ধরনও মানত না (PHPStan L5, Mac ১০ ডিসেম্বর ২০২৬)
        return $byDevice
            ->map(fn (Collection $pair, int|string $device): array => $this->deviceRow($user, (string) $device, $pair, $phones->get((string) $device)))
            ->values()
            ->all();
    }

    /**
     * এক ফোনের সারি — তার access/refresh টোকেনের জোড়া থেকে। ⚠️ সংখ্যার মতো deviceId-কে PHP চাবিতে int বানায় — তাই ডাকার আগে লেখা-রূপে।
     *
     * @param  Collection<int, PersonalAccessToken>  $pair
     * @return array{id: string, device: string, name: string, platform: ?string, app_version: ?string,
     *     pin: bool, last_used_at: ?Carbon, created_at: ?Carbon}
     */
    private function deviceRow(User $user, string $device, Collection $pair, ?SyncDevice $phone): array
    {
        $id = substr(hash_hmac('sha256', $user->id.'|'.$device, (string) config('app.key')), 0, 32);

        $used = $pair->pluck('last_used_at')->filter()->max();
        $last = $used ?? $pair->pluck('created_at')->filter()->max();
        $first = $pair->pluck('created_at')->filter()->min();

        return [
            'id' => $id,
            'device' => $device,
            'name' => $this->nameOf($phone?->platform, $phone?->app_version, $id),
            'platform' => $phone?->platform,
            'app_version' => $phone?->app_version,
            // ⭐ অ্যাপ PIN দিয়ে খোলে (নমুনা, পর্দা ২৭: "ফোন · PIN + আঙুল"; [[AppPin]]) — কেবল হ্যাঁ/না, ছাপ কখনো নয়
            'pin' => filled($phone?->getAttribute('pin_hash')),
            // ⓘ কখনো ব্যবহার হয়নি (এইমাত্র ঢোকা) — তখন টোকেন বানানোর সময়, যাতে সাজানো আর "শেষ কবে" দুটোই অর্থ রাখে
            'last_used_at' => $last instanceof Carbon ? $last : null,
            // ⚠️ নবায়নে জোড়া নতুন হয়, তাই এটা "শেষ লগইন বা নবায়ন" — প্রথম লগইনের দিন কোথাও লেখা নেই (মাইগ্রেশন ছাড়া)
            'created_at' => $first instanceof Carbon ? $first : null,
        ];
    }

    private function deviceIn(string $name): ?string
    {
        foreach ([AuthController::ACCESS, AuthController::REFRESH] as $kind) {
            if (str_starts_with($name, $kind.':') && strlen($name) > strlen($kind) + 1) {
                return substr($name, strlen($kind) + 1);
            }
        }

        return null;
    }

    private function currentDeviceOf(User $user): ?string
    {
        $token = $user->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $this->deviceIn((string) $token->name) : null;
    }

    private function nameOf(?string $platform, ?string $version, string $id): string
    {
        $kind = match (strtolower((string) $platform)) {
            'android' => __('core.devices.android'),
            'ios' => __('core.devices.ios'),
            default => __('core.devices.phone'),
        };

        $parts = [$kind];

        if (filled($version)) {
            $parts[] = (string) $version;
        }

        $parts[] = '#'.strtoupper(substr($id, 0, 4));

        return implode(' · ', $parts);
    }
}
