<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\ListFilter\ListDates;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\Account;
use App\Modules\Service\Models\CommissionPayout;
use App\Modules\Service\Models\JobSublet;
use App\Modules\Service\Services\CostBooking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ২০৭, ২০৮ — খাতায় তোলা বাকি খরচ: ফেরা বাইরের মেরামতের খরচ আর দেওয়া কমিশন, কোনটা খাতায় পাকা, খসড়া, বা বাকি
 *   ([[CostBooking]])। হেডারের শাখা মানে (কাজের বা টেকনিশিয়ানের শাখা)। শেষ ২০০টা করে।
 */
final class CostBookingController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:service.job.bill'),
            new Middleware('can:accounts.voucher.create', only: ['book']),
        ];
    }

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        Standard::offer(Facets::dates((string) __('service::field.costs_when')));

        return view('service::costs', [
            'menu' => $this->menu->forUser($user),
            // ⭐ দুই ভাগেই তারিখ — কাজ ফেরত আসার দিন, আর কমিশনের সময়ের শেষ দিন
            'sublets' => ListDates::narrow(self::sublets(), $request, 'svc_job_sublets.returned_at')->get(),
            'payouts' => ListDates::narrow(self::payouts(), $request, 'svc_commission_payouts.period_to')->get(),
            'canBook' => $user->can('accounts.voucher.create'),
            'moneyAccounts' => Account::query()->whereIn('money_kind', Account::MONEY_KINDS)->where('is_group', false)->where('is_active', true)
                ->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->code.' · '.$a->name()])->all(),
            'expenseAccounts' => Account::query()->where('type', Account::EXPENSE)->where('is_group', false)->where('is_active', true)
                ->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->code.' · '.$a->name()])->all(),
        ]);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<JobSublet> */
    public static function sublets(): \Illuminate\Database\Eloquent\Builder
    {
        return ViewedBranch::narrow(JobSublet::query()->select('svc_job_sublets.*')->join('svc_job_cards', 'svc_job_cards.id', '=', 'svc_job_sublets.job_card_id'), 'svc_job_cards.branch_id')
            ->whereNotNull('svc_job_sublets.returned_at')->where('svc_job_sublets.cost', '>', 0)
            ->with(['job', 'voucher.lines'])->orderByDesc('svc_job_sublets.id')->limit(200);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<CommissionPayout> */
    public static function payouts(): \Illuminate\Database\Eloquent\Builder
    {
        return ViewedBranch::narrow(CommissionPayout::query()->select('svc_commission_payouts.*')->join('svc_technicians', 'svc_technicians.id', '=', 'svc_commission_payouts.technician_id'), 'svc_technicians.branch_id')
            ->with(['technician.user', 'voucher.lines'])->orderByDesc('svc_commission_payouts.id')->limit(200);
    }

    public function book(Request $request, CostBooking $booking): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(CostBooking::KINDS)],
            'ids' => ['required', 'array', 'max:50'], 'ids.*' => ['integer'],
            'money_account_id' => ['required', 'integer'], 'expense_account_id' => ['required', 'integer'],
        ]);
        $money = CostBooking::moneyAccount((int) $data['money_account_id']);
        $expense = CostBooking::expenseAccount((int) $data['expense_account_id']);
        if ($money === null || $expense === null) {
            throw ValidationException::withMessages([$money === null ? 'money_account_id' : 'expense_account_id' => __('service::validation.cost_book_account')]);
        }
        // ⓘ কেবল দেখার শাখার সারি — অন্য শাখার আইডি পাঠালে চুপচাপ বাদ
        $allowed = ($data['kind'] === 'sublet' ? self::sublets() : self::payouts())->pluck($data['kind'] === 'sublet' ? 'svc_job_sublets.id' : 'svc_commission_payouts.id')->map(fn ($id) => (int) $id)->all();
        $n = 0;
        $skipped = 0;
        foreach (array_unique(array_map('intval', $data['ids'])) as $id) {
            if (! in_array($id, $allowed, true)) {
                $skipped++;
                continue;
            }
            try {
                $booking->book($data['kind'], $id, $money, $expense);
                $n++;
            } catch (\Throwable $e) {
                // ⓘ abos-64 — খাতা বন্ধ বা অন্য যে কারণেই আটকাক: আগেরগুলো খসড়া থাকে, তাই গোনা আর বাদের সংখ্যা দুটোই দেখানো
                report($e);
                $skipped++;
            }
        }
        $back = redirect()->route('service.costs')->with('saved', __('service::message.claim_booked', ['n' => $n]));

        return $skipped === 0 ? $back : $back->withErrors(['ids' => __('service::validation.cost_book_skipped', ['n' => $skipped])]);
    }
}
