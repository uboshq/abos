<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\MasterData;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\MasterData\Models\PartyType;
use App\Modules\MasterData\Support\PartyKinds;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ Channel partners get their own group (owner, 20 Dec 2026) - the migration on an old company's list.
 *
 * ⛔ Guards: DISTRIB moves to the channel group with its code kept; a name still at the old default gets the new one, a name the
 *   company gave itself is never touched; the six new channel kinds arrive switched off (an old company's menu is unchanged);
 *   running it twice adds nothing; down() takes back only the unused added rows and the names.
 */
final class ChannelPartnersGetTheirOwnGroupTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'app/Modules/MasterData/Database/Migrations/2027_12_21_120000_channel_partners_get_their_own_group.php';

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    public function test_an_old_list_gets_the_group_the_new_names_and_the_new_kinds_switched_off(): void
    {
        // an old company's list, as it stood before 20 Dec: DISTRIB in B2B, the old default names, no new channel kinds
        $rows = fn () => DB::table('mdm_party_types')->where('company_id', $this->company->id);
        $rows()->whereIn('code', PartyKinds::ADDED_CHANNEL)->delete();
        $rows()->where('code', 'DISTRIB')->update(['segment' => PartyKinds::B2B]);
        foreach (PartyKinds::RENAMED_20_DEC as $code => [$oldEn, $oldBn]) {
            $rows()->where('code', $code)->update(['name_en' => $oldEn, 'name_bn' => $oldBn]);
        }
        // ⛔ the company named one itself
        $rows()->where('code', 'RETAIL')->update(['name_bn' => 'দোকানদার']);

        $this->migration()->up();
        $this->migration()->up();

        $type = fn (string $code): object => $rows()->where('code', $code)->first();
        $this->assertSame(PartyKinds::CHANNEL, $type('DISTRIB')->segment);
        $this->assertSame('ডিস্ট্রিবিউটর', $type('DISTRIB')->name_bn);
        $this->assertSame(['Reseller', 'রিসেলার'], [$type('WHOLEBUY')->name_en, $type('WHOLEBUY')->name_bn]);
        $this->assertSame('হোলসেলার', $type('WHOLE')->name_bn);
        $this->assertSame('দোকানদার', $type('RETAIL')->name_bn, "⛔ the company's own name was overwritten");

        foreach (PartyKinds::ADDED_CHANNEL as $code) {
            $this->assertSame(1, $rows()->where('code', $code)->count(), "⛔ {$code} missing or twice");
            $this->assertFalse((bool) $type($code)->is_active, "⛔ {$code} arrived switched on in an old company");
            $this->assertSame(PartyKinds::CHANNEL, $type($code)->segment);
            $this->assertNotEmpty($type($code)->public_id);
        }
    }

    public function test_down_takes_back_only_unused_rows_and_the_names(): void
    {
        $used = PartyType::query()->where('code', 'STOCKIST')->firstOrFail();
        DB::table('customers')->where('company_id', $this->company->id)->orderBy('id')->limit(1)->update(['party_type_id' => $used->id]);

        $this->migration()->down();

        $rows = fn () => DB::table('mdm_party_types')->where('company_id', $this->company->id);
        $this->assertTrue($rows()->where('code', 'STOCKIST')->exists(), '⛔ a kind a customer uses was deleted');
        $this->assertFalse($rows()->where('code', 'FRANCHISE')->exists());
        $this->assertSame('পরিবেশক', $rows()->where('code', 'DISTRIB')->value('name_bn'));
        $this->assertSame(PartyKinds::B2B, $rows()->where('code', 'DISTRIB')->value('segment'));
    }

    private function migration(): object
    {
        return require base_path(self::MIGRATION);
    }
}
