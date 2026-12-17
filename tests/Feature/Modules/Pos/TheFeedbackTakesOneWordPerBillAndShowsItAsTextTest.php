<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\Feedback;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মতামত (`pos_feedback`) আর ই-রসিদের পাতা — বাইরের দিকের কিনারা (CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ যা ধরে: একই বিলে দ্বিতীয় মতামত নেওয়া হয় না (বিলের নম্বরে ভুল, সারি একটাই); মতামতের লেখায় HTML/স্ক্রিপ্ট
 *   পাতায় লেখা হয়েই দেখায়, চলে না; ক্রেতার নামে স্ক্রিপ্ট থাকলেও ই-রসিদের পাতায় চলে না;
 *   ই-রসিদের লিংক (`/p/{token}`) অচেনা বা আকারে-ভুল টোকেনে ৪০৪।
 *
 * ⚠️ এক বিলে একবারের নিয়ম আজ [[FeedbackController::store()]]-এ নেই — সেই পরীক্ষা আজ লাল (CO-র চাওয়া নিয়ম)।
 */
final class TheFeedbackTakesOneWordPerBillAndShowsItAsTextTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->firstOrFail();
    }

    public function test_a_bill_takes_one_word_only(): void
    {
        $bill = $this->bill();

        $this->post(route('pos.feedback.store'), ['bill_no' => $bill->document_no, 'rating' => 5, 'comment' => 'First'])->assertSessionHasNoErrors();
        $this->post(route('pos.feedback.store'), ['bill_no' => ' '.$bill->document_no.' ', 'rating' => 1, 'comment' => 'Second'])
            ->assertSessionHasErrors('bill_no');

        $this->assertSame(1, Feedback::query()->where('invoice_id', $bill->id)->count(), '⛔ একই বিলে দুবার মতামত নেওয়া হলো।');
        $this->assertSame(5, (int) Feedback::query()->where('invoice_id', $bill->id)->value('rating'), 'প্রথম মতামতটাই থাকে।');
    }

    public function test_html_and_script_in_a_comment_show_as_text(): void
    {
        $evil = '<script>alert("fb")</script><img src=x onerror=alert(2)><b>bold</b>';
        $this->post(route('pos.feedback.store'), ['bill_no' => $this->bill()->document_no, 'rating' => 3, 'comment' => $evil])->assertSessionHasNoErrors();

        $page = $this->get(route('pos.feedback'))->assertOk();
        $page->assertDontSee('<script>alert("fb")</script>', false)
            ->assertDontSee('<img src=x onerror=alert(2)>', false)
            ->assertDontSee('<b>bold</b>', false)
            ->assertSee(e('<script>alert("fb")</script>'), false);
        $this->assertSame($evil, Feedback::query()->latest('id')->value('comment'), 'লেখাটা যেমন এল তেমনই রাখা — ছাঁটা নয়, পাতায় কেবল লেখা।');
    }

    public function test_a_script_in_the_customer_name_does_not_run_on_the_e_receipts_page(): void
    {
        $this->customer->forceFill(['name_en' => '<script>alert("er")</script>', 'name_bn' => '<script>alert("er")</script>'])->saveQuietly();
        $this->bill();

        $this->get(route('pos.e_receipts'))->assertOk()
            ->assertDontSee('<script>alert("er")</script>', false)
            ->assertSee(e('<script>alert("er")</script>'), false);
    }

    public function test_an_unknown_or_malformed_receipt_link_is_404(): void
    {
        $this->get('/p/'.str_repeat('A', 64))->assertNotFound();
        $this->get('/p/'.str_repeat('A', 63))->assertNotFound();
        $this->get('/p/'.str_repeat('A', 63).'-')->assertNotFound();
        $this->get('/p/'.rawurlencode("' OR 1=1 --"))->assertNotFound();
    }

    private function bill(): SalesInvoice
    {
        $bill = new SalesInvoice;
        $bill->forceFill([
            'document_no' => 'FB-'.uniqid(), 'customer_id' => $this->customer->id, 'branch_id' => CompanyContext::branchId(),
            'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => '100', 'discount' => '0', 'tax' => '0', 'total' => '100', 'status' => DocumentStatus::CONFIRMED,
        ])->save();

        return $bill->fresh();
    }
}
