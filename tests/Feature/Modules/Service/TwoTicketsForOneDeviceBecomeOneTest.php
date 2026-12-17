<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobContact;
use App\Modules\Service\Models\QuoteLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৪ — বাড়তি টিকিট আসলটায় ([[JobMerge]])।
 *
 * ⓘ যা ধরে: অচেনা নম্বর, নিজের সাথে, অন্য গ্রাহক, কোটেশনের লাইন থাকা টিকিট — সব ফেরে; ঠিকটায় যোগাযোগের খাতা আসলটায় যায়,
 *   বাড়তিটা বাতিল আর কোনটায় গেল লেখা, পাতায় লিংক।
 */
final class TwoTicketsForOneDeviceBecomeOneTest extends TestCase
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
        $settings->set('service.sms.stages', '');
    }

    private function job(string $phone, string $status = JobCard::RECEIVED): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-MRG-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => $phone,
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    public function test_the_extra_ticket_folds_into_the_one_kept(): void
    {
        $keep = $this->job('01700000134', JobCard::DIAGNOSING);
        $extra = $this->job('+8801700000134');
        $other = $this->job('01800000134');
        $url = fn (JobCard $j) => route('service.job.merge', ['job' => $j->id]);

        $this->post($url($extra), ['into' => 'NOPE-1'])->assertSessionHasErrors('into');
        $this->post($url($extra), ['into' => $extra->document_no])->assertSessionHasErrors('into');
        $this->post($url($other), ['into' => $keep->document_no])->assertSessionHasErrors('into');

        $priced = $this->job('01700000134');
        QuoteLine::query()->create(['job_card_id' => $priced->id, 'kind' => QuoteLine::LABOUR, 'description' => 'Fix', 'qty' => '1',
            'unit_price' => '300', 'amount' => '300', 'line_no' => 1]);
        $this->post($url($priced), ['into' => $keep->document_no])->assertSessionHasErrors('into');

        $this->post(route('service.job.contact', ['job' => $extra->id]), ['channel' => 'call', 'outcome' => 'informed', 'note' => 'Told twice'])->assertSessionHasNoErrors();
        $this->post($url($extra), ['into' => $keep->document_no])->assertSessionHasNoErrors()->assertRedirect(route('service.job.show', ['job' => $keep->id]));

        $extra->refresh();
        $this->assertSame(JobCard::CANCELLED, $extra->status);
        $this->assertSame($keep->id, (int) $extra->merged_into_id);
        $this->assertSame(1, JobContact::query()->where('job_card_id', $keep->id)->count());
        $this->get(route('service.job.show', ['job' => $extra->id]))->assertOk()->assertSee('data-merged-into', false);
        $this->get(route('service.job.show', ['job' => $keep->id]))->assertOk()->assertSee('Told twice');
    }
}
