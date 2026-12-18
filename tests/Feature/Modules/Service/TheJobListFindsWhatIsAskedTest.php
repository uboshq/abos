<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৮ ডিসেম্বর ২০২৬ — Service পাতার ফাঁক, ধাপ ২: কাজের তালিকার খোঁজ আর ছাঁকনি, বোর্ডের টেকনিশিয়ান ছাঁকনি।
 *
 * ⓘ যা ধরে: ফোন, IMEI আর জব নম্বরে খোঁজ মেলে; না মিললে "কিছু মেলেনি" (খালি তালিকার কথা নয়); "খোলা" আর একটা ধাপ ধরে
 *   ছাঁকা; অচেনা ধাপ লিখলে সব; বোর্ডে টেকনিশিয়ান বাছলে কেবল তাঁর কাজ।
 */
final class TheJobListFindsWhatIsAskedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('service.enabled', true);
    }

    public function test_search_finds_by_phone_imei_and_number_and_says_when_nothing_matches(): void
    {
        $this->job('JOB-FA-1', JobCard::RECEIVED, ['customer_phone' => '01811222333', 'imei1' => '356938035643809']);
        $this->job('JOB-FA-2', JobCard::RECEIVED, ['customer_phone' => '01922333444']);

        $this->get(route('service.job.index', ['q' => '01811222333']))->assertOk()->assertSee('JOB-FA-1')->assertDontSee('JOB-FA-2');
        $this->get(route('service.job.index', ['q' => '356938035643809']))->assertOk()->assertSee('JOB-FA-1')->assertDontSee('JOB-FA-2');
        $this->get(route('service.job.index', ['q' => 'JOB-FA-2']))->assertOk()->assertSee('JOB-FA-2')->assertDontSee('JOB-FA-1');
        $this->get(route('service.job.index', ['q' => 'nothing-like-this']))->assertOk()
            ->assertSee(__('core.empty.no_results'), false)->assertDontSee(__('service::message.no_jobs'), false);
    }

    public function test_the_state_filter_keeps_to_its_stage(): void
    {
        $this->job('JOB-ST-OPEN', JobCard::IN_REPAIR);
        $this->job('JOB-ST-DONE', JobCard::DELIVERED);

        $this->get(route('service.job.index', ['state' => 'open']))->assertOk()->assertSee('JOB-ST-OPEN')->assertDontSee('JOB-ST-DONE');
        $this->get(route('service.job.index', ['state' => JobCard::DELIVERED]))->assertOk()->assertSee('JOB-ST-DONE')->assertDontSee('JOB-ST-OPEN');
        $this->get(route('service.job.index', ['state' => 'nonsense']))->assertOk()->assertSee('JOB-ST-OPEN')->assertSee('JOB-ST-DONE');
    }

    public function test_the_board_shows_only_the_chosen_technicians_jobs(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $tech = Technician::query()->create(['branch_id' => CompanyContext::branchId(), 'user_id' => $owner->id, 'is_active' => true]);
        $this->job('JOB-BD-MINE', JobCard::DIAGNOSING, ['technician_id' => $tech->id]);
        $this->job('JOB-BD-NOBODY', JobCard::DIAGNOSING);

        $this->get(route('service.board'))->assertOk()->assertSee('JOB-BD-MINE')->assertSee('JOB-BD-NOBODY');
        $this->get(route('service.board', ['technician' => $tech->id]))->assertOk()->assertSee('JOB-BD-MINE')->assertDontSee('JOB-BD-NOBODY');
    }

    /** @param  array<string, mixed>  $extra */
    private function job(string $no, string $status, array $extra = []): JobCard
    {
        return JobCard::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => $no, 'received_at' => now(), 'intake_kind' => JobCard::OWN_PAID,
            'status' => $status, 'customer_name' => 'Cust', 'customer_phone' => '01700000000', 'device_type' => 'phone',
            'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            ...$extra,
        ]);
    }
}
