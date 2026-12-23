<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ API দলিল, বাংলা/English — নমুনা v6-এর পর্দা ২৭ (পরিকল্পনার গ-৯; ১০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ অন্য কোম্পানির প্রোগ্রামারের জন্য পাতা: শুরু, চাবি ও অনুমতি, একই পাঠানো দুবার, ভুলের উত্তর, পাঠানো (এন্ট্রি, মজুদ),
 *   পড়া (পণ্য, ডিস্ট্রিবিউটর, দোকান, SR, আমার পাঠানোর ফল), খবর (ওয়েবহুক ও যাচাই-চিহ্ন)। পুরো খুঁটিনাটি OpenAPI ফাইলে
 *   (`public/docs/sales-intel-openapi.yaml`) — এই পাতা তার পড়ার মতো রূপ, একই ঠিকানা আর ঘরের নাম।
 * ⓘ ভাষা `?lang=bn|en` — পর্দার ভাষা যা-ই হোক, দলিল যে ভাষায় চাওয়া হয় (প্রোগ্রামার প্রায়ই English চান)।
 * ⓘ চাবি বানানোর একই মানুষ (`sales_intel.settings.manage`) দেখেন, পাঠান; নতুন খোলা ঠিকানা নয়।
 */
final class ApiDocController implements HasMiddleware
{
    public const LANGS = ['bn', 'en'];

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.settings.manage')];
    }

    public function show(Request $request): View
    {
        $lang = in_array($request->query('lang'), self::LANGS, true) ? PhoneInput::text($request, 'lang') : (app()->getLocale() === 'en' ? 'en' : 'bn');

        return view('sales_intel::connect.docs', [
            'menu' => $this->menu->forUser($request->user()),
            'lang' => $lang,
            'base' => url('/api/v1/sales-intel/ext'),
        ]);
    }
}
