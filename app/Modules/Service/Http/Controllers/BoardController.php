<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ কাজের বোর্ড (কানবান) — প্রতি ধাপে এক কলাম, প্রতিটা কার্ডে টেকনিশিয়ান, ধাপে কতক্ষণ, SLA পেরোলে লাল, জরুরি আগে (S3, অংশ ৪)।
 * ⓘ টেনে সরানো নেই — কার্ডের ধাপের বোতাম দিয়ে সরে; নিয়ম একটাই জায়গায় ([[JobWorkflow::NEXT]])।
 */
class BoardController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:viewAny,'.JobCard::class)];
    }

    public function __invoke(Request $request): View
    {
        $tech = $request->integer('technician') ?: null;
        $jobs = JobCard::query()->with(['technician.user', 'contract'])
            ->whereIn('status', JobCard::BOARD)
            ->when($tech !== null, fn ($q) => $q->where('technician_id', $tech))
            ->orderByDesc('express')->orderBy('stage_since')
            ->limit(600)->get()
            ->groupBy('status');

        return view('service::board', [
            'menu' => $this->menu->forUser($request->user()),
            'columns' => collect(JobCard::BOARD)->mapWithKeys(fn ($s) => [$s => $jobs->get($s, collect())]),
            'technicians' => Technician::query()->with('user')->where('is_active', true)->get()
                ->mapWithKeys(fn (Technician $t) => [$t->id => $t->name()])->all(),
            'technician' => $tech,
            'targets' => app(\App\Modules\Service\Services\ServiceReports::class)->targets(now()), // ⭐ ফাঁক ১৫২
            // ⭐ ফাঁক ১৮৪ — ধাপপ্রতি কাজের সীমা (WIP): গোনা পুরো শাখার, টেকনিশিয়ান বাছলেও
            'limits' => JobCard::wipLimits(),
            // ⭐ ফাঁক ১৯৭ — কার্ড থেকেই সোজা ধাপ বদল: কারণ, ফল বা পরীক্ষা লাগে এমন ধাপ (প্রস্তুত, বাতিল, ফেরানো, অমেরামতযোগ্য) কাজের পাতায়
            'quick' => $jobs->flatten(1)->mapWithKeys(fn (JobCard $j) => [$j->id => array_values(array_diff(app(\App\Modules\Service\Services\JobWorkflow::class)->nextFor($j),
                [JobCard::READY, JobCard::CANCELLED, JobCard::DECLINED, JobCard::UNREPAIRABLE]))])->all(),
            'counts' => JobCard::query()->whereIn('status', JobCard::BOARD)->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(),
        ]);
    }
}
