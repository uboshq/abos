<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Services\CalendarFeeds;
use App\Modules\Crm\Support\ModulesOn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * "আমার দিন"-এর iCal লিংক ([[CalendarFeeds]]): বানানো/বন্ধ (লগইন করা কর্মী) আর ক্যালেন্ডারের পড়া (লগইন নেই, চাবিই চাবি)।
 *
 * ⛔ পড়ার সময়ও দেখা হয়: মানুষটা এখনো সচল, এই কোম্পানির, আর crm.activity.view চাবি আছে, CRM চালু — নইলে ৪০৪।
 */
final class CalendarFeedController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly CalendarFeeds $feeds,
        private readonly ModulesOn $modules,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.activity.view', except: ['read'])];
    }

    public function make(Request $request): RedirectResponse
    {
        $token = $this->feeds->issue((int) CompanyContext::id(), (int) $request->user()->id);

        return back()->with('saved', __('crm::activity.feed_made'))->with('feed_url', route('crm.calendar.read', $token));
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->feeds->stop((int) CompanyContext::id(), (int) $request->user()->id);

        return back()->with('saved', __('crm::activity.feed_stopped'));
    }

    public function read(string $token): Response
    {
        $feed = $this->feeds->find($token);
        abort_if($feed === null, 404);
        CompanyContext::set((int) $feed->company_id);
        abort_unless($this->modules->guestDoorOpen(), 404);
        $user = User::query()->whereKey($feed->user_id)->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey($feed->company_id))->first();
        abort_if($user === null || ! $user->can('crm.activity.view'), 404);
        $feed->forceFill(['last_read_at' => now()])->saveQuietly();

        return response($this->feeds->ics($feed), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="my-day.ics"',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
