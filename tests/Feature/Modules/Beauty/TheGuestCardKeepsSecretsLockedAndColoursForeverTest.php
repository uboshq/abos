<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Services\PhoneModules;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Api\AuthController;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\BeautyProfileCard;
use App\Modules\Beauty\Models\ColourFormula;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ⭐ বিউটির গ্রাহক-পাতা (নমুনা B0 ট্যাব ৬ আর ৮; [[BeautyProfileCard]], `/api/v1/beauty/customers/…`):
 * গোপন অংশ চাবি ছাড়া তালাবন্ধ আর দেখা অডিটে; রঙের ফর্মুলা কেবল নতুন লাইন; পাতায় আগাম, পরিবার, সম্মতি।
 */
final class TheGuestCardKeepsSecretsLockedAndColoursForeverTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branchId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branchId = (int) $company->defaultBranch()->id;
        CompanyContext::set((int) $company->id, $this->branchId);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $settings = app(SettingsService::class);
        $settings->set('beauty.enabled', true);
        $settings->set(PhoneModules::key('beauty'), true);
    }

    private function guest(): Customer
    {
        $id = app(CustomerByPhone::class)->forPhone(CompanyContext::id(), '01719000777', 'Sharmin', $this->branchId);

        return Customer::query()->findOrFail($id);
    }

    public function test_the_secret_part_opens_only_with_its_key_and_every_look_is_logged(): void
    {
        $guest = $this->guest();
        $card = app(BeautyProfileCard::class);
        $card->saveSensitive((int) $guest->id, 'Paraben', now()->subDays(7)->toDateString(), 'negative', null, $this->owner);

        $seen = $card->card((int) $guest->id, $this->owner);
        $this->assertFalse($seen['sensitive']['locked']);
        $this->assertSame('Paraben', $seen['sensitive']['allergies']);
        $profile = CustomerProfile::query()->where('customer_id', $guest->id)->firstOrFail();
        $this->assertTrue(AuditTrail::query()->where('auditable_type', $profile->getMorphClass())->where('auditable_id', $profile->id)
            ->where('action', 'viewed_sensitive')->exists(), 'the look is in the audit');

        $clerk = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->get()
            ->first(fn (User $u) => $u->can('beauty.view') && ! $u->can('beauty.consent.view_sensitive'));
        if ($clerk === null) {
            Permission::findOrCreate('beauty.view', 'web');
            $clerk = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereKeyNot($this->owner->id)->firstOrFail();
            $clerk->givePermissionTo('beauty.view');
        }

        $locked = $card->card((int) $guest->id, $clerk->fresh());
        $this->assertSame(['locked' => true], $locked['sensitive']);
    }

    public function test_each_visit_adds_a_formula_line_and_old_ones_never_change(): void
    {
        $guest = $this->guest();
        Sanctum::actingAs($this->owner, [AuthController::APP]);

        $this->postJson("/api/v1/beauty/customers/{$guest->public_id}/formulas", [
            'shades' => '7.1 + 8.0', 'shade_grams' => 60, 'developer_percent' => 6, 'developer_grams' => 90, 'processing_minutes' => 35,
        ])->assertCreated();
        $this->postJson("/api/v1/beauty/customers/{$guest->public_id}/formulas", ['shades' => '7.1', 'developer_percent' => 140])
            ->assertUnprocessable();

        $card = $this->getJson("/api/v1/beauty/customers/{$guest->public_id}")->assertOk()->json('data');
        $this->assertSame('7.1 + 8.0', $card['formulas'][0]['shades']);
        $this->assertSame(35, $card['formulas'][0]['processing_minutes']);
        $this->assertArrayHasKey('prepaid', $card);
        $this->assertArrayHasKey('family', $card);
        $this->assertFalse($card['consents']['sms'], 'no word = no');

        $this->expectException(LogicException::class);
        ColourFormula::query()->firstOrFail()->update(['shades' => '9.0']);
    }
}
