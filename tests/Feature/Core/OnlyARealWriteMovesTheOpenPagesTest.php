<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\LiveStamp;
use App\Http\Middleware\NudgePhonesAfterWrite;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⛔ মালিক, ২ জানুয়ারি ২০২৭ (Adi + Managio, live): কাউন্টারে পণ্য তুলতে বা টাকা নিতে গেলেই পাতা নিজে নতুন হয়ে লেখা মুছে যাচ্ছিল।
 *
 * "আছি", নমুনা-হিসাব, জমার আগের সারাংশ আর ক্রেতার পর্দার ডাক কিছু লেখে না, কিন্তু "নতুন তথ্য" বলে গোনা হত
 * ([[NudgePhonesAfterWrite::WRITES_NOTHING]])।
 */
final class OnlyARealWriteMovesTheOpenPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_saying_i_am_here_is_not_news_and_a_real_write_is(): void
    {
        $company = Company::create(['code' => 'ST', 'name_en' => 'Still Co']);
        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $company->id]);
        $user->companies()->attach($company->id, ['is_active' => true]);
        $stamps = app(LiveStamp::class);

        $this->actingAs($user->fresh())->post(route('idle.alive'))->assertNoContent();
        $this->assertSame(0, $stamps->read($company->id), '⛔ কেবল "আছি" বলাতেই সবার পাতা নতুন হচ্ছে।');

        $this->post(route('notifications.read-all'))->assertRedirect();
        $this->assertGreaterThan(0, $stamps->read($company->id), '⛔ আসল লেখার খবর আর পৌঁছায় না।');
    }

    /** কাউন্টার আর রসিদ থেকে নিজে নিজে যাওয়া প্রতিটা ডাক তালিকায় আছে; মরা ধাঁচও নেই */
    public function test_the_quiet_list_names_the_calls_a_page_makes_by_itself(): void
    {
        foreach (['idle.alive', 'pos.display.push', 'accounts.voucher.simulate', 'sales.pos.timing', 'sales.pos.seller_check', 'sales.direct.overview'] as $name) {
            $this->assertTrue(Route::has($name), $name.' — এই নামে রুট নেই।');
            $this->assertTrue(Str::is(NudgePhonesAfterWrite::WRITES_NOTHING, $name), $name);
        }

        foreach (['sales.pos.checkout', 'sales.direct.store'] as $name) {
            $this->assertTrue(Route::has($name), $name);
            $this->assertFalse(Str::is(NudgePhonesAfterWrite::WRITES_NOTHING, $name), $name);
        }

        $names = collect(Route::getRoutes()->getRoutes())->reject(fn ($r) => $r->methods() === ['GET', 'HEAD'])->map->getName()->filter();
        foreach (NudgePhonesAfterWrite::WRITES_NOTHING as $pattern) {
            $this->assertTrue($names->contains(fn ($n) => Str::is($pattern, $n)), $pattern.' — এই ধাঁচে কোনো রুট নেই।');
        }
    }
}
