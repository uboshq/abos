<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Kiosk\KioskEngine;
use App\Core\Engines\Kiosk\KioskRefused;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\TokenDoorKey;
use App\Http\Controllers\Controller;
use App\Core\Engines\Consent\ConsentEngine;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Queue\QueueErrors;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — শাখার ট্যাবলেটে নিজে চেক-ইন (কিয়স্ক; abos-64): কাজ [[KioskEngine]]-এ, দরজা [[\App\Modules\Beauty\TokenDoors\BeautyKioskDoor]]।
 *
 * ⓘ ডেস্ক (লাইন চালানোর চাবি) নতুন চাবি বানিয়ে ট্যাবলেটে খোলে — চাবি দেখা যায় কেবল তখনই (রাখা থাকে sha256), নতুন চাবিতে পুরোনো ট্যাবলেট বন্ধ।
 * ⛔ ট্যাবলেট সবার — উত্তরে কেবল "এসেছেন" আর সময়, বা টোকেন নম্বর; অন্য কারো নাম বা বুকিং কখনো নয়।
 */
final class KioskController extends Controller
{
    public function __construct(private readonly KioskEngine $engine) {}

    /** ডেস্ক: এই শাখার নতুন চাবি → ট্যাবলেটের পাতা */
    public function key(): RedirectResponse
    {
        $branch = (int) CompanyContext::branchId();
        $token = Str::random(40);
        $done = DB::transaction(fn (): int => BranchProfile::query()->where('branch_id', $branch)->lockForUpdate()->get()
            ->each(fn (BranchProfile $p) => $p->forceFill(['kiosk_token_hash' => hash('sha256', $token)])->save())->count());
        if ($done === 0) {
            throw ValidationException::withMessages(['kiosk' => __('beauty::foh.kiosk.no_profile')]);
        }

        return redirect()->route('beauty.kiosk.show', ['token' => $token]);
    }

    /** ফোন দেওয়ার পরের ধাপ কতক্ষণ ধরা থাকে (সেকেন্ড) — তারপর আবার ফোন */
    public const STEP_TTL = 300;

    public function show(Request $request, string $token): View
    {
        // ⓘ "আবার শুরু" — কেবল এই ট্যাবলেটের নিজের সেশনের ধাপ মোছা
        if ($request->boolean('new')) {
            $request->session()->forget('kiosk_step');
        }
        $step = $this->step($request);

        return view('beauty::foh.kiosk.show', [
            'action' => route('beauty.kiosk.check_in', ['token' => $token]),
            'pickAction' => route('beauty.kiosk.pick', ['token' => $token]),
            'walkInAction' => route('beauty.kiosk.walk_in', ['token' => $token]),
            'home' => route('beauty.kiosk.show', ['token' => $token]),
            'result' => $request->session()->get('kiosk_result'),
            'step' => $step === null ? null : ['rows' => $step['rows']],
        ]);
    }

    /**
     * ⭐ ধাপ 1 — ফোন: কাছের সময়ের বুকিং খোঁজা ([[KioskEngine::find()]]), কিছু বদলায় না। পর্দায় কেবল ঢাকা নাম আর সময় ("R*** · 10:30");
     *   বুকিংয়ের id সেশনে, পাতায় নয়। না মিললে কেবল "পাওয়া যায়নি" — কয়টা, কার, কিছু নয়; সেখান থেকে ওয়াক-ইন টোকেন নেওয়া যায়।
     */
    public function checkIn(Request $request, string $token): RedirectResponse
    {
        /** @var TokenDoorKey $key */
        $key = $request->attributes->get('token_door');
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);
        $branch = (int) $key->branchId;

        try {
            $found = $this->engine->find($branch, (string) $data['phone']);
        } catch (KioskRefused $e) {
            throw ValidationException::withMessages([$e->field => __('beauty::foh.kiosk.refuse.'.$e->reason)]);
        }
        $tz = (string) (BranchProfile::query()->where('branch_id', $branch)->value('timezone') ?: 'Asia/Dhaka');
        $request->session()->put('kiosk_step', [
            'branch' => $branch,
            'phone' => (string) $data['phone'],
            'ids' => array_map(fn (array $b) => $b['id'], $found),
            'rows' => array_map(fn (array $b) => [
                'who' => self::mask($b['name']),
                'at' => $b['starts_at']->setTimezone($tz)->format('H:i'),
            ], $found),
            'until' => time() + self::STEP_TTL,
        ]);

        return redirect()->route('beauty.kiosk.show', ['token' => $token]);
    }

    /** ⭐ ধাপ 2 — "হ্যাঁ, আমি": তালিকার এই সারির বুকিং "এসেছেন" ([[KioskEngine::arrive()]]) */
    public function pick(Request $request, string $token): RedirectResponse
    {
        /** @var TokenDoorKey $key */
        $key = $request->attributes->get('token_door');
        $step = $this->step($request);
        $data = $request->validate(['pick' => ['required', 'integer', 'min:0', 'max:4']]);
        $id = $step['ids'][(int) $data['pick']] ?? null;
        if ($step === null || $id === null || $step['branch'] !== (int) $key->branchId) {
            $request->session()->forget('kiosk_step');
            throw ValidationException::withMessages(['phone' => __('beauty::foh.kiosk.refuse.again')]);
        }

        try {
            $made = $this->engine->arrive((int) $key->branchId, (int) $id);
        } catch (KioskRefused $e) {
            $request->session()->forget('kiosk_step');
            throw ValidationException::withMessages(['phone' => __('beauty::foh.kiosk.refuse.again')]);
        }
        $request->session()->forget('kiosk_step');

        return redirect()->route('beauty.kiosk.show', ['token' => $token])->with('kiosk_result', $this->result($made, (int) $key->branchId));
    }

    /** ⭐ বুকিং পাওয়া যায়নি, বা নিজেরটা নেই — ওয়াক-ইন টোকেন, ধাপ 1-এর ফোনেই ([[KioskEngine::walkIn()]]) */
    public function walkIn(Request $request, string $token): RedirectResponse
    {
        /** @var TokenDoorKey $key */
        $key = $request->attributes->get('token_door');
        $step = $this->step($request);
        if ($step === null || $step['branch'] !== (int) $key->branchId) {
            throw ValidationException::withMessages(['phone' => __('beauty::foh.kiosk.refuse.again')]);
        }
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'services' => ['nullable', 'string', 'max:200'],
        ]);
        $services = array_values(array_filter(array_map('trim', explode('+', (string) ($data['services'] ?? '')))));

        try {
            $made = QueueErrors::wrap(fn () => $this->engine->walkIn((int) $key->branchId, $step['phone'], $data['name'] ?? null, $services));
        } catch (KioskRefused $e) {
            throw ValidationException::withMessages([$e->field => __('beauty::foh.kiosk.refuse.'.$e->reason)]);
        }
        $request->session()->forget('kiosk_step');

        return redirect()->route('beauty.kiosk.show', ['token' => $token])->with('kiosk_result', $this->result($made, (int) $key->branchId));
    }

    /** "Rumana" → "R***" — ট্যাবলেট সবার, নাম পুরো নয় */
    public static function mask(?string $name): string
    {
        $first = mb_substr(trim((string) $name), 0, 1);

        return ($first === '' ? '' : mb_strtoupper($first)).'***';
    }

    /** @return array{branch: int, phone: string, ids: list<int>, rows: list<array{who: string, at: string}>, until: int}|null */
    private function step(Request $request): ?array
    {
        $step = $request->session()->get('kiosk_step');
        if (! is_array($step) || ($step['until'] ?? 0) < time()) {
            return null;
        }

        return $step;
    }

    /**
     * @param  array{kind: string, booking_id: ?int, ticket_id: ?int, consent_id: ?int}  $made
     * @return array{kind: string, at: ?string, token: ?string, consent_url: ?string}
     */
    private function result(array $made, int $branchId): array
    {
        $at = null;
        if ($made['booking_id'] !== null) {
            $raw = Appointment::query()->withoutGlobalScopes()->whereKey($made['booking_id'])->value('starts_at');
            $tz = (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
            $at = $raw === null ? null : CarbonImmutable::parse((string) $raw, 'UTC')->setTimezone($tz)->format('H:i');
        }
        $number = $made['ticket_id'] === null ? null : QueueTicket::query()->withoutGlobalScope('user-branch')->whereKey($made['ticket_id'])->value('number');

        return [
            'kind' => $made['kind'],
            'at' => $at,
            'token' => $number === null ? null : QueueEngine::token((int) $number),
            // ⛔ সম্মতির লিংক পর্দায় লেখা নয়, কেবল QR — অতিথি নিজের ফোনে খোলেন (Tab3-এর review, 19 ডিসেম্বর)
            'consent_url' => $made['consent_id'] === null ? null : app(ConsentEngine::class)->link((int) $made['consent_id']),
        ];
    }
}
