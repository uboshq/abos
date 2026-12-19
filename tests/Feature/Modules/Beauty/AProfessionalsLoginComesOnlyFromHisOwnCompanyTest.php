<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ কর্মীর "লগইন" ঘর — কোম্পানির দেয়াল (CO, 19 ডিসেম্বর 2026; ডেমো-হাঁটায় ঘরে একজনের নাম আর ইমেইল দেখে প্রশ্ন উঠেছিল)।
 *
 * দাবি:
 * - অন্য কোম্পানির user তালিকায় আসে না (নাম বা ইমেইল কোনোটাই পাতায় নেই); এই কোম্পানির user আসে।
 * - অন্য কোম্পানির user_id হাতে POST করলে নতুন কর্মীতেও, পুরনো কর্মীর সম্পাদনাতেও ভুল দেখায় — কিছু বসে না।
 */
final class AProfessionalsLoginComesOnlyFromHisOwnCompanyTest extends TestCase
{
    use RefreshDatabase;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_login_list_and_the_save_both_stop_at_the_company_wall(): void
    {
        $other = Company::query()->where('id', '!=', CompanyContext::id())->firstOrFail();
        $stranger = User::factory()->create(['name' => 'Stranger Elsewhere', 'email' => 'stranger-elsewhere@abos.test', 'current_company_id' => $other->id]);
        $stranger->companies()->attach($other->id);
        $mine = User::factory()->create(['name' => 'Mine Here', 'email' => 'mine-here@abos.test', 'current_company_id' => CompanyContext::id()]);
        $mine->companies()->attach(CompanyContext::id());

        $this->get(route('beauty.professional.create'))->assertOk()
            ->assertDontSee('Stranger Elsewhere')->assertDontSee('stranger-elsewhere@abos.test')
            ->assertSee('Mine Here');

        $base = ['tier' => 'senior', 'engagement' => 'staff', 'home_branch_id' => $this->branch, 'active' => '1', 'online_visible' => '1'];
        $this->post(route('beauty.professional.store'), [...$base, 'display_name' => 'Rupa', 'user_id' => $stranger->id])->assertSessionHasErrors('user_id');
        $this->assertNull(Professional::query()->where('display_name', 'Rupa')->first());

        $this->post(route('beauty.professional.store'), [...$base, 'display_name' => 'Rupa', 'user_id' => $mine->id])->assertSessionHasNoErrors();
        $rupa = Professional::query()->where('display_name', 'Rupa')->firstOrFail();

        $this->get(route('beauty.professional.edit', $rupa->public_id))->assertOk()->assertDontSee('stranger-elsewhere@abos.test');
        $this->put(route('beauty.professional.update', $rupa->public_id), [...$base, 'display_name' => 'Rupa', 'user_id' => $stranger->id])->assertSessionHasErrors('user_id');
        $this->assertSame((int) $mine->id, (int) $rupa->fresh()->user_id);
    }
}
