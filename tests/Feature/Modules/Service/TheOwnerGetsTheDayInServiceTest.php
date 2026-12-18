<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\ServiceDigest;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩০ — মালিকের দৈনিক সার্ভিস সারাংশ ([[ServiceDigest]])।
 *
 * ⓘ যা ধরে: নম্বর না থাকলে কিছুই যায় না; আজ জমা ২ (একটা আবার-ফেরত), ফেরত ১, দেরি ১, তৈরি পড়ে ১ গোনে;
 *   ভুল নম্বর বাদ, দুই লেখার একই নম্বর একবার; একই দিনে দ্বিতীয়বার আর যায় না; কমান্ড চলে।
 */
final class TheOwnerGetsTheDayInServiceTest extends TestCase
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

    private function job(string $status, array $extra = []): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-DGS-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000130',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ...$extra,
        ]);
    }

    public function test_the_owner_is_texted_the_day_once(): void
    {
        $digest = app(ServiceDigest::class);
        $before = $digest->for(Carbon::today());
        $first = $this->job(JobCard::IN_REPAIR, ['promised_on' => now()->subDays(2)->toDateString()]);
        $this->job(JobCard::READY, ['rework_of_id' => $first->id]);
        $this->job(JobCard::DELIVERED, ['received_at' => now()->subDays(5), 'delivered_at' => now()]);

        $d = $digest->for(Carbon::today());
        $this->assertSame($before['received'] + 2, $d['received']);
        $this->assertSame($before['delivered'] + 1, $d['delivered']);
        $this->assertSame($before['late'] + 1, $d['late']);
        $this->assertSame($before['ready'] + 1, $d['ready']);
        $this->assertSame($before['comebacks'] + 1, $d['comebacks']);

        $this->assertSame(0, $digest->send(Carbon::today()), 'ⓘ নম্বর নেই = বন্ধ');

        app(SettingsService::class)->set('service.digest.phones', '01711-000130, +8801711000130, 12');
        $this->assertSame(1, $digest->send(Carbon::today()));
        $sms = SmsOutbox::query()->where('source', ServiceDigest::SOURCE)->get();
        $this->assertCount(1, $sms);
        $this->assertSame('8801711000130', $sms[0]->phone);
        $this->assertStringContainsString((string) $d['received'], $sms[0]->body);

        $this->assertSame(0, $digest->send(Carbon::today()), 'ⓘ একই দিনে একবারই');
        $this->artisan('service:digest')->assertSuccessful();
        $this->assertSame(1, SmsOutbox::query()->where('source', ServiceDigest::SOURCE)->count());
    }
}
