<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ক্যাশব্যাক ফেরতের সীমা — [[GiftCardService::clawback()]]-এর কিনারা।
 *
 * ⓘ যা ধরে: ভাগ ০-এর নিচে হলে কিছু কাটে না, ১-এর উপরে হলেও দেওয়া অঙ্কের বেশি নয়; কয়েক ফেরত মিলে দেওয়া অঙ্কে থামে
 *   (শেষেরটা বাকিটুকুই); ভাগের অঙ্ক পয়সায় কাটা; এক বিলের দুই কার্ড দুটোই; অন্য বিলের কার্ড ছোঁয় না।
 */
final class TheCashbackTakenBackNeverPassesWhatWasGivenTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->firstOrFail();
    }

    public function test_a_share_below_zero_takes_nothing_and_above_one_takes_only_what_was_given(): void
    {
        $gift = app(GiftCardService::class);
        $bill = $this->aBill();
        $card = $gift->cashback($this->customer, '200', $bill);

        $none = $gift->clawback($bill, 'return:neg', '-0.5');
        $this->assertSame(0, bccomp($none['taken'], '0', 2));
        $this->assertSame(0, GiftCardMove::query()->where('kind', GiftCardMove::CLAWBACK)->count());

        $all = $gift->clawback($bill, 'return:big', '3');
        $this->assertSame(0, bccomp($all['taken'], '200', 2));
        $this->assertSame(0, bccomp((string) $card->fresh()->balance, '0', 2));
    }

    public function test_several_returns_stop_at_what_was_given(): void
    {
        $gift = app(GiftCardService::class);
        $bill = $this->aBill();
        $card = $gift->cashback($this->customer, '200', $bill);

        $first = $gift->clawback($bill, 'return:1', '0.6');
        $second = $gift->clawback($bill, 'return:2', '0.6');
        $third = $gift->clawback($bill, 'return:3', '0.6');

        $this->assertSame(0, bccomp($first['taken'], '120', 2));
        $this->assertSame(0, bccomp($second['taken'], '80', 2), 'দ্বিতীয় ফেরত বাকিটুকুই।');
        $this->assertSame(0, bccomp($third['taken'], '0', 2));
        $this->assertSame(0, bccomp($third['short'], '0', 2), 'দেওয়া অঙ্ক ফুরোলে পাওনাতেও কিছু ওঠে না।');
        $this->assertSame(0, bccomp((string) GiftCardMove::query()->where('gift_card_id', $card->id)->where('kind', GiftCardMove::CLAWBACK)->sum('amount'), '200', 2));
    }

    public function test_a_third_is_cut_to_the_paisa(): void
    {
        $gift = app(GiftCardService::class);
        $bill = $this->aBill();
        $card = $gift->cashback($this->customer, '100', $bill);

        $out = $gift->clawback($bill, 'return:third', bcdiv('1', '3', 6));
        $this->assertSame(0, bccomp($out['taken'], '33.33', 4));
        $this->assertSame(0, bccomp((string) $card->fresh()->balance, '66.67', 4));
    }

    public function test_both_cards_of_a_bill_are_taken_back_and_another_bills_card_is_not(): void
    {
        $gift = app(GiftCardService::class);
        $bill = $this->aBill();
        $other = $this->aBill();
        $cashback = $gift->cashback($this->customer, '100', $bill);
        $referral = $gift->cashback($this->customer, '50', $bill, 'referral');
        $untouched = $gift->cashback($this->customer, '70', $other);

        $out = $gift->clawback($bill, 'cancel:'.$bill->id, '1');

        $this->assertSame(0, bccomp($out['taken'], '150', 2));
        $this->assertSame(0, bccomp((string) $cashback->fresh()->balance, '0', 2));
        $this->assertSame(0, bccomp((string) $referral->fresh()->balance, '0', 2));
        $this->assertSame(0, bccomp((string) $untouched->fresh()->balance, '70', 2));
    }

    private function aBill(): SalesInvoice
    {
        return SalesInvoice::query()->create(['document_no' => 'CBL-'.uniqid(), 'customer_id' => $this->customer->id,
            'branch_id' => CompanyContext::branchId(), 'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => '1000', 'discount' => '0', 'tax' => '0', 'total' => '1000', 'status' => DocumentStatus::CONFIRMED]);
    }
}
