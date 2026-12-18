<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobContact;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৮৬ — কাউন্টারের "আজ" পর্দা (RepairShopr-এর "front desk / today", ServiceTitan-এর "dispatch board"-এর দিনের অংশ):
 *   আজ যে কাজ দেওয়ার কথা আর যেগুলোর কথার দিন পেরিয়ে গেছে, প্রস্তুত হয়ে পড়ে আছে, আজকের বুকিং, আজ যাঁদের ফোন করার কথা,
 *   আজকের বাড়ির ভিজিট — এক পাতায়। হেডারের শাখা মানে; প্রতিটা ভাগে সবচেয়ে জরুরি ৫০টা (পুরো তালিকা নিজের পাতায়)।
 */
final class TodayController extends Controller implements HasMiddleware
{
    public const TAKE = 50;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.job.view')];
    }

    public function __invoke(Request $request): View
    {
        $today = Carbon::today();
        $jobs = fn () => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id');
        $working = array_values(array_diff(JobCard::OPEN_STATES, [JobCard::READY]));

        return view('service::today', [
            'menu' => $this->menu->forUser($request->user()),
            'today' => $today,
            'late' => $jobs()->whereIn('status', $working)->whereNotNull('promised_on')->whereDate('promised_on', '<', $today->toDateString())
                ->orderBy('promised_on')->limit(self::TAKE)->get(),
            'due' => $jobs()->whereIn('status', $working)->whereDate('promised_on', $today->toDateString())
                ->orderByDesc('express')->orderBy('id')->limit(self::TAKE)->get(),
            'ready' => $jobs()->where('status', JobCard::READY)->orderBy('stage_since')->limit(self::TAKE)->get(),
            'bookings' => ViewedBranch::narrow(Booking::query(), 'svc_bookings.branch_id')->whereIn('state', [Booking::NEW, Booking::ACCEPTED])
                ->whereNull('job_card_id')->whereDate('preferred_on', $today->toDateString())->orderBy('preferred_slot')->limit(self::TAKE)->get(),
            'calls' => JobContact::query()->with('job')->whereIn('job_card_id', $jobs()->whereIn('status', JobCard::OPEN_STATES)->select('svc_job_cards.id'))
                ->whereNotNull('next_at')->where('next_at', '<=', $today->copy()->endOfDay())
                ->whereNotExists(fn ($q) => $q->from('svc_job_contacts as later')->whereColumn('later.job_card_id', 'svc_job_contacts.job_card_id')->whereColumn('later.id', '>', 'svc_job_contacts.id'))
                ->orderBy('next_at')->limit(self::TAKE)->get(),
            'visits' => FieldVisit::query()->with(['job', 'technician.user'])->whereIn('state', FieldVisit::OPEN)
                ->whereIn('job_card_id', $jobs()->select('svc_job_cards.id'))
                ->whereDate('scheduled_at', $today->toDateString())->orderBy('scheduled_at')->limit(self::TAKE)->get(),
        ]);
    }
}
