<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১৫: প্রতিষ্ঠানের অনেক যন্ত্র একসাথে জমা ([[BatchIntakeController]])।
 *
 * ⓘ যা ধরে: ফর্ম খোলে; ফাঁকা সারি বাদ দিয়ে প্রতিটা যন্ত্রের আলাদা জব কার্ড, সবাই এক দলের কোডে; দলের পাতায় সবগুলো;
 *   একটা সারি ভুল হলে একটাও জমা হয় না; একই IMEI দুই সারিতে নয়।
 */
final class ManyDevicesComeInTogetherTest extends TestCase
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
        $settings->set('service.sms.on_intake', false);
    }

    public function test_each_device_gets_its_own_job_under_one_batch(): void
    {
        $this->get(route('service.batch.create'))->assertOk()->assertSee('data-batch-form', false);

        $to = $this->post(route('service.batch.store'), $this->form([
            ['device_type' => 'phone', 'brand' => 'Samsung', 'model' => 'A15', 'imei1' => '356938035643809', 'problem' => 'No charging'],
            ['device_type' => 'laptop', 'brand' => 'HP', 'model' => '840', 'serial_no' => 'HP-OFF-1', 'problem' => 'Fan noise'],
            ['device_type' => 'phone', 'brand' => '', 'model' => '', 'problem' => ''],
        ]))->assertRedirect()->assertSessionHasNoErrors()->headers->get('Location');

        $jobs = JobCard::query()->where('source', JobCard::FROM_BATCH)->orderBy('id')->get();
        $this->assertCount(2, $jobs, '⛔ ফাঁকা সারি বাদ দিয়ে দুটো জব হওয়ার কথা।');
        $this->assertSame(1, $jobs->pluck('source_ref')->unique()->count(), '⛔ দুটো জব এক দলে বাঁধা নয়।');
        $this->assertSame('Acme Office', $jobs[1]->customer_name);

        $this->get((string) $to)->assertOk()->assertSee($jobs[0]->document_no)->assertSee($jobs[1]->document_no);
    }

    public function test_one_bad_row_keeps_them_all_out(): void
    {
        $this->post(route('service.batch.store'), $this->form([
            ['device_type' => 'phone', 'brand' => 'Samsung', 'imei1' => '356938035643809', 'problem' => 'No charging'],
            ['device_type' => 'phone', 'brand' => 'Samsung', 'imei1' => '356938035643809', 'problem' => 'Same phone twice'],
        ]))->assertSessionHasErrors();
        $this->post(route('service.batch.store'), $this->form([
            ['device_type' => 'phone', 'brand' => 'Samsung', 'problem' => 'ok'],
            ['device_type' => 'phone', 'brand' => 'Xiaomi', 'problem' => ''],
        ]))->assertSessionHasErrors();

        $this->assertSame(0, JobCard::query()->where('source', JobCard::FROM_BATCH)->count(), '⛔ ভুল সারি থাকলেও কিছু জমা হয়ে গেছে।');
    }

    /** @param list<array<string, string>> $devices */
    private function form(array $devices): array
    {
        return ['customer_name' => 'Acme Office', 'customer_phone' => '01711000000', 'terms_accepted' => '1', 'data_backup' => 'no_data', 'devices' => $devices];
    }
}
