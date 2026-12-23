<?php

declare(strict_types=1);

namespace Tests\Feature\Managio;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\DayChecklist;
use Illuminate\Support\Carbon;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ Managio-র ছাঁটা হিসাব আর বন্ধ অর্থ মডিউল (মালিক, ২০ ডিসেম্বর ২০২৬; E:\ABOS\মালিকের-ফাইল\ম্যানেজিও-মেনু-ছাঁটাই-২০-ডিসেম্বর.md)।
 *
 * ⛔ পাহারা: "পূর্ণ হিসাব পদ্ধতি" আর অর্থ মডিউলের সুইচ Managio-তে ডিফল্ট বন্ধ, ABOS-এ চালু; বন্ধে সরানো হিসাবের পর্দা মেনুতে নেই আর
 *   ঠিকানায় ৪০৪, দোকানের ২৪ সারি খোলে; অর্থ মডিউলের পাতা ৪০৪; চালু করলে সব ফেরে; ABOS আগের মতো; চেকের পর্দা ফেরে চালু
 *   চেক-পদ্ধতি থাকলে; আর মাস বন্ধের পর্দা না থাকলে মাস বন্ধের তাগাদাও নেই।
 */
final class AManagioShopKeepsOnlyItsBooksScreensTest extends TestCase
{
    use RefreshDatabase;

    private const SWITCHES = ['accounts.full_process', 'finance.enabled'];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        // ⓘ মাল-ছাড়া বিক্রি/ক্রয়ের ভাউচারের নিজের সুইচ (ডিফল্ট বন্ধ, সব সংস্করণে) — চালু রাখা, যাতে ৪০৪ মানে কেবল Managio-র ছাঁটা (mnr3)
        app(SettingsService::class)->set('accounts.stock_free_vouchers', true);
    }

    protected function tearDown(): void
    {
        config(['abos.edition' => 'abos']);
        parent::tearDown();
    }

    /** ⓘ Managio — সংস্করণ আর তার ডিফল্ট (module.php বুটের সময় পড়া হয়, তাই এখানে হাতে বসানো; ডিফল্ট নিজে আলাদা পরীক্ষায়) */
    private function managio(bool $full = false): void
    {
        config(['abos.edition' => 'managio']);
        foreach (self::SWITCHES as $key) {
            app(SettingsService::class)->set($key, $full);
        }
    }

    /** ⓘ চেক-পদ্ধতি চালু বা বন্ধ — এই কোম্পানির সব চেক সারি */
    private function chequeMethods(bool $active): void
    {
        DB::table('mdm_payment_methods')->where('company_id', CompanyContext::id())->where('kind', 'cheque')
            ->update(['is_active' => $active]);
    }

    /** @return list<array{0: string, 1: array<string, string>}> */
    private static function hidden(): array
    {
        return [
            ['accounts.loan.index', []], ['accounts.trade_voucher.index', ['kind' => 'sale']], ['accounts.custody', []],
            ['accounts.transfer.index', []], ['accounts.inter_company.index', []], ['accounts.count.index', []],
            ['accounts.obligation.index', []], ['executive.month_close', []],
            ['accounts.report.show', ['slug' => 'inflow']], ['accounts.report.show', ['slug' => 'party-target']],
            ['accounts.report.show', ['slug' => 'expense-analysis']], ['accounts.report.show', ['slug' => 'branch-dues']],
            ['accounts.year_end_trial_balance', []], ['accounts.integrity', []], ['accounts.control.posting', []],
            ['accounts.report.final.cash_flow', []], ['accounts.equity_statement', []], ['accounts.group_report', []],
            ['accounts.note.cn.index', []], ['accounts.note.dn.index', []], ['accounts.reconciliation.index', []],
            ['accounts.period.index', []],
        ];
    }

    /** @return list<array{0: string, 1: array<string, string>}> */
    private static function kept(): array
    {
        return [
            ['accounts.coa.index', []], ['accounts.till.index', []], ['accounts.voucher.index', ['type' => 'receipt']],
            ['accounts.voucher.index', ['type' => 'payment']], ['accounts.voucher.index', ['type' => 'expense']],
            ['accounts.voucher.index', ['type' => 'journal']], ['accounts.voucher.index', ['type' => 'contra']],
            ['accounts.voucher.list', []], ['accounts.daybook', []], ['executive.dayclose', []],
            ['accounts.report.show', ['slug' => 'cash-book']], ['accounts.report.show', ['slug' => 'bank-book']],
            ['accounts.report.show', ['slug' => 'ledger']],
            ['accounts.report.show', ['slug' => 'customer-ledger']], ['accounts.report.show', ['slug' => 'trial-balance']],
            ['accounts.control.month_end', []], ['accounts.report.final.profit_loss', []], ['accounts.balance_sheet', []],
            ['accounts.year_end.index', []], ['accounts.settings', []],
        ];
    }

    /** @return list<array{0: string, 1: array<string, string>}> অর্থ মডিউলের কয়েকটা পাতা */
    /**
     * ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬, c25145b92): এই রিপোর্টগুলো মেনুর সারি নয়, রিপোর্ট সেন্টারে (`center_only`) —
     *   দরজা খোলা, ঠিকানা একই, আর সেন্টারে খুঁজে পাওয়া যায়। ⓘ Managio-র আগের ছাঁটাই (part 4–5) এদের মেনুতে রাখত; মালিকের পরের সিদ্ধান্ত সেটা বদলেছে।
     *
     * @return list<array{0: string, 1: array<string, string>}>
     */
    private static function inTheCenter(): array
    {
        return [['accounts.report.show', ['slug' => 'expense-by-head']]];
    }

    private static function finance(): array
    {
        return [['finance.plan', []], ['finance.expense.index', []], ['finance.income.index', []]];
    }

    /** @return list<string> মেনুর সব ঠিকানা */
    /** @return list<string> রিপোর্ট সেন্টারের সারি (`center_only`) — মেনুর সারির মতোই `_via` ছাড়া */
    private function centerUrls(): array
    {
        $urls = [];
        foreach (app(MenuBuilder::class)->forUser($this->owner, false) as $module) {
            foreach ($module['center'] ?? [] as $rows) {
                foreach ($rows as $row) {
                    if (($row['url'] ?? null) !== null) {
                        $urls[] = rtrim((string) preg_replace('/([?&])_via=[a-z_]+(&|$)/', '$1', (string) $row['url']), '?&');
                    }
                }
            }
        }

        return $urls;
    }

    private function menuUrls(): array
    {
        $urls = [];
        foreach (app(MenuBuilder::class)->forUser($this->owner, false) as $module) {
            foreach ($module['groups'] as $rows) {
                foreach ($rows as $row) {
                    if (($row['url'] ?? null) !== null) {
                        // ⓘ মেনুর ঠিকানায় কোন মডিউল থেকে খোলা তার চিহ্ন (?_via=…) বসে — পাতাটা একই, তাই তুলনা চিহ্ন ছাড়া (mnr3)
                        $urls[] = rtrim((string) preg_replace('/([?&])_via=[a-z_]+(&|$)/', '$1', (string) $row['url']), '?&');
                    }
                }
            }
        }

        return $urls;
    }

    /** ⓘ ২২ ডিসেম্বর ২০২৬ (মালিক): এক সফটওয়্যার, সবখানে সব চালু — কেবল কোম্পানির নিজের সুইচ বন্ধ করে */
    public function test_the_two_switches_are_on_by_default_everywhere(): void
    {
        foreach (['abos' => true, 'managio' => true] as $edition => $on) {
            config(['abos.edition' => $edition]);
            foreach (['Accounts' => 'accounts.full_process', 'Finance' => 'finance.enabled'] as $dir => $key) {
                $raw = require base_path("app/Modules/{$dir}/module.php");
                $declared = collect($raw['settings'])->firstWhere('key', $key);
                $this->assertNotNull($declared, "⛔ {$key} ঘোষিত নয়।");
                $this->assertSame($on, $declared['default'], "⛔ {$edition}-এ {$key}-এর ডিফল্ট ভুল।");
            }
        }
    }

    public function test_in_managio_the_trimmed_books_screens_and_finance_say_404_and_leave_the_menu(): void
    {
        $this->managio();
        $this->chequeMethods(false);

        $urls = $this->menuUrls();
        foreach ([...self::hidden(), ...self::finance()] as [$route, $params]) {
            $this->get(route($route, $params))->assertNotFound();
            $this->assertNotContains(route($route, $params), $urls, "⛔ {$route} মেনুতে রয়ে গেল।");
        }
        foreach (self::kept() as [$route, $params]) {
            $this->assertSame(200, $this->get(route($route, $params))->status(), "⛔ {$route} খুলল না।");
            $this->assertContains(route($route, $params), $urls, "⛔ {$route} মেনু থেকে হারাল। হিসাবের সারি: "
                .implode(' ', array_filter($urls, fn (string $u): bool => str_contains($u, '/accounts'))));
        }

        $center = $this->centerUrls();
        foreach (self::inTheCenter() as [$route, $params]) {
            $this->assertSame(200, $this->get(route($route, $params))->status(), "⛔ {$route} খুলল না।");
            $this->assertNotContains(route($route, $params), $urls, "⛔ {$route} সেন্টারের রিপোর্ট, অথচ মেনুর সারিতে।");
            $this->assertContains(route($route, $params), $center, "⛔ {$route} রিপোর্ট সেন্টারেও নেই — কোথাও খুঁজে পাওয়া যায় না।");
        }

        // ⭐ চেক চলছে না — চেকের সারি মেনুতে নেই, তবে দরজা খোলা (পুরনো চেক ভাঙানো যায়)
        $this->assertNotContains(route('accounts.cheque.index'), $urls, '⛔ চেক-পদ্ধতি ছাড়াই চেকের সারি দেখা গেল।');
        $this->get(route('accounts.cheque.index'))->assertOk();
    }

    public function test_an_active_cheque_method_brings_the_cheque_screens_back(): void
    {
        $this->managio();
        $this->chequeMethods(true);

        $urls = $this->menuUrls();
        foreach (['accounts.cheque.index', 'accounts.cheque.print.log'] as $route) {
            $this->assertContains(route($route), $urls, "⛔ চালু চেক-পদ্ধতি থাকতেও {$route} মেনুতে নেই।");
        }
        // ⓘ চেকের খাতা এখন রিপোর্ট সেন্টারে (নিয়ম ক, c25145b92) — চেক চললে সেখানে ফেরে
        $center = $this->centerUrls();
        $this->assertContains(route('accounts.report.show', ['slug' => 'cheque-register']), $center, '⛔ চেকের খাতা রিপোর্ট সেন্টারে নেই। সেন্টারের হিসাবের সারি: '
            .implode(' ', array_filter($center, fn (string $u): bool => str_contains($u, '/accounts/reports'))));
    }

    public function test_switching_them_on_brings_every_screen_back(): void
    {
        $this->managio(full: true);

        foreach ([...self::hidden(), ...self::kept(), ...self::finance()] as [$route, $params]) {
            $this->assertSame(200, $this->get(route($route, $params))->status(), "⛔ {$route} খুলল না।");
        }
    }

    public function test_abos_keeps_every_screen_as_before(): void
    {
        $urls = $this->menuUrls();
        foreach ([...self::hidden(), ...self::kept(), ...self::finance()] as [$route, $params]) {
            $this->assertSame(200, $this->get(route($route, $params))->status(), "⛔ {$route} খুলল না।");
        }
        $this->assertContains(route('accounts.period.index'), $urls, '⛔ ABOS-এ হিসাবের সারি হারাল।');
    }

    public function test_no_month_close_reminder_when_the_month_close_screen_is_hidden(): void
    {
        $today = Carbon::today();

        $this->managio();
        $this->assertNull(app(DayChecklist::class)->openMonth($today), '⛔ মাস বন্ধের পর্দা নেই, তবু তাগাদা এল (৪০৪ পাতার লিংক)।');
    }
}
