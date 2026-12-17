<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Estimate;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PriceItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৬ — যন্ত্র ছাড়া দ্রুত এস্টিমেট ([[EstimateController]], [[Estimate]])।
 *
 * ⓘ যা ধরে: দামের তালিকার কাজ আর হাতে লেখা সারিতে মোট; খালি বা আধা-লেখা সারিতে নয়; মেয়াদ প্রস্তাবের মেয়াদের সেটিং থেকে;
 *   "যন্ত্র এসেছে" জবের ফর্ম ভরে খোলে; জমা হলে এস্টিমেট কাজে বাঁধা; মেয়াদ গেলে খরচ ভরা হয় না; কাগজ ছাপা যায়।
 */
final class APriceIsGivenBeforeTheDeviceComesTest extends TestCase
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
        $settings->set('service.quote_valid_days', 5);
    }

    public function test_an_estimate_is_made_printed_and_becomes_a_job(): void
    {
        $item = PriceItem::query()->create(['device_type' => 'phone', 'name' => 'Screen fitting', 'labour_price' => '500', 'is_active' => true]);
        $this->get(route('service.estimate.create'))->assertOk()->assertSee('data-estimate-form', false)->assertSee('Screen fitting');

        $base = ['customer_name' => 'Rahim', 'customer_phone' => '01711000111', 'device_type' => 'phone', 'brand' => 'Acme', 'model' => 'X1', 'problem' => 'Cracked screen'];
        $this->post(route('service.estimate.store'), $base)->assertSessionHasErrors('price_items');
        $this->post(route('service.estimate.store'), $base + ['lines' => [['description' => 'Glass']]])->assertSessionHasErrors('lines.0.description');

        $this->post(route('service.estimate.store'), $base + ['price_items' => [$item->id], 'lines' => [['description' => 'Glass', 'amount' => '1200'], ['description' => '', 'amount' => '']]])
            ->assertSessionHasNoErrors();
        $estimate = Estimate::query()->latest('id')->firstOrFail();
        $this->assertSame('1700.0000', (string) $estimate->total);
        $this->assertSame(now()->addDays(5)->toDateString(), $estimate->valid_until->toDateString());
        $this->assertStringStartsWith('EST-', (string) $estimate->document_no);

        $this->get(route('service.estimate.index'))->assertOk()->assertSee((string) $estimate->document_no);
        $this->get(route('service.estimate.show', ['estimate' => $estimate->id]))->assertOk()->assertSee('data-estimate-convert', false);
        $this->get(route('service.estimate.print', ['estimate' => $estimate->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $to = $this->post(route('service.estimate.convert', ['estimate' => $estimate->id]))->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('source='.urlencode(JobCard::FROM_ESTIMATE), (string) $to);
        $this->assertStringContainsString('estimate=1700.00', (string) $to);
        $this->get((string) $to)->assertOk()->assertSee('Rahim')->assertSee('Cracked screen')->assertSee('value="1700"', false); // ⓘ সংখ্যার ঘর শেষের শূন্য ফেলে (x-ui.field)

        app(\App\Modules\Service\Services\JobCardService::class)->receive([
            'customer_name' => 'Rahim', 'customer_phone' => '01711000111', 'device_type' => 'phone', 'brand' => 'Acme', 'model' => 'X1',
            'problem' => 'Cracked screen', 'intake_kind' => JobCard::OWN_PAID, 'source' => JobCard::FROM_ESTIMATE, 'source_ref' => $estimate->public_id,
        ]);
        $this->assertNotNull($estimate->fresh()->job_card_id, '⛔ জমা হলেও এস্টিমেট কাজে বাঁধা হলো না।');
    }

    public function test_an_expired_estimate_does_not_carry_its_price(): void
    {
        $estimate = Estimate::query()->create(['branch_id' => CompanyContext::branchId(), 'customer_name' => 'Karim', 'device_type' => 'phone',
            'lines' => [['description' => 'Battery', 'amount' => '900.00']], 'total' => '900', 'valid_until' => now()->subDays(2)->toDateString()]);
        $to = (string) $this->post(route('service.estimate.convert', ['estimate' => $estimate->id]))->assertRedirect()->headers->get('Location');
        $this->assertStringNotContainsString('estimate=', $to);
        $this->get(route('service.estimate.show', ['estimate' => $estimate->id]))->assertOk()->assertSee(__('service::field.estimate_expired'));
    }
}
