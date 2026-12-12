<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Contracts\SalesOffers;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\QrCode;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Pos\Support\CustomerDisplayState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * ⭐ ক্রেতার দিকের ডিসপ্লে — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা "ক্রেতার-ডিসপ্লে-নমুনা.html", "ওকে")।
 *
 * কাউন্টারের দ্বিতীয় মনিটর, ট্যাব বা টিভিতে একটা পাতা: বিক্রি চলছে / পরিশোধ শেষ / কেউ নেই (অফার)।
 * ⓘ একই কম্পিউটারে দ্বিতীয় মনিটর হলে কাউন্টার ব্রাউজারের ভিতরেই সাথে সাথে পাঠায় (BroadcastChannel); অন্য যন্ত্র (ট্যাব/টিভি)
 * একই লগইনে খুললে এই রিলে থেকে প্রতি সেকেন্ডে পড়ে। ⓘ জোড়া = একই কোম্পানি, একই শাখা, একই কাউন্টারের মানুষ।
 * ⛔ যা যায় তা কেবল [[CustomerDisplayState]]-এর সাদা তালিকা — কেনা দাম, লাভ, মজুদ, পুরনো বাকি কখনো নয়।
 */
final class CustomerDisplayController
{
    /** ⓘ শেষ পাঠানোর পর এতক্ষণ পর্দা রাখা — কাউন্টার বন্ধ হলে পুরনো বিল সারাদিন ঝুলে থাকে না */
    private const KEEP_SECONDS = 900;

    public function __construct(private readonly SettingsService $settings) {}

    public function show(Request $request, SalesOffers $offers): View
    {
        $company = Company::query()->find(CompanyContext::id());
        $branch = CompanyContext::branchId() !== null ? Branch::query()->find(CompanyContext::branchId()) : null;
        $bn = app()->getLocale() === 'bn';

        return view('pos::display', [
            'shop' => (string) ($bn ? ($company->name_bn ?? null) : null) ?: (string) ($company->name_en ?? config('app.name')),
            'place' => trim(implode(' · ', array_filter([
                $branch !== null ? (string) (($bn ? $branch->address_bn : null) ?: $branch->address_en) : '',
                (string) ($branch->phone ?? $company->phone ?? ''),
            ]))),
            'hours' => (string) $this->settings->get('pos.display.hours'),
            'wifi' => (string) $this->settings->get('pos.display.wifi'),
            'paidSeconds' => max(5, min(120, (int) $this->settings->get('pos.display.paid_seconds'))),
            'loyalty' => $offers->enabled(),
            'offers' => CompanyContext::branchId() !== null ? $offers->showcase((int) CompanyContext::branchId()) : [],
            'stateUrl' => route('pos.display.state'),
        ]);
    }

    /** ডিসপ্লে যা পড়ে — শেষ পাঠানো অবস্থা, নইলে "কেউ নেই" */
    public function state(Request $request): JsonResponse
    {
        $state = Cache::get(self::key($request));
        $state = is_array($state) ? $state : ['phase' => 'idle'];

        // ⓘ QR-এর ছবি সার্ভারেই — ডিসপ্লেতে কোনো QR লাইব্রেরি লাগে না, আর লেখাটা আগেই যাচাই করা
        if (($state['qr'] ?? null) !== null) {
            // ⓘ <img>-এর data: ঠিকানা (CSP img-src-এ data: খোলা) — পাতায় SVG ঢালা (x-html) লাগে না
            $state['qr_src'] = 'data:image/svg+xml;base64,'.base64_encode(QrCode::svg((string) $state['qr'], 5, 2));
        }

        return response()->json($state)->header('Cache-Control', 'no-store');
    }

    /** কাউন্টার যা পাঠায় — সাদা তালিকা পেরিয়ে তবেই রাখা */
    public function push(Request $request): Response
    {
        Cache::put(self::key($request), CustomerDisplayState::clean($request->all()), self::KEEP_SECONDS);

        return response()->noContent();
    }

    /** ⓘ এক কাউন্টার = এক কোম্পানি, এক শাখা, এক মানুষ — অন্য কাউন্টারের বিল এই পর্দায় আসে না */
    public static function key(Request $request): string
    {
        return 'pos-display:'.CompanyContext::id().':'.CompanyContext::branchId().':'.$request->user()?->getAuthIdentifier();
    }
}
