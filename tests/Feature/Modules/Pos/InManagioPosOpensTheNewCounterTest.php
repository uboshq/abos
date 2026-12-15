<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Managio-তে মেনুর POS নতুন কাউন্টারে যায়, পুরনো অফিসের পর্দায় নয় (মালিক, ১৫ ডিসেম্বর ২০২৬: "Puraton counter dila keno?")।
 */
final class InManagioPosOpensTheNewCounterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(\App\Core\Services\SettingsService::class)->set('sales.screen_pos', true);
    }

    public function test_managio_sends_pos_to_the_counter(): void
    {
        config(['abos.edition' => 'managio']);
        $this->get(route('sales.pos.index', ['warehouse' => 5]))
            ->assertRedirect(route('sales.pos.index', ['counter' => 1, 'warehouse' => 5]));
    }

    public function test_abos_keeps_the_office_screen(): void
    {
        config(['abos.edition' => 'abos']);
        $this->get(route('sales.pos.index'))->assertOk();
    }
}
