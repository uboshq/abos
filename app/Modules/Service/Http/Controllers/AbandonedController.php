<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ S5 — পড়ে থাকা যন্ত্র (পরিকল্পনার অংশ ৯): প্রস্তুত, কিন্তু অনেক দিন কেউ নিতে আসেননি।
 * ⓘ তালিকায় সব প্রস্তুত যন্ত্র, পুরনোটা আগে, কত দিন আর কতবার মনে করানো হয়েছে; `service.abandon_days` পেরোলে "পরিত্যক্ত" চিহ্ন দেওয়া যায়।
 * ⛔ চিহ্ন কেবল খবর — যন্ত্র বিক্রি বা নষ্ট করার সিদ্ধান্ত দোকানের নিয়মে, মানুষের হাতে; শর্তাবলিতে লেখা থাকে।
 */
class AbandonedController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.JobCard::class, only: ['index']),
            new Middleware('can:bill,job', only: ['mark']),
        ];
    }

    public function index(Request $request, SettingsService $settings): View
    {
        $jobs = JobCard::query()->where('status', JobCard::READY)
            ->when($request->boolean('abandoned'), fn ($q) => $q->whereNotNull('abandoned_at'))
            ->orderBy('stage_since')->paginate(PerPage::of())->withQueryString();

        return view('service::abandoned.index', [
            'menu' => $this->menu->forUser($request->user()),
            'jobs' => $jobs,
            'limit' => (int) $settings->get('service.abandon_days', 90),
        ]);
    }

    public function mark(JobCard $job, SettingsService $settings): RedirectResponse
    {
        $limit = (int) $settings->get('service.abandon_days', 90);
        abort_unless($job->abandoned_at === null && $job->stage_since !== null && $job->stage_since->diffInDays(now()) >= $limit, 422);
        // ⭐ ফাঁক ৪৯ — লোনার বাইরে থাকলে পরিত্যক্ত নয় (২১৫৬-এর জামানত খোলা থেকে যেত)
        if ($job->openLoaner() !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['job' => __('service::validation.close_with_loaner_out')]);
        }
        $job->forceFill(['abandoned_at' => Carbon::now()]);
        $job->forgetPasscode(); // ⭐ ফাঁক ২৫
        $job->save();

        return redirect()->route('service.abandoned.index')->with('saved', __('service::message.abandoned_marked', ['no' => $job->document_no]));
    }
}
