<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Kiosk\KioskEngine;
use App\Core\Engines\Kiosk\KioskRefused;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\TokenDoorKey;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Consent\BeautyConsentStore;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Consent;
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

    public function show(Request $request, string $token): View
    {
        return view('beauty::foh.kiosk.show', [
            'action' => route('beauty.kiosk.check_in', ['token' => $token]),
            'home' => route('beauty.kiosk.show', ['token' => $token]),
            'result' => $request->session()->get('kiosk_result'),
        ]);
    }

    public function checkIn(Request $request, string $token): RedirectResponse
    {
        /** @var TokenDoorKey $key */
        $key = $request->attributes->get('token_door');
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:80'],
            'services' => ['nullable', 'string', 'max:200'],
        ]);
        $services = array_values(array_filter(array_map('trim', explode('+', (string) ($data['services'] ?? '')))));

        try {
            $made = QueueErrors::wrap(fn () => $this->engine->checkIn((int) $key->branchId, (string) $data['phone'], $data['name'] ?? null, $services));
        } catch (KioskRefused $e) {
            throw ValidationException::withMessages([$e->field => __('beauty::foh.kiosk.refuse.'.$e->reason)]);
        }

        return redirect()->route('beauty.kiosk.show', ['token' => $token])->with('kiosk_result', $this->result($made, (int) $key->branchId));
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
        $consent = $made['consent_id'] === null ? null : Consent::query()->withoutGlobalScope('user-branch')->find($made['consent_id']);

        return [
            'kind' => $made['kind'],
            'at' => $at,
            'token' => $number === null ? null : QueueEngine::token((int) $number),
            'consent_url' => $consent === null ? null : BeautyConsentStore::link($consent),
        ];
    }
}
