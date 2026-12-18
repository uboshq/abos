<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Events\JobCardStatusChanged;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\ContractItem;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Loaner;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\ContractService;
use App\Modules\Service\Services\FieldService;
use App\Modules\Service\Services\JobBilling;
use App\Modules\Service\Services\JobLogistics;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ সার্ভিস S6 — লোনার, চুক্তি (AMC), মাঠের সেবা, CRM-এর টিকিট থেকে জব।
 *
 * ⓘ যা ধরে: লোনার বাইরে থাকলে যন্ত্র হাতে নয়; চুক্তিতে ঢাকা যন্ত্রাংশ বিলে ওঠে না; সই ছাড়া মাঠের কাজ শেষ নয়;
 *   একই টেকনিশিয়ানের একই সময়ে দুটো যাওয়া নয়; টিকিট থেকে খোলা ফর্ম ভরা আসে, আর অবস্থা বদলের ঘটনা ছাড়ে।
 */
final class ServiceReachesTheCustomerTest extends TestCase
{
    use RefreshDatabase;

    private Product $part;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->part = Product::query()->firstOrFail();

        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.on_progress', false);
        $settings->set('service.sms.feedback', false);
    }

    public function test_the_repaired_device_waits_until_the_loaner_comes_back(): void
    {
        $job = $this->job(JobCard::RECEIVED);
        $loaner = Loaner::query()->create(['branch_id' => CompanyContext::branchId(), 'name' => 'Spare phone', 'status' => Loaner::AVAILABLE, 'deposit_amount' => '0']);
        app(JobLogistics::class)->lend($job, $loaner, null);
        $this->assertSame(Loaner::OUT, $loaner->fresh()->status);

        $job->forceFill(['status' => JobCard::READY, 'outcome' => JobCard::REPAIRED])->save();
        try {
            app(JobBilling::class)->deliver($job->fresh(), null, null);
            $this->fail('লোনার বাইরে থাকতে যন্ত্র হাতে দেওয়া গেল।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('deliver', $e->errors());
        }

        app(JobLogistics::class)->takeBack($job, false, null);
        $this->assertSame(Loaner::AVAILABLE, $loaner->fresh()->status);
    }

    public function test_parts_on_a_parts_and_labour_contract_are_not_billed(): void
    {
        $customerId = \App\Modules\Customer\Models\Customer::query()->value('id');
        $contract = Contract::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'SCN-T-1', 'kind' => 'amc', 'customer_id' => $customerId,
            'title' => 'Yearly care', 'starts_on' => now()->subMonth(), 'ends_on' => now()->addMonths(11), 'price' => '0',
            'covers' => 'parts_and_labour', 'visits_per_year' => 0, 'status' => Contract::ACTIVE,
        ]);
        ContractItem::query()->create(['contract_id' => $contract->id, 'code' => '356938035643809', 'device_type' => 'phone']);

        $job = $this->job(JobCard::READY, ['imei1' => '356938035643809', 'outcome' => JobCard::REPAIRED]);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->part->id,
            'description' => 'Display', 'qty' => '1', 'unit_price' => '1000', 'amount' => '1000', 'line_no' => 1]);
        app(ContractService::class)->cover($job);

        $this->assertSame($contract->id, $job->fresh()->contract_id, 'IMEI মিললে জব চুক্তিতে বাঁধা হয়।');
        $this->assertTrue(app(JobBilling::class)->partsOnUs($job->fresh()));
        $this->assertSame('0.0000', app(JobBilling::class)->total($job->fresh()), 'ঢাকা যন্ত্রাংশ গ্রাহকের বিলে নয়।');
    }

    public function test_a_site_visit_ends_only_with_the_customers_signature_and_never_double_books(): void
    {
        $job = $this->job(JobCard::RECEIVED);
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $this->owner->id, 'is_active' => true]);
        $at = now()->addDay()->setTime(11, 0)->format('Y-m-d H:i:s');
        $field = app(FieldService::class);
        $visit = $field->schedule($job, ['technician_id' => $tech->id, 'address' => 'House 1, Road 2', 'scheduled_at' => $at, 'duration_minutes' => 60]);

        try {
            $field->schedule($job, ['technician_id' => $tech->id, 'address' => 'Elsewhere', 'scheduled_at' => now()->addDay()->setTime(11, 30)->format('Y-m-d H:i:s')]);
            $this->fail('একই টেকনিশিয়ানের একই সময়ে দুটো যাওয়া হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scheduled_at', $e->errors());
        }

        $field->arrive($visit, '23.78', '90.4');
        try {
            $field->finish($visit, 'Fixed the fan', 'Mr Rahim', 'data:image/svg+xml;base64,PHN2Zz4=');
            $this->fail('সই ছাড়া কাজ শেষ হলো।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('signature', $e->errors());
        }

        $field->finish($visit, 'Fixed the fan', 'Mr Rahim', $this->png());
        $this->assertSame(FieldVisit::DONE, $visit->fresh()->state);
        $this->assertSame('Mr Rahim', $visit->fresh()->signer_name);
    }

    public function test_a_job_opened_from_a_crm_ticket_comes_filled_and_reports_its_moves(): void
    {
        $this->get(route('service.job.create', ['source' => JobCard::FROM_CRM_TICKET, 'source_ref' => 'TCK-0042', 'name' => 'Karim', 'phone' => '01711111111', 'problem' => 'No power']))
            ->assertOk()->assertSee('TCK-0042')->assertSee('Karim')->assertSee('No power');
        $this->get(route('service.job.create', ['source' => 'somewhere.else', 'source_ref' => 'X-1']))->assertOk()->assertDontSee('X-1');

        Event::fake([JobCardStatusChanged::class]);
        $job = $this->job(JobCard::RECEIVED, ['source' => JobCard::FROM_CRM_TICKET, 'source_ref' => 'TCK-0042']);
        $job->forceFill(['status' => JobCard::DIAGNOSING])->save();

        Event::assertDispatched(JobCardStatusChanged::class, fn (JobCardStatusChanged $e) => $e->job->source_ref === 'TCK-0042'
            && $e->from === JobCard::RECEIVED && $e->to === JobCard::DIAGNOSING);
    }

    /** @param  array<string, mixed>  $extra */
    private function job(string $status, array $extra = []): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-T-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ...$extra,
        ])->fresh();
    }

    /** ⓘ সত্যিকারের ছোট PNG (২০×২০, সাদা) — সার্ভারের সই-পরীক্ষা পেরোয় */
    private function png(): string
    {
        $image = imagecreatetruecolor(20, 20);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imageline($image, 2, 2, 18, 18, imagecolorallocate($image, 0, 0, 0));
        ob_start();
        imagepng($image, null, 0);
        $raw = (string) ob_get_clean();

        return 'data:image/png;base64,'.base64_encode($raw);
    }
}
