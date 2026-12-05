<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ নতুন জাবেদায় ঠিক পাঁচটা সারি, আর ছয় নম্বর দেওয়ার বোতামই ছিল না (জাবেদার আন্তর্জাতিক নকশা, মালিক "ok", ২ ডিসেম্বর ২০২৬)।
 * ⭐ এখন পাতায় নতুন সারির ছাঁচ আর "সারি" / "৫ সারি" বোতাম; মোছা সারির ফাঁক রেখেও সার্ভার সব সারি নেয়; আর পোস্টের আগে
 *   প্রতিটা খাতের জের আগে → এই জাবেদা → পরে ([[VoucherController::effectOf()]])।
 */
final class AJournalCouldNotTakeASixthLineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
    }

    public function test_the_screen_offers_new_lines_from_one_shape(): void
    {
        $html = (string) $this->get(route('accounts.voucher.create', 'journal'))->assertOk()->getContent();

        // ⓘ ছাঁচের ট্যাগে এখন CSP-র nonce (b5e3c706c, Design পাহারা) — তাই `data-jv-row`-এর পরে আরও গুণ থাকতে পারে
        $this->assertMatchesRegularExpression('/<script type="text\/html" data-jv-row[\s>]/', $html, '⛔ নতুন সারির ছাঁচ নেই।');
        $this->assertStringContainsString('lines[__I__][account_id]', $html, '⛔ ছাঁচের সারি পাতার সারির নামে নয়।');
        $this->assertStringContainsString('data-jv-add', $html, '⛔ "সারি" বোতাম নেই — ছয় নম্বর সারি দেওয়া যায় না।');
        $this->assertStringContainsString('data-count="5"', $html, '⛔ "৫ সারি" বোতাম নেই।');
        foreach (['above', 'dup', 'flip', 'del'] as $act) {
            $this->assertStringContainsString('data-row-act="'.$act.'"', $html, "⛔ সারির ⋯-এ '{$act}' নেই।");
        }
        $this->assertStringContainsString('name="ref_date"', $html, '⛔ কাগজের তারিখের ঘর নেই।');
    }

    public function test_seven_lines_with_gaps_left_by_deleted_lines_all_land(): void
    {
        $accounts = Account::query()->postable()->active()->whereNull('money_kind')->where('code', 'like', '5%')->orderBy('code')->take(7)->get()->values();
        $this->assertCount(7, $accounts, 'প্রস্তুতি — সাতটা খরচের খাত চাই।');

        // ⓘ সূচক 0,1,2,5,6,8,9 — মাঝের সারিগুলো পর্দায় মোছা হয়েছিল; শেষের সারি বাকিগুলোর যোগফলের ক্রেডিট
        $lines = [];
        foreach ([0, 1, 2, 5, 6, 8] as $k => $index) {
            $lines[$index] = ['account_id' => $accounts[$k]->id, 'debit' => (string) (100 * ($k + 1)), 'credit' => ''];
        }
        $lines[9] = ['account_id' => $accounts[6]->id, 'debit' => '', 'credit' => '2100'];
        $lines[12] = ['account_id' => '', 'debit' => '', 'credit' => ''];

        $this->post(route('accounts.voucher.store', 'journal'), [
            'type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'ref_date' => now()->subDay()->toDateString(),
            'instrument_no' => 'RC-11/26', 'narration' => 'সাত সারির জাবেদা', 'save_as_draft' => '1', 'is_adjusting' => '0',
            'lines' => $lines,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $voucher = Voucher::query()->latest('id')->firstOrFail();
        $this->assertCount(7, $voucher->lines, '⛔ সাত সারির জাবেদায় সব সারি বসেনি (খালি সারি বাদ)।');
        $this->assertSame(0, bccomp((string) $voucher->lines->sum('debit'), '2100', 2), 'ডেবিটের যোগ ১০০+…+৬০০ = ২১০০।');
        $this->assertSame(0, bccomp((string) $voucher->lines->sum('credit'), '2100', 2));
        $this->assertSame(now()->subDay()->toDateString(), $voucher->ref_date?->toDateString(), '⛔ কাগজের তারিখ বসেনি।');
        $this->assertSame('RC-11/26', $voucher->instrument_no, '⛔ রেফারেন্স বসেনি।');
    }

    public function test_an_amount_with_commas_lands_and_the_preview_does_not_break(): void
    {
        [$a, $b] = Account::query()->postable()->active()->whereNull('money_kind')->where('code', 'like', '5%')->orderBy('code')->take(2)->get()->all();
        $lines = [['account_id' => $a->id, 'debit' => '1,45,000.50', 'credit' => ''], ['account_id' => $b->id, 'debit' => '', 'credit' => '145,000.50']];

        // ⛔ demo-তে ধরা: কমাসহ অঙ্কে খাতার পূর্বদর্শন ৫০০ দিত
        $this->postJson(route('accounts.voucher.simulate'), [
            'type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'কমা', 'lines' => $lines,
        ])->assertOk()->assertJsonPath('balanced', true);

        $this->post(route('accounts.voucher.store', 'journal'), [
            'type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'কমা', 'save_as_draft' => '1', 'lines' => $lines,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $voucher = Voucher::query()->latest('id')->firstOrFail();
        $this->assertSame(0, bccomp((string) $voucher->lines->sum('debit'), '145000.50', 2), '⛔ "1,45,000.50" ১৪৫০০০.৫০ হয়ে বসেনি।');
    }

    public function test_the_ledger_preview_tells_each_balance_before_and_after(): void
    {
        [$a, $b] = Account::query()->postable()->active()->whereNull('money_kind')->where('code', 'like', '5%')->orderBy('code')->take(2)->get()->all();

        // ⓘ আগে খাত a-তে ২৫০ ডেবিট জের
        $first = app(VoucherService::class)->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'আগের জের'],
            [['account_id' => $a->id, 'debit' => '250', 'credit' => '0'], ['account_id' => $b->id, 'debit' => '0', 'credit' => '250']],
        );
        app(VoucherService::class)->post($first);

        $json = $this->postJson(route('accounts.voucher.simulate'), [
            'type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'নতুন',
            'lines' => [['account_id' => $a->id, 'debit' => '100', 'credit' => ''], ['account_id' => $b->id, 'debit' => '', 'credit' => '100']],
        ])->assertOk()->json();

        $this->assertTrue($json['period_open'], 'আজকের মাস খোলা।');
        $byAccount = collect($json['effect'])->keyBy('account_id');
        $this->assertCount(2, $byAccount, '⛔ পোস্ট হলে জেরের তালিকায় দুই খাত নেই।');

        // খরচের খাত a (ডেবিট প্রকৃতি): ২৫০ ডে + ১০০ = ৩৫০ ডে
        $this->assertSame('debit', $byAccount[$a->id]['before_side']);
        $this->assertStringContainsString('250', $byAccount[$a->id]['before']);
        $this->assertTrue($byAccount[$a->id]['raises']);
        $this->assertStringContainsString('350', $byAccount[$a->id]['after'], '⛔ ২৫০ + ১০০ ≠ পরের জের।');
        $this->assertSame('debit', $byAccount[$a->id]['after_side']);

        // খাত b: আগে ২৫০ ক্রেডিট (ডেবিট প্রকৃতির খাতে উল্টো দিক), আরও ১০০ ক্রেডিট = ৩৫০ ক্রে
        $this->assertSame('credit', $byAccount[$b->id]['before_side'], '⛔ উল্টো দিকের জের ডেবিট লেখা হল।');
        $this->assertFalse($byAccount[$b->id]['raises']);
        $this->assertStringContainsString('350', $byAccount[$b->id]['after']);
        $this->assertSame('credit', $byAccount[$b->id]['after_side']);
        $this->assertStringStartsWith('−', $byAccount[$b->id]['change_text']);
    }
}
