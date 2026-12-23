<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Service\Models\PriceItem;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ৩৭ (১৯ ডিসেম্বর ২০২৬) — মেরামতের দামের তালিকা, লগইন ছাড়া (দোকানের ওয়েবসাইট/ফেসবুকে লিংক)।
 * ⓘ কেবল চালু সারি, কেবল মজুরি আর ওয়ারেন্টির দিন — যন্ত্রাংশের দাম, কেনা দাম বা ভেতরের ধাপ নয়। ⛔ সেটিং বন্ধ = 404।
 */
final class PublicPriceController extends Controller
{
    public function __invoke(Request $request, string $company, SettingsService $settings): View
    {
        abort_unless(preg_match('/^[a-z0-9_-]{2,30}$/', $company) === 1, 404);
        $found = Company::query()->whereRaw('LOWER(code) = ?', [$company])->first();
        abort_if($found === null, 404);
        CompanyContext::set((int) $found->id, $found->defaultBranch()?->id);
        abort_unless((bool) $settings->get('service.enabled', false) && (bool) $settings->get('service.price_list_public', false), 404);

        // ⛔ `?q[]=x` অ্যারে — লেখা নয়, খালি খোঁজ (অতিথির পাতার অডিট, ২৪ ডিসেম্বর ২০২৬; আগে ৫০০)
        $q = mb_substr(trim(PhoneInput::text($request, 'q')), 0, 60);
        $like = addcslashes($q, '%_\\'); // ⓘ ক্রেতার % বা _ অক্ষর হিসেবেই
        $items = PriceItem::query()->where('is_active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('brand', 'like', '%'.$like.'%')->orWhere('model', 'like', '%'.$like.'%')
                ->orWhere('name', 'like', '%'.$like.'%')))
            ->orderBy('brand')->orderBy('model')->orderBy('name')->limit(300)
            ->get(['brand', 'model', 'name', 'device_type', 'labour_price', 'warranty_days']);

        return view('service::price.public', ['company' => $found, 'code' => $company, 'items' => $items, 'q' => $q]);
    }
}
