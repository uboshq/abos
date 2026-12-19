<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Support\CompanyContext;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ `abos:fill-bangla-names` — আদির পণ্যের বাংলা নাম (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ পাহারা: ডিফল্টে কিছুই লেখে না; `--apply`-এ কেবল খালি বাংলা নাম ভরে; আগের নাম কখনো বদলায় না; তালিকার পরে ইংরেজি নাম
 *   বদলে থাকলে বাদ; প্রতিটা বসানো নিরীক্ষার খাতায়।
 */
final class BanglaNamesFillOnlyTheEmptyOnesTest extends TestCase
{
    use RefreshDatabase;

    private string $csv;

    /** @var array<string, Product> */
    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $unit = Unit::query()->orderBy('id')->firstOrFail()->id;
        $make = fn (string $code, string $en, ?string $bn) => Product::query()->create([
            'code' => $code, 'name_en' => $en, 'name_bn' => $bn, 'unit_id' => $unit, 'is_active' => true,
        ]);
        $this->p['empty'] = $make('BN-1', 'Milk Cream 35gm', null);
        $this->p['blank'] = $make('BN-2', 'Ghee Toast', '');
        $this->p['has'] = $make('BN-3', 'Sweet Toast- 16 gm', 'সুইট টোস্ট- ১৬ গ্রাম');
        $this->p['moved'] = $make('BN-4', 'Lexus Mini', null);

        $this->csv = tempnam(sys_get_temp_dir(), 'bn').'.csv';
        file_put_contents($this->csv, "\xEF\xBB\xBF".implode("\n", [
            'id,company,code,name_en,name_bn_new',
            $this->p['empty']->id.',TDEPOT,BN-1,"Milk Cream 35gm","মিল্ক ক্রিম 35gm"',
            $this->p['blank']->id.',TDEPOT,BN-2,"Ghee  Toast","ঘি টোস্ট"',
            $this->p['has']->id.',TDEPOT,BN-3,"Sweet Toast- 16 gm","সুইট টোস্ট- 16 gm"',
            $this->p['moved']->id.',TDEPOT,BN-4,"Lexus Box","লেক্সাস বক্স"',
            '999999,TDEPOT,NONE,"Nothing","কিছু না"',
        ])."\n");
    }

    public function test_without_apply_nothing_is_written_and_the_count_is_shown(): void
    {
        $this->artisan('abos:fill-bangla-names', ['csv' => $this->csv])
            ->expectsOutputToContain('বসবে: 2')
            ->assertSuccessful();

        $this->assertNull($this->p['empty']->fresh()->name_bn, '⛔ --apply ছাড়াই লেখা হয়েছে');
        $this->assertSame('', (string) $this->p['blank']->fresh()->name_bn);
    }

    public function test_apply_fills_only_the_empty_names_and_never_overwrites(): void
    {
        $this->artisan('abos:fill-bangla-names', ['csv' => $this->csv, '--apply' => true])
            ->expectsOutputToContain('বসানো হলো: 2')
            ->assertSuccessful();

        $this->assertSame('মিল্ক ক্রিম 35gm', $this->p['empty']->fresh()->name_bn);
        $this->assertSame('ঘি টোস্ট', $this->p['blank']->fresh()->name_bn, '⛔ বাড়তি ফাঁকায় ইংরেজি নাম মেলেনি');
        $this->assertSame('সুইট টোস্ট- ১৬ গ্রাম', $this->p['has']->fresh()->name_bn, '⛔ আগের বাংলা নাম বদলে গেছে');
        $this->assertNull($this->p['moved']->fresh()->name_bn, '⛔ ইংরেজি নাম বদলানো পণ্যে তালিকার নাম বসেছে');

        $this->assertTrue(AuditTrail::query()->withoutGlobalScopes()->where('auditable_type', $this->p['empty']->getMorphClass())
            ->where('auditable_id', $this->p['empty']->id)->where('action', AuditTrail::UPDATED)->exists(), '⛔ বসানোর নিরীক্ষা-সারি নেই');

        // ⓘ আবার চালালে কিছুই বসে না
        $this->artisan('abos:fill-bangla-names', ['csv' => $this->csv, '--apply' => true])
            ->expectsOutputToContain('বসানো হলো: 0')
            ->assertSuccessful();
    }
}
