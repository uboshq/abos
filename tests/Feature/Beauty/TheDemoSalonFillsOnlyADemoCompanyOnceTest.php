<?php

declare(strict_types=1);

namespace Tests\Feature\Beauty;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Demo\BeautyDemoSeeder;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BillLine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\MembershipPlan;
use App\Modules\Beauty\Models\PackagePlan;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Resource;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটির নমুনা সালন ([[BeautyDemoSeeder]], `beauty:demo`): কেবল `--demo` আর নমুনার কোডে; ১২ সেবা, ৬ কর্মী, ২ সপ্তাহের রোস্টার, চেয়ার-রুম,
 *   ৩ প্যাকেজ + ১ সদস্যপদ, ২০ গ্রাহক, সামনে ৩০ বুকিং (ইঞ্জিন দিয়ে), আগের দিনের বিল কাউন্টারে টাকা নিয়ে পাকা — কমিশন বসে, চেয়ারে বেচা
 *   শ্যাম্পুর বিক্রেতা বিলের লাইনে থেকে যায় (কাউন্টার লাইন নতুন করে লিখলেও); আবার চালালে কিছুই বাড়ে না।
 */
final class TheDemoSalonFillsOnlyADemoCompanyOnceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        config(['abos.beauty_demo_companies' => ['TDEPOT']]);
    }

    public function test_it_refuses_without_the_flag_and_outside_a_demo_company(): void
    {
        $this->artisan('beauty:demo', ['company' => 'TDEPOT'])->assertExitCode(1);
        $this->artisan('beauty:demo', ['company' => 'FMART', '--demo' => true])->assertExitCode(1);
        $this->assertSame(0, Service::query()->where('code', 'like', 'BWD-%')->count());
    }

    public function test_one_run_fills_the_salon_books_through_the_engine_and_bills_through_the_counter_and_a_second_run_adds_nothing(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);

        $this->assertSame(12, Service::query()->where('code', 'like', 'BWD-%')->count());
        $this->assertSame(6, Professional::query()->whereIn('display_name', ['Rumana', 'Mitu', 'Shila', 'Dipa', 'Tania', 'Nusrat'])->count());
        $this->assertEqualsCanonicalizing(['staff', 'freelance', 'chair_rental'], Professional::query()->distinct()->pluck('engagement')->all());
        $this->assertGreaterThanOrEqual(11, Resource::query()->count());
        $this->assertSame(3, PackagePlan::query()->whereIn('name_en', ['Haircut x5', 'Facial x4', 'Bridal glow'])->count());
        $this->assertSame(1, MembershipPlan::query()->where('name_en', 'Glow club')->count());
        $this->assertGreaterThanOrEqual(6 * 11, Shift::query()->count(), 'রোস্টার: ৬ জন × ১৪ দিন − সাপ্তাহিক ছুটি');

        $ahead = Appointment::query()->where('notes', 'demo')->where('starts_at', '>=', CarbonImmutable::today())->get();
        $this->assertCount(30, $ahead);
        $this->assertSame(20, Appointment::query()->where('notes', 'demo')->whereNotNull('customer_id')->distinct()->count('customer_id'));

        $paid = Appointment::query()->where('notes', 'demo')->where('state', BookingFlow::COMPLETED)->whereNotNull('sales_invoice_id')->get();
        $this->assertCount(6, $paid);
        foreach ($paid as $booking) {
            $invoice = SalesInvoice::query()->findOrFail($booking->sales_invoice_id);
            $this->assertSame(DocumentStatus::CONFIRMED, $invoice->status, 'ক্যাশিয়ার টাকা নিয়ে পাকা');
            $this->assertNull($invoice->parked_at);
        }
        $this->assertGreaterThanOrEqual(6, CommissionLine::query()->whereIn('source', ['service', 'freelance'])->count(), 'প্রতিটা পাকা বিলে কমিশনের সারি');
        $this->assertGreaterThan(0, CommissionLine::query()->where('source', 'product')->count(), 'চেয়ারে বেচা শ্যাম্পুর ভাগ');
        // ⓘ কাউন্টার লাইন নতুন করে লিখলেও চেয়ারে বেচা শ্যাম্পুর বিক্রেতা থাকে (abos-64-এর আবার-বাঁধা; CO ১৯ ডিসেম্বর)
        $shampoo = (int) \App\Modules\Inventory\Models\Product::query()->where('code', 'BWD-SHAMPOO')->value('id');
        $sold = BillLine::query()->where('kind', BillLine::PRODUCT)->whereNotNull('professional_id')->whereNotNull('sales_invoice_line_id')
            ->whereIn('sales_invoice_id', $paid->pluck('sales_invoice_id'))->count();
        $this->assertSame(3, $sold, 'তিন দিনের প্রথম বিলে শ্যাম্পু — বিক্রেতা বাঁধা');
        $this->assertGreaterThan(0, $shampoo);

        $before = Appointment::query()->count();
        $this->artisan('beauty:demo', ['company' => 'TDEPOT', '--demo' => true, '--user' => $owner->id])->assertExitCode(0);
        $this->assertSame($before, Appointment::query()->count(), 'আবার চালালে কিছুই বাড়ে না');
        $this->assertNotNull(app(\App\Core\Services\SettingsService::class)->get(BeautyDemoSeeder::MARK));
    }
}
