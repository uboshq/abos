<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\PosService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ ম্যানেজারের মোবাইলে অনুমোদন — মালিক, ১৭ ডিসেম্বর ২০২৬ (নমুনা v2 অমিল ৯৪), সার্ভারের অংশ।
 *
 * দাবি:
 * - অনুরোধ জন্মালেই সইকারীর কাছে "আপনার অনুমোদন চাই" (`approval.waiting`, জরুরি — পুশে যায়), অনুরোধের পাতার ঠিকানাসহ;
 *   একই ধাপের খবর একবারই, আর অনুরোধকারী নিজে পান না।
 * - কাউন্টার ঝোলা বিলের অবস্থা দেখে: অপেক্ষা (কার কাছে, কেবল নাম) → সইয়ের পর আর অপেক্ষা নয়; ফেরত দিলে `rejected`।
 * - অন্য কোম্পানির বিলের অবস্থা দেখা যায় না।
 */
final class TheManagerSignsFromThePhoneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    private Warehouse $warehouse;

    private User $cashier;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->manager = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->cashier = User::query()->where('email', 'sales@abos.test')->firstOrFail();
        $this->actingAs($this->cashier);

        app(SettingsService::class)->set('sales.screen_pos', true);
        app(StandardChart::class)->install();
        app(CashTillService::class)->ensurePrimaryTill();

        $this->product = Product::query()->firstOrFail();
        $this->warehouse = Warehouse::query()->firstOrFail();
    }

    public function test_the_signer_hears_at_once_and_the_asker_does_not(): void
    {
        $bill = $this->askForADiscount();
        $approval = Approval::query()->where('action', 'discount')->pending()->latest('id')->firstOrFail();

        $told = Notification::query()->where('user_id', $this->manager->id)->where('type', 'approval.waiting')->get();
        $this->assertCount(1, $told, '⛔ সইকারী অনুরোধের খবর পাননি (বা দুইবার পেয়েছেন)।');
        $this->assertSame(route('approval.inbox.show', $approval->id), $told->first()?->url, '⛔ খবরে অনুরোধের পাতা নেই।');
        $this->assertContains($told->first()?->priority, ['high', 'critical'], '⛔ খবরটা জরুরি নয় — ফোনে পুশ যাবে না।');

        $this->assertFalse(
            Notification::query()->where('user_id', $this->cashier->id)->where('type', 'approval.waiting')->exists(),
            '⛔ অনুরোধকারী নিজের অনুরোধের খবর পেয়েছেন।',
        );
        $this->assertSame(SalesInvoice::query()->whereKey($bill->id)->value('status'), 'draft');
    }

    public function test_the_counter_sees_waiting_then_not_waiting_once_signed(): void
    {
        $bill = $this->askForADiscount();

        $this->getJson(route('sales.pos.approval_state', $bill))->assertOk()
            ->assertJsonPath('state', 'waiting')
            ->assertJsonPath('no', $bill->document_no)
            ->assertJson(['signers' => [$this->manager->name]]);

        $approval = Approval::query()->where('action', 'discount')->pending()->latest('id')->firstOrFail();
        app(ApprovalEngine::class)->approve($approval, $this->manager, 'ফোন থেকে');

        $state = $this->getJson(route('sales.pos.approval_state', $bill))->assertOk()->json('state');
        $this->assertContains($state, ['done', 'ready'], '⛔ সইয়ের পরেও কাউন্টার "অপেক্ষা" দেখছে।');
    }

    public function test_a_turned_down_request_reads_rejected(): void
    {
        $bill = $this->askForADiscount();
        $approval = Approval::query()->where('action', 'discount')->pending()->latest('id')->firstOrFail();
        app(ApprovalEngine::class)->reject($approval, $this->manager, 'ছাড় বেশি');

        $this->getJson(route('sales.pos.approval_state', $bill))->assertOk()->assertJsonPath('state', 'rejected');
    }

    public function test_another_companys_bill_is_not_found(): void
    {
        $bill = $this->askForADiscount();
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        SalesInvoice::query()->whereKey($bill->id)->update(['company_id' => $other->id]);

        $this->getJson(route('sales.pos.approval_state', $bill->id))->assertNotFound();
    }

    private function askForADiscount(): SalesInvoice
    {
        try {
            app(PosService::class)->checkout(['warehouse_id' => $this->warehouse->id, 'paid' => '3500'],
                [['product_id' => $this->product->id, 'qty' => '1', 'rate' => '5000', 'discount' => '1500']]);
            $this->fail('⛔ সীমার বেশি ছাড় সই ছাড়াই পার হয়েছে।');
        } catch (ValidationException) {
        }

        return SalesInvoice::query()->latest('id')->firstOrFail();
    }
}
