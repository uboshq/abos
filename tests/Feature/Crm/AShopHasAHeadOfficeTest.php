<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\AccountTree;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * ⭐ CRM বাড়তি অংশ — অ্যাকাউন্টের ধাপক্রম (১৭ ডিসেম্বর ২০২৬): এক ওপর, চক্র নয়, ⛔ একই শাখার ভেতরেই, টাকার যোগ নেই।
 */
final class AShopHasAHeadOfficeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tree_stays_inside_one_branch_and_never_circles(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branchId = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $branchId);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        [$head, $shop, $kiosk, $far] = Customer::acrossDealers()->where('company_id', $company->id)->orderBy('id')->take(4)->get()->all();
        foreach ([$head, $shop, $kiosk] as $c) {
            $c->forceFill(['branch_id' => $branchId])->saveQuietly();
        }
        $other = DB::table('branches')->insertGetId(['company_id' => $company->id, 'code' => 'BR-T', 'name_en' => 'Other', 'created_at' => now(), 'updated_at' => now()]);
        $far->forceFill(['branch_id' => $other])->saveQuietly();

        $tree = app(AccountTree::class);
        $tree->setParent($shop, $head);
        $tree->setParent($kiosk, $shop);
        $this->assertSame([(int) $shop->id, (int) $head->id], $tree->ancestors($kiosk));
        $this->assertSame([(int) $shop->id, (int) $kiosk->id], $tree->descendants($head));

        foreach ([[$head, $kiosk, 'circle'], [$shop, $shop, 'itself'], [$far, $head, 'another branch']] as [$child, $parent, $why]) {
            try {
                $tree->setParent($child, $parent);
                $this->fail("{$why} was allowed");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $tree->setParent($kiosk, $head);
        $this->assertSame([(int) $head->id], $tree->ancestors($kiosk), 'one head office — moved, not added');
        $tree->setParent($kiosk, null);
        $this->assertSame([], $tree->ancestors($kiosk));
    }
}
