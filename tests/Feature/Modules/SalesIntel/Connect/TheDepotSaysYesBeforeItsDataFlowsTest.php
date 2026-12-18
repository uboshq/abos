<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Brand;
use App\Modules\SalesIntel\Http\Controllers\Connect\ConsentController;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Notifications\DepotWithdrewMail;
use App\Modules\SalesIntel\Services\Connect\WithdrawalNews;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ ডিপোর সম্মতি আর অনুমতির সীমা — নমুনা v6-এর পর্দা ২৪ (মালিক, ৭ ডিসেম্বর ২০২৬; পরিকল্পনার গ-৩ আর গ-৪)।
 *
 * ⛔ যা পাহারা দেয়:
 * - পর্দা থেকে বানানো ডিস্ট্রিবিউটরের চাবি "অপেক্ষায়" জন্মায় — ডিপোর মালিক "হ্যাঁ" না দেওয়া পর্যন্ত পাঠানো-পড়া সব 403।
 * - সম্মতির লিংক খুললে কিছু বদলায় না; নাম, ফোন আর টিক ছাড়া "হ্যাঁ" বসে না; "হ্যাঁ"-র পরে চাবি চলে, কে-কবে লেখা থাকে।
 * - বন্ধ করলে চাবি থামে, আর বন্ধ = শেষ (আবার "হ্যাঁ" 409); নতুন লিংক বানালে পুরনোটা 404; অজানা টোকেন 404।
 * - কোম্পানির নিজের চাবি (ডিস্ট্রিবিউটর ছাড়া) সম্মতি ছাড়াই চলে — আগের মতো।
 * - সীমা: "কবে থেকে"-র আগের তারিখ 422, অনুমতির বাইরের ব্র্যান্ড 422, দিনের সীমা পেরোলে 429 — কিছুই ঢোকে না।
 */
final class TheDepotSaysYesBeforeItsDataFlowsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Distributor $rahman;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->rahman = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);

        $this->product = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
    }

    /**
     * পর্দা থেকে চাবি — যেভাবে কোম্পানির মানুষ বানান।
     *
     * @param  array<string, mixed>  $extra
     * @return array{0: ApiKey, 1: string, 2: ?string} চাবি, চাবির লেখা, সম্মতির লিংকের টোকেন
     */
    private function makeKey(array $extra = []): array
    {
        $this->post(route('sales_intel.connect.keys.store'), $extra + [
            'name' => 'Rahman ERP', 'kind' => 'api', 'distributor_id' => $this->rahman->id, 'scopes' => ['read', 'secondary'],
        ])->assertRedirect(route('sales_intel.connect.keys'))->assertSessionHas('si_new_token');

        $flash = session('si_new_token');
        $link = $flash['consent_link'] ?? null;

        return [ApiKey::query()->latest('id')->firstOrFail(), $flash['token'], $link === null ? null : basename(parse_url($link, PHP_URL_PATH))];
    }

    /** @param  array<string, mixed>  $extra */
    private function send(string $token, string $idem, array $extra = []): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $idem])
            ->postJson('/api/v1/sales-intel/ext/entries', $extra + [
                'kind' => 'secondary', 'entry_date' => now()->toDateString(), 'distributor' => 'D-0217',
                'lines' => [['product' => $this->product->code, 'qty' => 4]],
            ]);
    }

    private function yes(string $consent): TestResponse
    {
        return $this->post(route('sales_intel.consent.answer', ['token' => $consent]),
            ['answer' => 'yes', 'name' => 'আব্দুর রহমান', 'phone' => '01711-222333', 'agree' => '1']);
    }

    public function test_a_depot_key_does_nothing_until_the_depot_owner_says_yes(): void
    {
        [$key, $token, $consent] = $this->makeKey();
        $this->assertSame('pending', $key->consent);
        $this->assertNotNull($consent, '⛔ ডিস্ট্রিবিউটরের চাবিতে সম্মতির লিংক দেখানো হয়নি');
        $this->assertNotSame($consent, $key->consent_hash, '⛔ লিংকের টোকেন খোলা লেখায় রাখা হল');

        $this->send($token, 'r-000001')->assertStatus(403);
        $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson('/api/v1/sales-intel/ext/products')->assertStatus(403);
        $this->assertSame(0, Entry::query()->count());

        // ⓘ ডিপোর মালিক — এই কোম্পানিতে লগইন নেই
        auth()->logout();
        $this->get(route('sales_intel.consent.show', ['token' => $consent]))->assertOk()
            ->assertSee('রহমান ট্রেডার্স')->assertSee('Rahman ERP');
        $this->assertSame('pending', $key->fresh()->consent, '⛔ লিংক খুলতেই সম্মতি বসে গেল');

        $this->post(route('sales_intel.consent.answer', ['token' => $consent]), ['answer' => 'yes', 'name' => 'আব্দুর রহমান', 'phone' => '01711-222333'])
            ->assertSessionHasErrors('agree');
        $this->assertSame('pending', $key->fresh()->consent, '⛔ টিক ছাড়া "হ্যাঁ" বসে গেল');

        $this->yes($consent)->assertRedirect(route('sales_intel.consent.show', ['token' => $consent]));
        $key->refresh();
        $this->assertSame('granted', $key->consent);
        $this->assertSame('আব্দুর রহমান', $key->consent_name);
        $this->assertNotNull($key->consented_at);

        $this->send($token, 'r-000002')->assertStatus(201);
        $this->assertSame(1, Entry::query()->count());
    }

    public function test_stopping_ends_the_key_for_good_and_an_old_or_unknown_link_opens_nothing(): void
    {
        [$key, $token, $consent] = $this->makeKey();

        // নতুন লিংক বানালে পুরনোটা মরে
        $this->post(route('sales_intel.connect.keys.consent_link', $key->id))->assertRedirect();
        $fresh = basename(parse_url(session('si_new_token')['consent_link'], PHP_URL_PATH));
        $this->get(route('sales_intel.consent.show', ['token' => $consent]))->assertNotFound();
        $this->get(route('sales_intel.consent.show', ['token' => str_repeat('a', ApiKey::CONSENT_TOKEN_LENGTH)]))->assertNotFound();

        auth()->logout();
        $this->yes($fresh)->assertRedirect();
        $this->send($token, 'r-000101')->assertStatus(201);

        $this->post(route('sales_intel.consent.answer', ['token' => $fresh]), ['answer' => 'stop'])->assertRedirect();
        $this->assertSame('withdrawn', $key->fresh()->consent);
        $this->send($token, 'r-000102')->assertStatus(403);
        $this->yes($fresh)->assertStatus(409);
        $this->assertSame('withdrawn', $key->fresh()->consent, '⛔ বন্ধের পরে একই লিংকে আবার চালু হয়ে গেল');
        $this->assertSame(1, Entry::query()->count());
    }

    public function test_a_suspended_company_gets_no_new_yes_but_a_stop_still_works(): void
    {
        [$key, , $consent] = $this->makeKey();

        // ⛔ প্ল্যাটফর্মে স্থগিত — নতুন "হ্যাঁ" নয়, পাতা তবু খোলে (সম্মতি তুলে নেওয়ার পথ সবসময় খোলা)
        Company::query()->whereKey($key->company_id)->update(['platform_status' => 'suspended', 'is_active' => false]);
        auth()->logout();

        $this->get(route('sales_intel.consent.show', ['token' => $consent]))->assertOk();
        $this->yes($consent)->assertSessionHasErrors(['answer' => __('sales_intel::connect.consent.company_closed')]);
        $this->assertSame('pending', $key->fresh()->consent, '⛔ স্থগিত কোম্পানি নতুন "হ্যাঁ" পেয়ে গেল');

        $this->post(route('sales_intel.consent.answer', ['token' => $consent]), ['answer' => 'stop'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $key->fresh()->consent, '⛔ স্থগিত কোম্পানিতে সম্মতি তুলে নেওয়া গেল না');
    }

    public function test_the_companys_own_key_needs_no_depot_consent(): void
    {
        [$key, $token, $consent] = $this->makeKey(['distributor_id' => null, 'name' => 'Head office BI']);

        $this->assertSame('none', $key->consent);
        $this->assertNull($consent);
        $this->send($token, 'h-000001')->assertStatus(201);
    }

    public function test_the_limits_the_depot_agreed_to_hold(): void
    {
        $alpha = Brand::query()->create(['code' => 'BR-A', 'name_en' => 'Alpha']);
        $beta = Brand::query()->create(['code' => 'BR-B', 'name_en' => 'Beta']);
        $this->product->forceFill(['brand_id' => $alpha->id])->save();

        [$key, $token, $consent] = $this->makeKey([
            'data_from' => now()->subDays(3)->toDateString(), 'per_day' => 2, 'brand_ids' => [$beta->id],
        ]);
        $this->assertSame([$beta->id], $key->brand_ids);
        $this->yes($consent)->assertRedirect();

        // অনুমতির বাইরের ব্র্যান্ড
        $this->send($token, 'l-000001')->assertStatus(422)->assertJsonValidationErrors('lines.0.product');

        $key->forceFill(['brand_ids' => [$alpha->id, $beta->id]])->save();
        // "কবে থেকে"-র আগের তারিখ
        $this->send($token, 'l-000002', ['entry_date' => now()->subDays(4)->toDateString()])->assertStatus(422)->assertJsonValidationErrors('entry_date');
        $this->assertSame(0, Entry::query()->count());

        // দিনে ২ বার — ফেরানোগুলো গোনা হয় না
        $this->send($token, 'l-000003')->assertStatus(201);
        $this->send($token, 'l-000004')->assertStatus(201);
        $this->send($token, 'l-000005')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertSame(2, Entry::query()->count());
    }

    /** ⭐ কিছু বাদ দিয়ে হ্যাঁ (নমুনা v6-এর পর্দা ২৪, ১০ ডিসেম্বর ২০২৬) — কম দেওয়া যায়, বেশি কখনো নয় */
    public function test_the_depot_may_give_less_than_asked_but_never_more(): void
    {
        [$key, , $consent] = $this->makeKey();
        $answer = fn (array $extra) => $this->post(route('sales_intel.consent.answer', ['token' => $consent]),
            $extra + ['answer' => 'yes', 'name' => 'আব্দুর রহমান', 'phone' => '01711-222333', 'agree' => '1', 'pick' => '1']);

        $answer(['scopes' => ['read', 'secondary', 'primary']])->assertSessionHasErrors('scopes.2');
        $answer([])->assertSessionHasErrors('scopes');
        $this->assertSame('pending', $key->fresh()->consent, '⛔ চাওয়ার বাইরের জিনিস বা কিছুই না দিয়ে "হ্যাঁ" বসল');

        $answer(['scopes' => ['secondary']])->assertRedirect();
        $key->refresh();
        $this->assertSame('granted', $key->consent);
        $this->assertSame(['secondary'], $key->scopes, '⛔ ডিপো "read" বাদ দিলেও চাবিতে রয়ে গেল');
        $this->assertSame(['read', 'secondary'], $key->asked_scopes, '⛔ কোম্পানি কী চেয়েছিল তা হারাল');
    }

    public function test_the_given_list_keeps_the_asked_order_and_only_asked_names(): void
    {
        $asked = ['read', 'secondary', 'collection'];
        $this->assertSame(['read', 'collection'], ConsentController::given($asked, ['collection', 'read']));
        $this->assertSame(['secondary'], ConsentController::given($asked, ['secondary', 'primary', ['x'], null]));
        $this->assertSame([], ConsentController::given($asked, []));
        $this->assertSame($asked, ConsentController::given($asked, $asked));
    }

    public function test_a_full_yes_leaves_the_asked_list_empty(): void
    {
        [$key, , $consent] = $this->makeKey();
        $this->post(route('sales_intel.consent.answer', ['token' => $consent]),
            ['answer' => 'yes', 'name' => 'আব্দুর রহমান', 'phone' => '01711-222333', 'agree' => '1', 'pick' => '1', 'scopes' => ['read', 'secondary']])->assertRedirect();
        $key->refresh();
        $this->assertSame(['read', 'secondary'], $key->scopes);
        $this->assertNull($key->asked_scopes);
    }

    /** ⭐ বন্ধ করলে NSM খবর পান (নমুনা v6-এর পর্দা ২৪, ১০ ডিসেম্বর ২০২৬) */
    public function test_a_withdrawal_tells_the_key_maker_and_the_nsm_but_not_an_sr(): void
    {
        Notification::fake();
        $company = (int) CompanyContext::id();
        $person = function (string $email, string $position) use ($company): User {
            $user = User::factory()->create(['email' => $email, 'is_active' => true]);
            $user->companies()->attach($company, ['is_active' => true]);
            TeamMember::query()->create(['code' => strtoupper($position).'-'.$user->id, 'name' => $email, 'position' => $position, 'user_id' => $user->id]);

            return $user;
        };
        $nsm = $person('nsm@abos.test', 'nsm');
        $sr = $person('sr@abos.test', 'sr');
        $gone = $person('gone@abos.test', 'nsm');
        $gone->forceFill(['is_active' => false])->save();

        [$key, , $consent] = $this->makeKey();
        auth()->logout();
        $this->yes($consent)->assertRedirect();
        $this->post(route('sales_intel.consent.answer', ['token' => $consent]), ['answer' => 'stop'])->assertRedirect();

        $this->assertSame('withdrawn', $key->fresh()->consent);
        Notification::assertSentTo($this->owner, DepotWithdrewMail::class);
        Notification::assertSentTo($nsm, DepotWithdrewMail::class);
        Notification::assertNotSentTo($sr, DepotWithdrewMail::class);
        Notification::assertNotSentTo($gone, DepotWithdrewMail::class);
        Notification::assertCount(2);
        $this->assertSame([$this->owner->id, $nsm->id], app(WithdrawalNews::class)->recipients($key->fresh()), '⛔ একজন দুবার পেলেন, বা ভুল মানুষ পেলেন');
    }

    public function test_a_stranger_cannot_make_a_new_consent_link(): void
    {
        [$key] = $this->makeKey();
        $stranger = User::factory()->create(['is_active' => true, 'current_company_id' => CompanyContext::id()]);
        $stranger->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($stranger)->post(route('sales_intel.connect.keys.consent_link', $key->id))->assertForbidden();
    }
}
