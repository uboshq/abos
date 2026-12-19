<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Pos\Models\BusinessKind;
use App\Modules\Pos\Models\KindSetting;
use App\Modules\Pos\Services\PackEngine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ ব্যবসার ধরনের পাতার "রাখুন" (pos.kinds.update) — টেস্ট-ফাঁক খোঁজায় (২০ ডিসেম্বর ২০২৬) দরজাটার কোনো টেস্ট ছিল না;
 *   [[ThePackEngineTest]] সারি হাতে বসায়, পাতার পথ দেখে না।
 *
 *   ⓵ কোম্পানির স্তরে চালু করা ধরন কাউন্টারে চালু
 *   ⓶ শাখায় বন্ধ করলে কেবল সেই শাখায় বন্ধ — কোম্পানিতে চালুই থাকে (কাছের স্তরের সিদ্ধান্ত)
 *   ⓷ শাখায় আবার ওপরের মতো করলে শাখার সারি মোছে — অকারণ সারি জমে না, ওপরের বদল আবার শাখায় পৌঁছায়
 *   ⓸ কেবল দেখার চাবিতে রাখা যায় না
 */
final class ACounterKindIsDecidedAtTheNearestLevelTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private BusinessKind $kind;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->kind = BusinessKind::query()->whereNull('company_id')->where('key', 'door')->firstOrFail();
    }

    public function test_a_branch_can_switch_off_what_the_company_switched_on_and_back(): void
    {
        $branchId = (int) $this->company->defaultBranch()->id;
        $engine = app(PackEngine::class);

        $this->put(route('pos.kinds.update'), ['kinds' => [$this->kind->id]])->assertRedirect(route('pos.kinds'))->assertSessionHasNoErrors();
        $this->assertTrue($engine->enabledKinds($this->company->id)->has($this->kind->id), '⛔ কোম্পানিতে চালু করা ধরন চালু হলো না।');
        $this->assertTrue($engine->enabledKinds($this->company->id, $branchId)->has($this->kind->id), '⛔ কোম্পানির চালু ধরন শাখায় পৌঁছাল না।');

        $this->put(route('pos.kinds.update'), ['branch' => $branchId, 'kinds' => []])->assertRedirect(route('pos.kinds', ['branch' => $branchId]));
        $this->assertFalse($engine->enabledKinds($this->company->id, $branchId)->has($this->kind->id), '⛔ শাখায় বন্ধ করা ধরন শাখায় চালুই রইল।');
        $this->assertTrue($engine->enabledKinds($this->company->id)->has($this->kind->id), '⛔ শাখার বন্ধ কোম্পানিতেও বন্ধ করল।');

        $this->put(route('pos.kinds.update'), ['branch' => $branchId, 'kinds' => [$this->kind->id]]);
        $this->assertFalse(KindSetting::query()->where('branch_id', $branchId)->where('business_kind_id', $this->kind->id)->exists(),
            '⛔ ওপরের মতো সিদ্ধান্তেও শাখার সারি রয়ে গেল — কোম্পানির পরের বদল শাখায় আর পৌঁছাবে না।');
        $this->assertTrue($engine->enabledKinds($this->company->id, $branchId)->has($this->kind->id));
    }

    public function test_the_viewing_key_cannot_save_the_kinds(): void
    {
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);
        Permission::findOrCreate('pos.view', 'web');
        $clerk->givePermissionTo(['pos.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($clerk->fresh())->put(route('pos.kinds.update'), ['kinds' => [$this->kind->id]])->assertForbidden();
        $this->assertFalse(KindSetting::query()->where('business_kind_id', $this->kind->id)->exists(), '⛔ দেখার চাবিতে ধরন চালু হলো।');
    }
}
