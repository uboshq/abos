<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Models\User;
use App\Modules\Pos\Dashboard\RetailDashboard;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * ⭐ রিটেইল ড্যাশবোর্ডের পাতা — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২, পর্দা ১)।
 *
 * "উপর দিয়ে যে ড্যাশবোর্ড লেখছো আজ রবিবার মিরপুর শাখা, এটা থাকবে না … এই ড্যাশবোর্ডের পাশে আজ এই সপ্তাহে এই মাস" — তাই নিজের পাতা:
 * শিরোনামের পাশেই সময়ের ট্যাব আর ক্যাশিয়ার, তার নিচে ১২টা চার্ট, স্ক্রলে সংখ্যার ঘর। চার্ট আঁকে মডিউল-ড্যাশবোর্ডের একই বোর্ড।
 * ⓘ কিছু লেখে না। অচেনা সময় বা ক্যাশিয়ার এলে চুপচাপ "আজ"/সবাই — ঠিকানায় ভুল লিখে পাতা ভাঙা যায় না।
 */
final class RetailDashboardController
{
    public function __invoke(Request $request, MenuBuilder $menu): View
    {
        $period = in_array($request->query('period'), RetailDashboard::PERIODS, true) ? PhoneInput::text($request, 'period') : 'today';
        $cashiers = $this->cashiers();
        $cashier = $request->integer('cashier');
        $cashier = $cashiers->has($cashier) ? $cashier : null;

        $board = new RetailDashboard($period, $cashier);

        return view('pos::dashboard', [
            'menu' => $menu->forUser($request->user()),
            'period' => $period,
            'cashier' => $cashier,
            'cashiers' => $cashiers,
            'cards' => $board->cards(),
            'stats' => $board->stats(),
        ]);
    }

    /**
     * যাঁরা শেষ ৯০ দিনে এই শাখায় বিল কেটেছেন — বিলের মডেল দিয়ে, তাই কোম্পানি আর শাখার দেয়াল বিলেরই।
     *
     * @return Collection<int, string>
     */
    private function cashiers(): Collection
    {
        if (! auth()->user()?->can('sales.invoice.view')) {
            return collect();
        }

        $ids = SalesInvoice::query()->where('trx_date', '>=', Carbon::today()->subDays(90)->toDateString())
            ->whereNotNull('created_by')->distinct()->pluck('created_by');

        return User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereIn('id', $ids)->orderBy('name')->pluck('name', 'id');
    }
}
