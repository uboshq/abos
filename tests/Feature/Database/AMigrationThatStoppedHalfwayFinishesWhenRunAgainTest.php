<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\Company;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * ⭐ Migration safety before the big release (CO, 20 Dec 2026): MySQL does not roll DDL back, so a deploy that stops halfway runs the
 * same migration again. Each step stands in its own guard, and a fill takes only the rows still empty - so the second run finishes
 * what the first left, instead of skipping it for good because the column is already there.
 */
final class AMigrationThatStoppedHalfwayFinishesWhenRunAgainTest extends TestCase
{
    use RefreshDatabase;

    private const CRM_KEYS = 'app/Modules/Crm/Database/Migrations/2027_12_29_340000_the_crm_rows_get_an_outside_key.php';

    private const ZONE_RATES = 'app/Modules/Commerce/Database/Migrations/2028_02_04_200000_a_zone_could_not_charge_by_weight.php';

    private const BILL_LINES = 'app/Modules/Beauty/Database/Migrations/2028_03_02_140000_the_counter_rewrote_the_bill_and_forgot_who_did_the_work.php';

    private const TIPS = 'app/Modules/Beauty/Database/Migrations/2028_03_03_130000_a_package_line_changed_at_the_counter_was_still_cut.php';

    public function test_old_crm_rows_get_their_key_even_when_the_column_came_in_an_earlier_run(): void
    {
        $this->seed(DemoSeeder::class);
        $company = (int) Company::query()->value('id');
        DB::table('crm_desk_settings')->where('company_id', $company)->delete();
        $id = DB::table('crm_desk_settings')->insertGetId(['company_id' => $company, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(DB::table('crm_desk_settings')->where('id', $id)->value('public_id'), 'the row stands as the first run left it');

        $this->runUp(self::CRM_KEYS);

        $this->assertNotNull(DB::table('crm_desk_settings')->where('id', $id)->value('public_id'), 'the second run fills the key');
    }

    public function test_the_zone_rate_uniques_change_over_even_when_the_basis_column_came_in_an_earlier_run(): void
    {
        // ⓘ the state a stop right after the basis column leaves: the old unique still there, the new one not yet
        Schema::table('commerce_zone_rates', fn (Blueprint $t) => $t->unique(['zone_id', 'goods_from'], 'cmzr_one_uq'));
        Schema::table('commerce_zone_rates', fn (Blueprint $t) => $t->dropUnique('cmzr_basis_uq'));
        $this->assertTrue(Schema::hasColumn('commerce_zone_rates', 'basis'));

        $this->runUp(self::ZONE_RATES);

        $this->assertTrue(Schema::hasIndex('commerce_zone_rates', 'cmzr_basis_uq'), 'the new unique comes');
        $this->assertFalse(Schema::hasIndex('commerce_zone_rates', 'cmzr_one_uq'), 'the old unique goes');
    }

    public function test_every_fixed_migration_runs_again_on_a_finished_database_without_error(): void
    {
        foreach ([self::CRM_KEYS, self::ZONE_RATES, self::BILL_LINES, self::TIPS] as $path) {
            $this->runUp($path);
        }

        $this->assertTrue(Schema::hasIndex('commerce_zone_rates', 'cmzr_basis_uq'));
        $this->assertFalse(Schema::hasIndex('commerce_zone_rates', 'cmzr_one_uq'));
        $this->assertSame(0, DB::table('crm_desk_settings')->whereNull('public_id')->count());
    }

    private function runUp(string $path): void
    {
        (require base_path($path))->up();
    }
}
