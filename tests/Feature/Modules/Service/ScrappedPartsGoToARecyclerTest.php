<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\EwasteLot;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১৫৬ — ই-বর্জ্যের খাতা ([[EwasteController]])।
 *
 * ⓘ যা ধরে: হাতে দেওয়া কাজের "ফেলে দেওয়া" যন্ত্রাংশই অপেক্ষায় — ফেরত দেওয়া বা খোলা কাজেরটা নয়; ওজন শূন্য বা
 *   আগামীকালের দিন ফেরে; চালানে সারি জোড়া হয়; একই সারি দ্বিতীয়বার নয়; তালিকায় চালান।
 */
final class ScrappedPartsGoToARecyclerTest extends TestCase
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

    private function line(string $status, ?string $old, string $what): QuoteLine
    {
        $job = JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => 'JOB-EW-'.uniqid(), 'received_at' => now(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => $status, 'customer_name' => 'Test', 'customer_phone' => '01700000156',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'x', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
        $line = QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => null,
            'description' => $what, 'qty' => '1', 'unit_price' => '500', 'amount' => '500', 'line_no' => 1]);
        $line->forceFill(['old_part' => $old])->save();

        return $line;
    }

    public function test_scrapped_parts_are_handed_over_once_with_weight_and_certificate(): void
    {
        $a = $this->line(JobCard::DELIVERED, 'scrapped', 'Old battery');
        $b = $this->line(JobCard::DELIVERED, 'scrapped', 'Old screen');
        $kept = $this->line(JobCard::DELIVERED, 'returned', 'Given back board');
        $open = $this->line(JobCard::READY, 'scrapped', 'Still open flex');

        $this->get(route('service.ewaste.index'))->assertOk()->assertSee('data-ewaste-line="'.$a->id.'"', false)
            ->assertDontSee('data-ewaste-line="'.$kept->id.'"', false)->assertDontSee('data-ewaste-line="'.$open->id.'"', false);

        $base = ['recycler' => 'Green Recyclers Ltd', 'certificate_no' => 'DoE-EW-77', 'handed_on' => now()->toDateString()];
        $this->post(route('service.ewaste.store'), [...$base, 'line_ids' => [$a->id], 'weight_kg' => '0'])->assertSessionHasErrors('weight_kg');
        $this->post(route('service.ewaste.store'), [...$base, 'line_ids' => [$a->id], 'weight_kg' => '1.2', 'handed_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('handed_on');
        $this->post(route('service.ewaste.store'), [...$base, 'line_ids' => [$a->id, $kept->id], 'weight_kg' => '1.2'])->assertSessionHasErrors('line_ids');
        $this->post(route('service.ewaste.store'), [...$base, 'line_ids' => [$open->id], 'weight_kg' => '1.2'])->assertSessionHasErrors('line_ids');
        $this->assertSame(0, EwasteLot::query()->count());

        $this->post(route('service.ewaste.store'), [...$base, 'line_ids' => [$a->id, $b->id], 'weight_kg' => '1.250'])->assertSessionHasNoErrors();
        $lot = EwasteLot::query()->firstOrFail();
        $this->assertSame((int) $lot->id, (int) $a->fresh()->ewaste_lot_id);
        $this->assertSame((int) $lot->id, (int) $b->fresh()->ewaste_lot_id);
        $this->assertNull($kept->fresh()->ewaste_lot_id);

        // ⓘ একই সারি দ্বিতীয়বার নয়
        $this->post(route('service.ewaste.store'), [...$base, 'line_ids' => [$a->id], 'weight_kg' => '0.5'])->assertSessionHasErrors('line_ids');
        $this->assertSame(1, EwasteLot::query()->count());

        $this->get(route('service.ewaste.index'))->assertOk()->assertSee('data-ewaste-lot="'.$lot->id.'"', false)->assertSee('DoE-EW-77')
            ->assertDontSee('data-ewaste-line="'.$a->id.'"', false);
    }
}
