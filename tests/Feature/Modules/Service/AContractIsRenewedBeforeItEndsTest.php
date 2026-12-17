<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\ContractItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ১০৩: চুক্তির নবায়ন ([[ContractService::renew()]], [[ServiceContractsEnding]])।
 *
 * ⓘ যা ধরে: "শিগগির শেষ" তালিকায় শেষের কাছের চুক্তি আসে, দূরেরটা নয়; এক চাপে নতুন খসড়া — একই যন্ত্র আর দাম, পরের দিন থেকে
 *   একই মেয়াদ; দ্বিতীয়বার নবায়ন নয়; SMS-এর কাজ একবারই দাগ দেয়।
 */
final class AContractIsRenewedBeforeItEndsTest extends TestCase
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
        app(SettingsService::class)->set('service.contract_remind_days', 15);
    }

    public function test_an_ending_contract_is_listed_and_renewed_once(): void
    {
        $soon = $this->contract('SCN-R-1', now()->addDays(10));
        $far = $this->contract('SCN-R-2', now()->addMonths(6));

        $this->get(route('service.contract.index', ['ending' => 1]))->assertOk()
            ->assertSee('SCN-R-1')->assertDontSee('SCN-R-2')->assertSee('data-contract-renew', false);

        $this->post(route('service.contract.renew', ['contract' => $soon->id]))->assertRedirect()->assertSessionHasNoErrors();
        $new = Contract::query()->findOrFail($soon->fresh()->renewed_by_id);
        $this->assertSame(Contract::DRAFT, $new->status);
        $this->assertSame($soon->ends_on->copy()->addDay()->toDateString(), $new->starts_on->toDateString());
        $this->assertSame($new->starts_on->copy()->addYear()->subDay()->toDateString(), $new->ends_on->toDateString(), "⛔ নবায়নের মেয়াদ এক বছর নয়।");
        $this->assertSame('0.0000', (string) $new->price);
        $this->assertSame(['356938035643809'], $new->items()->pluck('code')->all());

        $this->post(route('service.contract.renew', ['contract' => $soon->id]))->assertSessionHasErrors('renew');
        $this->get(route('service.contract.index', ['ending' => 1]))->assertDontSee('SCN-R-1');
        $this->assertNull($far->fresh()->renewed_by_id);
    }

    public function test_the_reminder_marks_each_contract_once(): void
    {
        $soon = $this->contract('SCN-R-3', now()->addDays(10));
        $this->artisan('service:contracts-ending')->assertSuccessful();
        $first = $soon->fresh()->renewal_reminded_at;
        if ($first !== null) {
            $this->travel(1)->days();
            $this->artisan('service:contracts-ending')->assertSuccessful();
            $this->assertTrue($soon->fresh()->renewal_reminded_at->equalTo($first), '⛔ একই চুক্তিতে আবার SMS।');
        } else {
            $this->assertFalse(app(\App\Core\Services\SmsOutboxService::class)->hasPhone(), '⛔ SMS চালু, তবু দাগ পড়েনি।');
        }
    }

    private function contract(string $no, \Illuminate\Support\Carbon $ends): Contract
    {
        $contract = Contract::query()->create([
            'branch_id' => CompanyContext::branchId(), 'document_no' => $no, 'kind' => 'amc', 'customer_id' => Customer::query()->value('id'),
            'title' => 'Yearly care', 'starts_on' => $ends->copy()->subYear()->addDay(), 'ends_on' => $ends, 'price' => '0',
            'covers' => 'labour', 'visits_per_year' => 0, 'status' => Contract::ACTIVE,
        ]);
        ContractItem::query()->create(['contract_id' => $contract->id, 'code' => '356938035643809', 'device_type' => 'phone']);

        return $contract->fresh();
    }
}
