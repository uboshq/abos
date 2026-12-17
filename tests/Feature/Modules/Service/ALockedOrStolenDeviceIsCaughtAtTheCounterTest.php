<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\BlockedDevice;
use App\Modules\Service\Models\JobCard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১১২ — আটকানো তালিকার IMEI/সিরিয়াল ("35 1234-…" লেখার ধরন যা-ই হোক) জমায় নেওয়া হয় না,
 *    "তবুও নিন" দিয়েও না; তালিকা থেকে কারণ লিখে সরালে নেওয়া যায়; অ্যাক্টিভেশন-লক সেটিং চালু হলে ফোনে বাধ্যতামূলক,
 *    "চালু" হলে কাজের পাতায় লাল চিহ্ন।
 */
final class ALockedOrStolenDeviceIsCaughtAtTheCounterTest extends TestCase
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
        $settings->set('service.sms.on_progress', false);
    }

    public function test_a_blocked_imei_is_refused_until_taken_off_the_list(): void
    {
        $this->get(route('service.blocked.index'))->assertOk()->assertSee('data-blocked-add', false);
        $this->post(route('service.blocked.store'), ['code' => '35 123456-789012 4', 'reason' => 'stolen', 'reported_by' => 'Gulshan PS'])->assertSessionHasNoErrors();
        $this->post(route('service.blocked.store'), ['code' => '351234567890124', 'reason' => 'lost'])->assertSessionHasErrors('code');
        $row = BlockedDevice::query()->firstOrFail();
        $this->assertSame('351234567890124', $row->code);

        $form = $this->form(['imei1' => '351234567890124', 'duplicate_ok' => '1']);
        $this->post(route('service.job.store'), $form)->assertSessionHasErrors('imei1');
        $this->assertFalse(JobCard::query()->where('imei1', '351234567890124')->exists());

        $this->delete(route('service.blocked.destroy', ['device' => $row->id]), [])->assertSessionHasErrors('why');
        $this->delete(route('service.blocked.destroy', ['device' => $row->id]), ['why' => 'Owner found it'])->assertSessionHasNoErrors();
        $this->post(route('service.job.store'), $form)->assertSessionHasNoErrors();
    }

    public function test_the_activation_lock_is_asked_and_flagged(): void
    {
        $this->get(route('service.job.create'))->assertOk()->assertSee('data-activation-lock', false);
        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000891']))->assertSessionHasNoErrors();

        app(SettingsService::class)->set('service.activation_lock_required', true);
        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000892']))->assertSessionHasErrors('activation_lock');
        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000893', 'device_type' => 'laptop']))->assertSessionHasNoErrors();
        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000894', 'activation_lock' => 'on']))->assertSessionHasNoErrors();

        $job = JobCard::query()->where('customer_phone', '01711000894')->firstOrFail();
        $this->assertSame('on', $job->activation_lock);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('data-activation-lock-on', false);
    }

    /** ⭐ ফাঁক ১৩৭ — কোথা থেকে চিনলেন: জমায় লেখা, সেটিং চালু হলে বাধ্যতামূলক, রিপোর্টে উৎস ধরে */
    public function test_the_job_remembers_how_the_customer_found_us(): void
    {
        $this->get(route('service.job.create'))->assertOk()->assertSee('name="heard_from"', false);
        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000895', 'heard_from' => 'facebook']))->assertSessionHasNoErrors();
        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000896', 'heard_from' => 'tv_ad']))->assertSessionHasErrors('heard_from');
        app(SettingsService::class)->set('service.heard_from_required', true);
        $this->post(route('service.job.store'), $this->form(['customer_phone' => '01711000897']))->assertSessionHasErrors('heard_from');

        $this->assertSame('facebook', JobCard::query()->where('customer_phone', '01711000895')->value('heard_from'));
        $row = app(\App\Modules\Service\Services\ServiceReports::class)->heardFrom(now()->subDay(), now()->addDay())->firstWhere('source', 'facebook');
        $this->assertSame(1, $row['jobs'] ?? null);
        $this->get(route('service.report.index'))->assertOk()->assertSee('data-heard="facebook"', false);
    }

    /** @param  array<string, mixed>  $with */
    private function form(array $with = []): array
    {
        return $with + ['customer_name' => 'Rahim', 'customer_phone' => '01711000890', 'device_type' => 'phone', 'brand' => 'Samsung',
            'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1', 'data_backup' => 'backed_up'];
    }
}
