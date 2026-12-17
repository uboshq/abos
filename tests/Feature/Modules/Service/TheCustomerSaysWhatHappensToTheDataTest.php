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
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৪৩: জমার সময় ডেটার কথা (ব্যাকআপ / মুছে যেতে পারে / ডেটা নেই)।
 *
 * ⓘ যা ধরে: চালু থাকলে না বেছে জমা হয় না; বাছলে কার্ডে আর স্লিপে লেখা থাকে; বন্ধ থাকলে আগের মতো।
 */
final class TheCustomerSaysWhatHappensToTheDataTest extends TestCase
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

    public function test_the_data_question_must_be_answered_and_is_printed(): void
    {
        $this->get(route('service.job.create'))->assertOk()->assertSee('name="data_backup"', false);

        $this->post(route('service.job.store'), $this->form())->assertSessionHasErrors('data_backup');
        $this->assertSame(0, JobCard::query()->count());

        $this->post(route('service.job.store'), $this->form(['data_backup' => 'may_lose']))->assertRedirect()->assertSessionHasNoErrors();
        $job = JobCard::query()->latest('id')->firstOrFail();
        $this->assertSame('may_lose', $job->data_backup);
        $this->get(route('service.job.slip', ['job' => $job->id]))->assertOk();
        $html = view('service::print.slip', ['title' => 'x', 'job' => $job->load('branch'), 'terms' => '', 'paper' => \App\Core\Engines\Print\PaperSize::of(\App\Core\Engines\Print\PaperSize::A4)])->render();
        $this->assertStringContainsString(__('service::field.data_backup_is.may_lose'), $html);
    }

    public function test_switched_off_it_is_not_asked(): void
    {
        app(SettingsService::class)->set('service.data_consent', false);
        $this->post(route('service.job.store'), $this->form())->assertRedirect()->assertSessionHasNoErrors();
    }

    /** @param array<string, string> $with */
    private function form(array $with = []): array
    {
        return $with + ['customer_name' => 'Rahim', 'customer_phone' => '01711000998', 'device_type' => 'phone', 'brand' => 'Samsung',
            'model' => 'A15', 'problem' => 'No charging', 'terms_accepted' => '1'];
    }
}
