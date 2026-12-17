<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PriceItem;
use App\Modules\Service\Models\QuoteLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৯৪ — দামের তালিকার কাজে যন্ত্রাংশের কিট ([[PriceItem::partLines()]])।
 *
 * ⓘ যা ধরে: কিট "কোড সংখ্যা" লাইনে লেখা যায়, অচেনা কোডে কোন লাইন তা বলে থামে; কাজটা বাছলে মজুরি, মূল যন্ত্রাংশ আর
 *   কিটের সবগুলো সংখ্যাসহ কোটেশনে বসে; ফর্মে কিট আবার লেখায় ফেরে (১০ সংখ্যা ১ হয়ে যায় না)।
 */
final class AJobPutsItsWholeKitOnTheQuoteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
    }

    public function test_the_kit_is_saved_and_lands_on_the_quote(): void
    {
        $parts = Product::query()->where('is_service', false)->whereNotNull('code')->orderBy('id')->limit(2)->get();
        $this->assertCount(2, $parts, 'ⓘ ডেমোতে দুটো মজুদের পণ্য লাগে');
        $form = ['name' => 'Board service', 'labour_price' => '800', 'device_type' => 'phone', 'is_active' => '1'];

        $this->post(route('service.price.store'), $form + ['kit' => "NO-SUCH-CODE 2"])->assertSessionHasErrors('kit');
        $this->post(route('service.price.store'), $form + ['kit' => $parts[0]->code." 10\n".$parts[1]->code])->assertSessionHasNoErrors();
        $item = PriceItem::query()->where('name', 'Board service')->firstOrFail();
        $this->assertCount(2, $item->partLines());
        $this->get(route('service.price.edit', ['item' => $item->id]))->assertOk()->assertSee($parts[0]->code.' 10');

        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-KIT-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DIAGNOSING, 'customer_name' => 'Test', 'customer_phone' => '01700000007',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
        $this->post(route('service.job.quote', ['job' => $job->id]), ['diagnosis' => 'Board', 'price_items' => [$item->id]])->assertSessionHasNoErrors();
        $lines = QuoteLine::query()->where('job_card_id', $job->id)->orderBy('line_no')->get();
        $this->assertSame([QuoteLine::LABOUR, QuoteLine::PART, QuoteLine::PART], $lines->pluck('kind')->all());
        $this->assertSame('10.0000', (string) $lines[1]->qty);
    }
}
