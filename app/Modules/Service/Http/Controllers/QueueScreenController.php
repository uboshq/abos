<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৫ (১৯ ডিসেম্বর ২০২৬) — অপেক্ষার ঘরের পর্দা (RepairDesk "queue display"): টিভিতে চলমান আর প্রস্তুত কাজ,
 *   নিজে নিজে ৩০ সেকেন্ডে ফেরে। ⛔ লগইন করা পর্দা (কাজ দেখার চাবি) — খোলা ঠিকানা নয়; নামের কেবল প্রথম অক্ষর, ফোন/যন্ত্রের
 *   খুঁটিনাটি নয়, নম্বরের শেষ চার অঙ্ক। হেডারের শাখা মানে।
 */
final class QueueScreenController extends Controller
{
    public function __invoke(Request $request): View
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereIn('status', JobCard::OPEN_STATES)
            ->orderBy('received_at')->limit(120)->get(['id', 'document_no', 'customer_name', 'status', 'received_at']);
        $row = fn (JobCard $j): array => ['no' => self::tail((string) $j->document_no), 'name' => self::mask((string) $j->customer_name)];

        return view('service::queue.screen', [
            'working' => $jobs->where('status', '!=', JobCard::READY)->take(40)->map($row)->values()->all(),
            'ready' => $jobs->where('status', JobCard::READY)->take(40)->map($row)->values()->all(),
        ]);
    }

    /** ⓘ নম্বরের শেষ চার অক্ষর — রসিদে যা আছে তা মেলাতে যথেষ্ট */
    public static function tail(string $no): string
    {
        return mb_strlen($no) > 4 ? '…'.mb_substr($no, -4) : $no;
    }

    /** ⓘ প্রতিটা শব্দের প্রথম অক্ষর, বাকিটা ঢাকা: "Rahim Uddin" → "R••• U•••" */
    public static function mask(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];

        return implode(' ', array_map(fn (string $w): string => $w === '' ? '' : mb_substr($w, 0, 1).'•••', array_slice($words, 0, 2)));
    }
}
