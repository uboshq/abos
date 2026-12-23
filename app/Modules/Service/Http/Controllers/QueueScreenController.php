<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৫ (১৯ ডিসেম্বর ২০২৬) — অপেক্ষার ঘরের পর্দা (RepairDesk "queue display"): টিভিতে চলমান আর প্রস্তুত কাজ,
 *   নিজে নিজে ৩০ সেকেন্ডে ফেরে। নামের কেবল প্রথম অক্ষর; ফোন/যন্ত্রের খুঁটিনাটি নয়।
 * ⛔ রিভিউ (abos-64): টিভিতে কর্মীর লগইন রাখা নয় (ঠিকানা বদলালেই পুরো অধিকার) — পর্দা চলে কিয়স্ক-চাবির ঠিকানায়, লগইন ছাড়া, কেবল
 *   এই পাতা। চাবি কোম্পানির সেটিং `service.queue_token` (খালি = বন্ধ; বদলালে পুরোনো ঠিকানা বন্ধ)। কর্মী নিজের পর্দা থেকে খোলেন।
 */
final class QueueScreenController extends Controller
{
    /** ⓘ কর্মীর পথ (টিভিতে চাপলে সেখানে লগআউট হয়ে কেবল পর্দা থাকে): চাবি না থাকলে বানায় (কাজ ভাগ করার চাবিওয়ালা), তারপর হেডারের শাখার কিয়স্ক-ঠিকানায় পাঠায় */
    public function open(Request $request): RedirectResponse
    {
        $settings = app(SettingsService::class);
        $token = (string) $settings->get('service.queue_token', '');
        if ($token === '') {
            abort_unless($request->user()?->can('service.job.assign') ?? false, 403);
            $token = Str::random(40);
            $settings->set('service.queue_token', $token);
        }
        $branch = ViewedBranch::one() ?? CompanyContext::branchId();
        // ⓘ হেডারে "সব শাখা" — পর্দা এক শাখার; আগে কেবল ৪০৪ দিত, কেন তা না বলে (ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬)
        if ($branch === null) {
            return redirect()->route('service.job.index')->withErrors(['branch' => __('service::message.queue_pick_branch')]);
        }
        $code = strtolower((string) Company::query()->find(CompanyContext::id())?->code);

        return redirect()->route('service.queue.kiosk', ['company' => $code, 'branch' => $branch, 'token' => $token]);
    }

    public function kiosk(Request $request, string $company, int $branch, string $token): View
    {
        // ⛔ রিভিউ ২ (abos-64): টিভিতে কর্মী লগইন করে খুললে সেশন থেকে যেত (রিফ্রেশে চিরকাল জাগা) — কিয়স্কে ঢুকলেই লগআউট
        if (auth()->check()) {
            auth()->guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        abort_unless(preg_match('/^[a-z0-9_-]{2,30}$/', $company) === 1, 404);
        $c = Company::query()->whereRaw('LOWER(code) = ?', [$company])->first();
        abort_if($c === null, 404);
        CompanyContext::set((int) $c->id, null);
        $settings = app(SettingsService::class);
        $held = (string) $settings->get('service.queue_token', '');
        abort_unless((bool) $settings->get('service.enabled', false) && $held !== '' && hash_equals($held, $token), 404);
        abort_unless(Branch::query()->withoutGlobalScopes()->where('company_id', $c->id)->whereKey($branch)->exists(), 404);
        CompanyContext::set((int) $c->id, $branch);

        $base = fn () => JobCard::query()->withoutGlobalScope('user-branch')->where('branch_id', $branch);
        $row = fn (JobCard $j): array => ['no' => (string) $j->document_no, 'name' => self::mask((string) $j->customer_name)];

        return view('service::queue.screen', [
            // ⓘ রিভিউ: প্রস্তুত আলাদা প্রশ্নে, নতুন প্রস্তুত আগে — যিনি এখন দাঁড়িয়ে তাঁর কাজ বাদ পড়ে না
            'ready' => $base()->where('status', JobCard::READY)->orderByDesc('stage_since')->limit(40)
                ->get(['id', 'document_no', 'customer_name'])->map($row)->all(),
            'working' => $base()->whereIn('status', array_values(array_diff(JobCard::OPEN_STATES, [JobCard::READY])))
                ->orderByDesc('received_at')->limit(40)->get(['id', 'document_no', 'customer_name'])->map($row)->all(),
        ]);
    }

    /** ⓘ প্রতিটা শব্দের প্রথম অক্ষর, বাকিটা ঢাকা: "Rahim Uddin" → "R••• U•••" */
    public static function mask(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];

        return implode(' ', array_map(fn (string $w): string => $w === '' ? '' : mb_substr($w, 0, 1).'•••', array_slice($words, 0, 2)));
    }
}
