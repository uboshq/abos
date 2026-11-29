<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Integrity\AccountsChecks;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ব্যাংকের খাত বসে ছিল ভাতার কোডে (১১১৯) — মাইগ্রেশন সেটাকে খালি কোডে সরায়, আসল খাত বসায়, খাতা-যাচাই সবুজ হয়।
 *
 * ⛔ লাইভে ২৬ নভেম্বর ২০২৬ থেকে ADI আর UB-তে রাতের খাতা-যাচাই লাল ছিল (২৯ নভেম্বর ধরা পড়ে)।
 */
final class ABankOnTheLossAllowanceCodeMovesAsideTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'app/Modules/Accounts/Database/Migrations/2027_06_13_100000_a_bank_sat_on_the_loss_allowance_code.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
    }

    private function migrate(): void
    {
        /** @var Migration $migration */
        $migration = require base_path(self::MIGRATION);
        $migration->up();
    }

    private function allowance(): ?Account
    {
        return Account::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('code', StandardChart::LOSS_ALLOWANCE)->first();
    }

    /** ⭐ লাইভের অবস্থা: ছকের খাত নেই, তার কোডে ব্যাংক — ব্যাংক সরে, নাম আর id একই, আসল খাত আসে */
    public function test_the_bank_moves_to_a_free_code_and_the_real_account_arrives(): void
    {
        $this->allowance()?->forceDelete();
        // ⓘ লাইভের মতো: ব্যাংক দলের (১১০২) নিচে, ১১১৯ কোডে, নিজের নামে (ডেমো-বীজে আলাদা ব্যাংক খাত নেই, তাই এখানে বানানো)
        $bank = Account::query()->create([
            'code' => StandardChart::LOSS_ALLOWANCE, 'name_en' => 'Company Account', 'name_bn' => 'Company Account',
            'parent_id' => StandardChart::find(StandardChart::BANK)->id,
            'type' => 'asset', 'nature' => 'debit', 'money_kind' => 'bank', 'is_active' => true,
        ]);

        $this->assertNotSame([], AccountsChecks::everyStandardCodeHoldsItsAccount()->run(), 'আগে যাচাইটা লাল হওয়ার কথা');

        $this->migrate();

        $moved = Account::query()->withoutGlobalScopes()->findOrFail($bank->id);
        $this->assertContains($moved->code, ['1111', '1112', '1113', '1114', '1115', '1116', '1117', '1118'], 'ব্যাংক খালি কোডে যায়নি');
        $this->assertSame('Company Account', $moved->name_en, 'নাম বদলে গেছে');
        $this->assertSame('bank', $moved->money_kind);

        $real = $this->allowance();
        $this->assertNotNull($real, 'আসল ভাতার খাত বসেনি');
        $this->assertNotSame($bank->id, $real->id);
        $this->assertTrue(StandardChart::holdsItsMeaning($real), 'নতুন ১১১৯ ভাতার মানে ধরে না');

        $this->assertSame([], AccountsChecks::everyStandardCodeHoldsItsAccount()->run(), 'খাতা-যাচাই এখনো লাল');
    }

    /** ⓘ ঠিক খাত থাকলে কিছুই নড়ে না — আবার চালালেও */
    public function test_the_right_account_stays_where_it_is(): void
    {
        $before = $this->allowance();
        $this->assertNotNull($before);

        $this->migrate();
        $this->migrate();

        $after = $this->allowance();
        $this->assertNotNull($after);
        $this->assertSame($before->id, $after->id);
    }
}
