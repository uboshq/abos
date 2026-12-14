<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Support\PerPage;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ প্ল্যাটফর্ম-কর্মীর কাজের খাতা — আলাদা পর্দা (মালিক, ১৫ ডিসেম্বর ২০২৬: "প্ল্যাটফর্ম কর্মীর কে কি কাজ করলো এটারও হিস্ট্রিটা খুব স্পেশাল ভাবে … আলাদা পর্দা")।
 * ⓘ কে · কোন কোম্পানিতে · কী · আগে → পরে · কারণ · IP/যন্ত্র · কখন; বড় কাজ লাল। খাতা কেবল পড়া — বদলানো বা মোছার কোনো দরজা নেই।
 */
final class PlatformActivityController extends PlatformController
{
    public function index(Request $request): View
    {
        $this->authorizePlatform('view');

        $q = PlatformEvent::query()->with(['user', 'company'])->latest('id');
        foreach (['user_id', 'company_id', 'action'] as $f) {
            if ($v = $request->query($f)) {
                $q->where($f, $v);
            }
        }
        if ($request->boolean('major')) {
            $q->where('major', true);
        }
        if ($from = $request->query('from')) {
            $q->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->query('to')) {
            $q->whereDate('created_at', '<=', $to);
        }

        return $this->page('activity', [
            'events' => $q->paginate(PerPage::of())->withQueryString(),
            'staff' => User::query()->whereIn('id', PlatformEvent::query()->whereNotNull('user_id')->distinct()->pluck('user_id'))->orderBy('name')->get(['id', 'name', 'email', 'platform_role']),
            'companies' => Company::query()->whereIn('id', PlatformEvent::query()->whereNotNull('company_id')->distinct()->pluck('company_id'))->get(),
            'actions' => PlatformEvent::query()->distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
