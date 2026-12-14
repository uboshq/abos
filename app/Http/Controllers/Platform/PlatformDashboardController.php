<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformInvoice;
use App\Core\Platform\Models\PlatformRequest;
use App\Models\Company;
use Illuminate\View\View;

/** ⭐ প্ল্যাটফর্ম › ড্যাশবোর্ড — এক নজরে: কোম্পানি অবস্থা ধরে, অনুরোধ, ট্রায়াল শেষ হচ্ছে, বিল ও বকেয়া, শেষ কাজ (১৫ ডিসেম্বর ২০২৬) */
final class PlatformDashboardController extends PlatformController
{
    public function __invoke(): View
    {
        $this->authorizePlatform('view');

        $byStatus = Company::query()->whereNotIn('platform_status', ['vendor'])->selectRaw('platform_status, count(*) as n')->groupBy('platform_status')->pluck('n', 'platform_status');
        $open = PlatformInvoice::query()->whereIn('status', [PlatformInvoice::OPEN, PlatformInvoice::PARTLY]);

        return $this->page('dashboard', [
            'byStatus' => $byStatus,
            'pending' => PlatformRequest::query()->where('status', 'pending')->count(),
            'trialsEnding' => Company::query()->where('platform_status', 'trial')->whereDate('trial_ends_at', '<=', today()->addDays(7))->orderBy('trial_ends_at')->limit(8)->get(),
            'monthBilled' => (string) PlatformInvoice::query()->where('period', today()->format('Y-m'))->where('status', '!=', PlatformInvoice::VOID)->sum('total'),
            'monthPaid' => (string) PlatformInvoice::query()->where('period', today()->format('Y-m'))->sum('paid'),
            'due' => (string) (clone $open)->selectRaw('COALESCE(SUM(total - paid), 0) as d')->value('d'),
            'overdue' => (clone $open)->whereDate('due_on', '<', today())->with('company')->orderBy('due_on')->limit(8)->get(),
            'recent' => PlatformEvent::query()->with(['user', 'company'])->latest('id')->limit(10)->get(),
        ]);
    }
}
