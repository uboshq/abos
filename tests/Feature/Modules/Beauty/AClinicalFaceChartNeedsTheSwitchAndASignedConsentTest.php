<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\SetsUpABusinessKind;
use App\Core\Engines\Booking\BookingFlow;
use App\Core\Engines\Consent\ConsentEngine;
use App\Core\Engines\VisitRecord\VisitRecordEngine;
use App\Core\Engines\VisitRecord\VisitRecordRefused;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\Models\FaceChartPoint;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ ক্লিনিক্যালের মুখের চার্ট (পরিকল্পনা §13 সারি 97; §2 "লিখিত সম্মতি বাধ্যতামূলক"; §12 "প্রতিটা সেলুনকে ক্লিনিক ধরে নেওয়া নয়")।
 *
 * দাবি:
 * - সুইচ বন্ধ বা সেবা ক্লিনিক্যাল নয় = চার্ট নেই (not_clinical); সই-করা সম্মতি না থাকলে = না (no_consent)।
 * - ব্যাচ অন্য মালের হলে = না; ফাঁকা সারি বাদ; আবার রাখলে আগেরটা বদলে যায় (দুবার নয়)।
 * - নোট এনক্রিপ্ট করা — ডাটাবেসে খোলা লেখা নেই।
 * - নতুন সেলুন খোলার সাজে কাউন্টারের পর্দা চালু (sales.screen_pos), ডিপোর ধরনে নয়।
 */
final class AClinicalFaceChartNeedsTheSwitchAndASignedConsentTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);
    }

    /** @return array{0: AppointmentLine, 1: Appointment, 2: Product, 3: Batch} */
    private function clinicalLine(bool $clinical = true): array
    {
        $filler = Product::query()->create(['code' => 'BW-FILL', 'name_en' => 'Filler', 'is_service' => false, 'sale_price' => '0',
            'status' => DocumentStatus::CONFIRMED, 'is_active' => true]);
        $batch = Batch::query()->create(['product_id' => $filler->id, 'batch_no' => 'F-001', 'expiry_date' => now()->addYear()->toDateString()]);
        $service = Service::query()->create(['code' => 'LIPS', 'name_en' => 'Lip filler', 'duration_min' => 45, 'price' => '20000']);
        $service->forceFill(['clinical' => $clinical])->save();
        ServiceRecipe::query()->create(['service_id' => $service->id, 'product_id' => $filler->id, 'qty' => '1', 'unit' => 'ml']);

        $at = Carbon::today()->setTime(11, 0);
        $a = Appointment::query()->forceCreate(['company_id' => $this->company->id, 'branch_id' => $this->branch, 'channel' => 'desk',
            'state' => BookingFlow::IN_SERVICE, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour()]);
        $line = AppointmentLine::query()->forceCreate(['company_id' => $this->company->id, 'appointment_id' => $a->id, 'service_id' => $service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => '20000']);

        return [$line, $a, $filler, $batch];
    }

    private function sign(Appointment $a): void
    {
        $engine = app(ConsentEngine::class);
        $form = $engine->saveForm(null, 'Filler', "Allergy? *", false);
        $id = $engine->open($form, ['branch_id' => $this->branch, 'booking_id' => $a->id, 'phone' => '01711-222444', 'signer_name' => 'Rina']);
        Consent::query()->withoutGlobalScopes()->findOrFail($id)->forceFill(['signed_at' => now()])->save();
    }

    private function refusal(callable $do): string
    {
        try {
            $do();
        } catch (VisitRecordRefused $e) {
            return $e->reason;
        }

        return 'none';
    }

    public function test_the_chart_needs_the_switch_a_clinical_service_and_a_signed_consent(): void
    {
        [$line, $a, $filler, $batch] = $this->clinicalLine();
        $engine = app(VisitRecordEngine::class);
        $point = ['zone' => 'lips', 'product_id' => $filler->id, 'batch_id' => $batch->id, 'amount' => '1', 'unit' => 'ml', 'note' => 'upper lip only'];

        $this->assertSame('not_clinical', $this->refusal(fn () => $engine->chart((int) $line->id, [$point], null)), 'সুইচ ডিফল্টে বন্ধ');
        app(SettingsService::class)->set('beauty.clinical', true);
        $this->assertSame('no_consent', $this->refusal(fn () => $engine->chart((int) $line->id, [$point], null)));

        $this->sign($a);
        $other = Batch::query()->create(['product_id' => Product::query()->where('code', '<>', 'BW-FILL')->value('id'), 'batch_no' => 'X-9']);
        $this->assertSame('batch', $this->refusal(fn () => $engine->chart((int) $line->id, [[...$point, 'batch_id' => $other->id]], null)));
        $this->assertSame('amount', $this->refusal(fn () => $engine->chart((int) $line->id, [[...$point, 'amount' => '-2']], null)));

        $this->post(route('beauty.visit.chart', $line->public_id), ['_line' => $line->public_id, 'points' => [
            $point, ['zone' => 'chin', 'amount' => '0.5', 'unit' => 'ml'], ['zone' => 'forehead'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['lips', 'chin'], FaceChartPoint::query()->where('appointment_line_id', $line->id)->orderBy('id')->pluck('zone')->all(), 'ফাঁকা সারি বাদ');

        $this->post(route('beauty.visit.chart', $line->public_id), ['_line' => $line->public_id, 'points' => [$point]])->assertSessionHasNoErrors();
        $this->assertSame(1, FaceChartPoint::query()->where('appointment_line_id', $line->id)->count(), 'বদলে লেখা, দুবার নয়');
        $this->assertStringNotContainsString('upper lip only', (string) DB::table('bw_face_chart_points')->where('appointment_line_id', $line->id)->value('note'));
        $this->assertSame('upper lip only', FaceChartPoint::query()->where('appointment_line_id', $line->id)->value('note'));

        $this->get(route('beauty.checkout.booking', $a->public_id))->assertOk()->assertSee('data-face-chart', false)->assertSee('F-001');
    }

    public function test_a_plain_salon_service_has_no_chart_even_with_the_switch_on(): void
    {
        [$line, $a] = $this->clinicalLine(false);
        app(SettingsService::class)->set('beauty.clinical', true);
        $this->sign($a);
        $this->assertSame('not_clinical', $this->refusal(fn () => app(VisitRecordEngine::class)->chart((int) $line->id, [['zone' => 'lips', 'amount' => '1']], null)));
    }

    public function test_a_new_salon_opens_with_the_counter_screen_on_and_a_depot_keeps_its_own_switch(): void
    {
        $salon = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        // ⓘ the kind's settings now come with the whole set-up (config/business_kinds.php, 20 Dec 2026)
        app(SetsUpABusinessKind::class)->apply($salon, 'barber', null);
        $this->assertTrue((bool) CompanyContext::forCompany((int) $salon->id, fn () => app(SettingsService::class)->get('sales.screen_pos', false)));

        // ⓘ ডিপো — মালিক, ২২ ডিসেম্বর ২০২৬: সব পর্দা ডিফল্টে চালু (9f25a3346); ধরন বসানো কোম্পানির নিজের বন্ধ করা সুইচ উল্টে দেয় না
        CompanyContext::forCompany((int) $this->company->id, fn () => app(SettingsService::class)->set('sales.screen_pos', false));
        app(SetsUpABusinessKind::class)->apply($this->company, 'distributor', null);
        $this->assertFalse((bool) CompanyContext::forCompany((int) $this->company->id, fn () => app(SettingsService::class)->get('sales.screen_pos', false)));
    }
}
