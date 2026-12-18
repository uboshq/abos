<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\CompanyContext;
use App\Core\Support\TokenDoorKey;
use App\Http\Middleware\TokenDoor;
use App\Models\Branch;
use App\Models\Company;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ টোকেন-দরজার নিজের প্রমাণ ([[TokenDoor]], EveryRouteIsGuardedTest::DOORS_THAT_CHECK_THEIR_OWN_KEY, ১৯ ডিসেম্বর ২০২৬, CO-র "খ")।
 *
 * ⓘ একটা পরীক্ষার ধরন দিয়ে দরজার প্রতিটা ধাপ: আকার না মিললে, অচেনা টোকেনে, মেয়াদ-পেরোনো টোকেনে, কোম্পানি বন্ধ বা স্থগিত হলে,
 *   শাখা বন্ধ হলে, মডিউল না থাকলে — সব assertStatus(404); চালু টোকেনে দরজা পেরোয় আর প্রসঙ্গ টোকেনের কোম্পানির।
 *   মডিউলের প্রতিটা ধরনের নিজের মেয়াদ/বাতিল আলাদা টেস্টে (রুট-পরীক্ষা প্রতিটা ধরনের নাম খোঁজে)।
 */
final class ATokenDoorOpensOnlyForALiveTokenTest extends TestCase
{
    use RefreshDatabase;

    public static ?TokenDoorKey $live = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        self::$live = new TokenDoorKey((int) $company->id, (int) $company->defaultBranch()?->id, 'the-thing');
        CompanyContext::clear();

        Route::get('/__token-door/{token}', fn () => response((string) CompanyContext::id().'|'.request()->attributes->get('token_door')?->thing))
            ->middleware(TokenDoor::for(TestTokenDoor::class));
        Route::get('/__token-door-off/{token}', fn () => response('in'))
            ->middleware(TokenDoor::for(TestTokenDoorOfAMissingModule::class));
    }

    public function test_only_a_live_token_of_an_open_company_goes_through(): void
    {
        $this->get('/__token-door/'.str_repeat('a', 40))->assertOk()->assertSee(self::$live->companyId.'|the-thing');

        // ⛔ আকার না মিললে, অচেনা, মেয়াদ-পেরোনো
        $this->get('/__token-door/short')->assertStatus(404);
        $this->get('/__token-door/'.str_repeat('a', 39).'!')->assertStatus(404);
        $this->get('/__token-door/'.str_repeat('z', 40))->assertStatus(404);
        $this->get('/__token-door/'.str_repeat('e', 40))->assertStatus(404);

        // ⛔ শাখা বন্ধ
        Branch::query()->withoutGlobalScopes()->whereKey(self::$live->branchId)->update(['is_active' => false]);
        $this->get('/__token-door/'.str_repeat('a', 40))->assertStatus(404);
        Branch::query()->withoutGlobalScopes()->whereKey(self::$live->branchId)->update(['is_active' => true]);

        // ⛔ প্ল্যাটফর্মে স্থগিত, বন্ধ, আর কোম্পানি নিজে বন্ধ
        foreach ([['platform_status' => 'suspended'], ['platform_status' => 'closed'], ['is_active' => false]] as $change) {
            Company::query()->whereKey(self::$live->companyId)->update($change);
            $this->get('/__token-door/'.str_repeat('a', 40))->assertStatus(404);
            Company::query()->whereKey(self::$live->companyId)->update(['platform_status' => 'active', 'is_active' => true]);
        }

        $this->get('/__token-door/'.str_repeat('a', 40))->assertOk();
    }

    public function test_a_door_of_a_module_that_is_not_there_stays_shut(): void
    {
        $this->get('/__token-door-off/'.str_repeat('a', 40))->assertStatus(404);
    }
}

/** ⓘ পরীক্ষার ধরন: 'a'×40 চালু, 'e'×40 মেয়াদ-পেরোনো (null), বাকি অচেনা (null) */
class TestTokenDoor implements OpensByToken
{
    public function module(): string
    {
        return 'sales';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'test door';
    }

    public function open(string $token): ?TokenDoorKey
    {
        return $token === str_repeat('a', 40) ? ATokenDoorOpensOnlyForALiveTokenTest::$live : null;
    }
}

class TestTokenDoorOfAMissingModule extends TestTokenDoor
{
    public function module(): string
    {
        return 'no_such_module';
    }
}
