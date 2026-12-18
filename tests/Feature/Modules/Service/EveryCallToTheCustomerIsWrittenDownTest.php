<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobContact;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩২ — গ্রাহকের সাথে যোগাযোগের খাতা ([[JobContactController]])।
 *
 * ⓘ যা ধরে: অচেনা ফল ফেরে; "পরে ফোন" তারিখ ছাড়া ফেরে; লেখা জবের পাতায় দেখায়; "আজকের ফোন" তালিকায় কেবল শেষ লেখার
 *   তারিখ আজ বা আগে এমন খোলা জব — পরে আরেকটা লেখা (তারিখ ছাড়া) দিলে আর থাকে না।
 */
final class EveryCallToTheCustomerIsWrittenDownTest extends TestCase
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

    public function test_contacts_are_logged_and_due_calls_are_listed(): void
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-CNT-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::AWAITING_CONSENT, 'customer_name' => 'Test', 'customer_phone' => '01700000132',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
        $url = route('service.job.contact', ['job' => $job->id]);

        $this->post($url, ['channel' => 'call', 'outcome' => 'shouted'])->assertSessionHasErrors('outcome');
        $this->post($url, ['channel' => 'call', 'outcome' => 'call_back'])->assertSessionHasErrors('next_at');
        $this->post($url, ['channel' => 'call', 'outcome' => 'call_back', 'note' => 'Busy now', 'next_at' => now()->addHour()->format('Y-m-d H:i')])
            ->assertSessionHasNoErrors();
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('Busy now');

        // ⓘ সময় হলো — তালিকায় আসে
        JobContact::query()->latest('id')->firstOrFail()->forceFill(['next_at' => now()->subMinute()])->save();
        $this->get(route('service.contacts.due'))->assertOk()->assertSee('data-contact-due="'.$job->id.'"', false);

        // ⓘ পরের লেখায় তারিখ নেই — আর তালিকায় নয়
        $this->post($url, ['channel' => 'call', 'outcome' => 'agreed'])->assertSessionHasNoErrors();
        $this->get(route('service.contacts.due'))->assertOk()->assertDontSee('data-contact-due="'.$job->id.'"', false);
        $this->assertSame(2, JobContact::query()->where('job_card_id', $job->id)->count());
    }
}
