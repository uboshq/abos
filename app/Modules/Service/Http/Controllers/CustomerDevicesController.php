<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\JobCard;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ৯২ — গ্রাহকের যন্ত্রের তালিকা (installed base; SAP/Zoho FSM)।
 *
 * ⓘ একটা কাজ থেকে খোলা: সেই কাজের গ্রাহক — একই শাখায়, খাতার গ্রাহক বা ফোন ধরে ([[JobCard::customerJobs()]]-এর একই নিয়ম)।
 * ⓘ যন্ত্র চেনা IMEI, নয়তো সিরিয়াল; কোড না থাকলে নাম ধরে আলাদা সারি (চিহ্নসহ)। প্রতিটার কাজ, মেরামতের ওয়ারেন্টি,
 *   কোম্পানির ওয়ারেন্টি আর বসানো যন্ত্রাংশের সিরিয়াল ও সরবরাহকারীর ওয়ারেন্টি।
 */
class CustomerDevicesController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:view,job')];
    }

    public function __invoke(Request $request, JobCard $job): View
    {
        /** @var Collection<int, JobCard> $jobs */
        $jobs = $job->customerJobs(500)->push($job)->unique('id');
        $jobs->load('lines');

        $devices = $jobs->groupBy(fn (JobCard $j) => self::key($j))->map(function (Collection $g, string $key): array {
            $g = $g->sortByDesc(fn (JobCard $j) => $j->received_at?->timestamp ?? 0)->values();
            $latest = $g->first();
            $repairTo = $g->pluck('repair_warranty_to')->filter()->sortDesc()->first();

            return [
                'key' => $key, 'coded' => ! str_starts_with($key, 'name:'),
                'name' => $latest->deviceName(), 'code' => $latest->imei1 ?: ($latest->serial_no ?: $latest->imei2),
                'jobs' => $g, 'open' => $g->contains(fn (JobCard $j) => in_array($j->status, JobCard::OPEN_STATES, true)),
                'repair_warranty_to' => $repairTo, 'warranty_to' => $latest->warranty_to,
                'parts' => $g->flatMap(fn (JobCard $j) => $j->lines->whereNotNull('part_serial'))->values(),
            ];
        })->sortByDesc(fn (array $d) => $d['jobs']->first()->received_at?->timestamp ?? 0)->values();

        return view('service::job.devices', [
            'menu' => $this->menu->forUser($request->user()),
            'job' => $job,
            'devices' => $devices,
        ]);
    }

    /** ⓘ যন্ত্রের চাবি: প্রথম IMEI, নয়তো সিরিয়াল, নয়তো দ্বিতীয় IMEI; কিছুই না থাকলে ধরন+নাম */
    private static function key(JobCard $j): string
    {
        foreach ([$j->imei1, $j->serial_no, $j->imei2] as $code) {
            if (is_string($code) && trim($code) !== '') {
                return 'code:'.mb_strtoupper(trim($code));
            }
        }

        return 'name:'.$j->device_type.'|'.mb_strtolower(trim((string) $j->brand.' '.(string) $j->model));
    }
}
