<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\CashOnHand;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Service\Models\LoanerIssue;
use App\Modules\Service\Models\PackageSale;
use App\Modules\Service\Models\PackageUse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ২০৫, ২০৬ — সার্ভিসের দায় খাতার সাথে মেলা: যে দুটো খাত কেবল সার্ভিস লেখে —
 *   ২১৫৬ গ্রাহকের জামানত (ধার দেওয়া যন্ত্রের জামানত, [[JobLogistics]]) আর ২১৫৭ সার্ভিস প্যাকেজ (আগাম টাকা, [[PackageDesk]])।
 *   সার্ভিসের নিজের হিসাবে কত পাওনা ফেরত/সেবা, খাতে কত — পার্থক্য শূন্য না হলে লাল, কারণ খোঁজার তালিকা পাশে।
 *   ⓘ পুরো কোম্পানি (খাত কোম্পানির, শাখার নয়); কেবল দেখা — কিছু লেখে না।
 */
final class BooksMatchController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.books.view')];
    }

    public function __invoke(Request $request, CashOnHand $ledger): View
    {
        return view('service::books-match', ['menu' => $this->menu->forUser($request->user()), 'deposits' => self::deposits($ledger), 'packages' => self::packages($ledger)]);
    }

    /** @return array{service: string, ledger: string, gap: string, rows: \Illuminate\Support\Collection<int, LoanerIssue>} */
    public static function deposits(CashOnHand $ledger): array
    {
        $held = LoanerIssue::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->whereNotNull('deposit_voucher_id')->whereNull('settle_voucher_id');
        $service = bcadd((string) (clone $held)->sum('deposit_amount'), '0', 4);
        // ⓘ দায়ের খাত — ক্রেডিট বাকি; [[CashOnHand::balance()]] ডেবিট − ক্রেডিট দেয়, তাই উল্টো
        $book = bcmul($ledger->balance(StandardChart::accountFor(StandardChart::CUSTOMER_DEPOSITS)), '-1', 4);

        // ⓘ abos-64 — মোট পুরো কোম্পানির (খাত কোম্পানির), কিন্তু সারির তালিকা কেবল দেখার শাখার কাজের
        $mine = ViewedBranch::narrow(\App\Modules\Service\Models\JobCard::query(), 'svc_job_cards.branch_id')->select('id');

        return ['service' => $service, 'ledger' => $book, 'gap' => bcsub($book, $service, 4),
            'rows' => (clone $held)->whereIn('job_card_id', $mine)->with(['job'])->orderBy('issued_at')->limit(100)->get()];
    }

    /** @return array{service: string, ledger: string, gap: string, expired: string} */
    public static function packages(CashOnHand $ledger): array
    {
        $active = PackageSale::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->where('status', 'active')->whereNotNull('sale_voucher_id');
        $sold = bcadd((string) (clone $active)->sum('price'), '0', 4);
        $used = bcadd((string) PackageUse::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('reversed_at')
            ->whereIn('package_sale_id', (clone $active)->select('id'))->sum('value'), '0', 4);
        $service = bcsub($sold, $used, 4);
        // ⓘ মেয়াদ পেরিয়েছে কিন্তু রোজকার ঘড়ি এখনো দায় ছাড়েনি — পার্থক্য নয়, কেবল জানা
        $expired = (clone $active)->whereNotNull('expires_on')->whereDate('expires_on', '<', now()->toDateString())->with(['uses' => fn ($q) => $q->whereNull('reversed_at')])->get()
            ->reduce(fn (string $s, PackageSale $p) => bcadd($s, bcsub((string) $p->price, (string) $p->uses->reduce(fn (string $t, $u) => bcadd($t, (string) $u->value, 4), '0'), 4), 4), '0');
        $book = bcmul($ledger->balance(StandardChart::accountFor(StandardChart::SERVICE_PACKAGES)), '-1', 4);

        return ['service' => $service, 'ledger' => $book, 'gap' => bcsub($book, $service, 4), 'expired' => bcadd($expired, '0', 4)];
    }
}
