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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৩০: একই যন্ত্রের কাজ খোলা থাকলে জমায় থামা ([[JobCardRequest::after()]])।
 *
 * ⓘ যা ধরে: খোলা কাজের IMEI/সিরিয়ালে থামে, কাজের নম্বর বলে; "তবুও নিন" টিকে এগোয়; শেষ হওয়া কাজে থামে না।
 */
final class TheSameDeviceIsNotTakenInTwiceTest extends TestCase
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

    public function test_an_open_job_on_the_same_serial_stops_the_intake_until_ticked(): void
    {
        $open = $this->job(JobCard::IN_REPAIR, 'SN-ABC-778899');
        $before = JobCard::query()->count();

        $this->post(route('service.job.store'), $this->form(['serial_no' => 'SN-ABC-778899']))
            ->assertSessionHasErrors(['serial_no', 'duplicate_ok']);
        $this->assertStringContainsString($open->document_no, (string) session('errors')->first('serial_no'));
        $this->assertSame($before, JobCard::query()->count());

        $this->post(route('service.job.store'), $this->form(['serial_no' => 'SN-ABC-778899', 'duplicate_ok' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertSame($before + 1, JobCard::query()->count());
    }

    public function test_a_finished_job_does_not_stop_it(): void
    {
        $this->job(JobCard::DELIVERED, 'SN-DONE-112233');

        $this->post(route('service.job.store'), $this->form(['serial_no' => 'SN-DONE-112233']))->assertSessionHasNoErrors();
    }

    /** ⛔ abos-64 — দলের জমাতেও একই পাহারা */
    public function test_the_batch_intake_stops_too(): void
    {
        $open = $this->job(JobCard::IN_REPAIR, 'SN-BATCH-4455');
        $form = ['customer_name' => 'Acme Office', 'customer_phone' => '01711000000', 'terms_accepted' => '1', 'data_backup' => 'backed_up',
            'devices' => [['device_type' => 'phone', 'brand' => 'X', 'serial_no' => 'SN-BATCH-4455', 'problem' => 'screen']]];

        $this->post(route('service.batch.store'), $form)->assertSessionHasErrors(['devices.0.serial_no', 'duplicate_ok']);
        $this->assertSame(0, JobCard::query()->where('source', JobCard::FROM_BATCH)->count());

        $this->post(route('service.batch.store'), $form + ['duplicate_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, JobCard::query()->where('source', JobCard::FROM_BATCH)->count());
        $this->assertNotNull($open);
    }

    /** ⛔ abos-64 — "N/A", "-", "0" আর ৪ অক্ষরের কম মেলানো হয় না */
    public function test_placeholder_serials_never_match(): void
    {
        $this->assertSame([], JobCard::matchableCodes(['N/A', '-', '0', '000', 'abc', ' ', null, 'na']));
        $this->assertSame(['SN12'], JobCard::matchableCodes(['SN12']));
        $this->job(JobCard::IN_REPAIR, 'N/A');
        $this->post(route('service.job.store'), $this->form(['serial_no' => 'N/A']))->assertSessionHasNoErrors();
    }

    /** @param array<string, string> $with */
    private function form(array $with = []): array
    {
        return $with + ['customer_name' => 'Rahim', 'customer_phone' => '01711000998', 'device_type' => 'phone', 'brand' => 'Samsung',
            'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1', 'data_backup' => 'backed_up'];
    }

    private function job(string $status, string $serial): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-S-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01711222999',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'serial_no' => $serial,
        ])->fresh();
    }
}
