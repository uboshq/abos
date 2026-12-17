<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Loaner;
use App\Modules\Service\Models\PriceItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — Service পাতার ফাঁক, ধাপ ৪: নম্বর জানলেও অন্যের কাগজ খোলে না।
 *
 * ⓘ যা ধরে: অন্য কোম্পানির কাজ (পাতা, স্লিপ, ট্যাগ), লোনার, দাম আর অনলাইনের অনুরোধ — ঠিকানায় আইডি বসালেও ৪০৪, আর
 *   অনুরোধ নেওয়াও যায় না; হেডারে এক শাখা বাছা থাকলে অন্য শাখার কাজও ৪০৪, "সব শাখা"-তে খোলে।
 */
final class AnotherShopsRepairStaysClosedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private User $owner;

    private int $here;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->other = Company::query()->whereKeyNot($this->company->id)->orderBy('id')->firstOrFail();
        $this->here = (int) $this->company->defaultBranch()?->id;
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        foreach ([$this->other, $this->company] as $co) {
            CompanyContext::set($co->id, $co->defaultBranch()?->id);
            app(SettingsService::class)->set('service.enabled', true);
        }
    }

    public function test_another_companys_papers_do_not_open_by_number(): void
    {
        CompanyContext::set($this->other->id, $this->other->defaultBranch()?->id);
        $job = $this->job($this->other->defaultBranch()?->id, 'JOB-OTHER-1');
        $loaner = Loaner::query()->create(['name' => 'Other loaner', 'status' => Loaner::AVAILABLE]);
        $price = PriceItem::query()->create(['name' => 'Other price', 'labour_price' => '100', 'is_active' => true]);
        $booking = Booking::query()->create(['name' => 'Other asker', 'phone' => '01711000000', 'problem' => 'No charging', 'state' => Booking::NEW]);
        CompanyContext::set($this->company->id, $this->here);

        foreach ([route('service.job.show', ['job' => $job->id]), route('service.job.slip', ['job' => $job->id]),
            route('service.job.tag', ['job' => $job->id]), route('service.loaner.edit', ['loaner' => $loaner->id]),
            route('service.price.edit', ['item' => $price->id])] as $url) {
            $this->assertSame(404, $this->get($url)->status(), "⛔ অন্য কোম্পানির কাগজ খুলল: {$url}");
        }

        $this->assertSame(404, $this->post(route('service.booking.accept', ['booking' => $booking->id]))->status());
        $this->assertSame(Booking::NEW, Booking::query()->withoutGlobalScopes()->findOrFail($booking->id)->state, '⛔ অন্য কোম্পানির অনুরোধ নেওয়া হলো।');
    }

    public function test_another_branchs_job_opens_only_in_all_branches_view(): void
    {
        $away = (int) Branch::query()->create(['company_id' => $this->company->id, 'code' => 'SVC-AWAY', 'name_en' => 'Away branch', 'is_active' => true])->id;
        $job = $this->job($away, 'JOB-AWAY-1');

        $this->lookAtBranch($this->here);
        $this->assertSame(404, $this->get(route('service.job.show', ['job' => $job->id]))->status(), '⛔ অন্য শাখার কাজ এক-শাখার দেখায় খুলল।');

        $this->lookAtBranch(null);
        $this->get(route('service.job.show', ['job' => $job->id]))->assertOk()->assertSee('JOB-AWAY-1');
    }

    private function job(?int $branch, string $no): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => $branch, 'document_no' => $no, 'received_at' => now(), 'intake_kind' => JobCard::OWN_PAID,
            'status' => JobCard::RECEIVED, 'customer_name' => 'Cust', 'customer_phone' => '01700000000', 'device_type' => 'phone',
            'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
        ]);
    }

    private function lookAtBranch(?int $branch): void
    {
        $this->owner->forceFill(['view_all_branches' => $branch === null, 'current_branch_id' => $branch ?? $this->here])->save();
        $this->owner = $this->owner->fresh();
        $this->actingAs($this->owner);
        CompanyContext::set($this->company->id, $branch ?? $this->here);
    }
}
