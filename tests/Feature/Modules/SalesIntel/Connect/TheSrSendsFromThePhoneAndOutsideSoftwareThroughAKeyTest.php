<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use App\Core\Services\PhoneModules;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Api\AuthController;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\Connect\ApiCall;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TeamMember;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ সেলস ইন্টেলিজেন্সের দুই দরজা — নমুনা v4-এর পর্দা ১৯ (বাইরের API) আর ২২ (ফোনে SR), মালিক ৫ ডিসেম্বর ২০২৬।
 *
 * ⛔ যা পাহারা দেয়:
 * - ফোন: SR নিজের এন্ট্রিই দেখে; প্রাইমারি ফোনে নয়; `Idempotency-Key` ছাড়া লেখা নয়, একই key দুবার = এন্ট্রি একটা;
 *   টাকা সার্ভারে (পরিমাণ × পণ্যের দর) — পাঠানো টাকা নয়; ফোনে মডিউল বন্ধ থাকলে ৪০৩।
 * - বাইরের API: অচেনা বা বাতিল চাবি ৪০১; চাবির অধিকার নেই ৪০৩; ডিস্ট্রিবিউটরের চাবি অন্যের তথ্য পাঠাতে পারে না;
 *   পণ্য কোডে চেনা; এসেই "জমা" (নিজে পাশ নয়); উৎস চাবির ধরন থেকে; প্রতিটা ডাকের সারি থাকে।
 */
final class TheSrSendsFromThePhoneAndOutsideSoftwareThroughAKeyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private User $srUser;

    private TeamMember $sr;

    private Distributor $rahman;

    private Distributor $madina;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        app(SettingsService::class)->set(PhoneModules::key('sales_intel'), true);

        $division = GeoUnit::query()->create(['level' => 'division', 'code' => 'DHK', 'name_bn' => 'ঢাকা']);
        $region = GeoUnit::query()->create(['parent_id' => $division->id, 'level' => 'region', 'code' => 'DHK-N', 'name_bn' => 'ঢাকা উত্তর']);
        $area = GeoUnit::query()->create(['parent_id' => $region->id, 'level' => 'area', 'code' => 'MIR', 'name_bn' => 'মিরপুর']);
        $territory = GeoUnit::query()->create(['parent_id' => $area->id, 'level' => 'territory', 'code' => 'MIR-2', 'name_bn' => 'মিরপুর-২']);
        $this->rahman = Distributor::query()->create(['code' => 'D-0217', 'name' => 'রহমান ট্রেডার্স', 'territory_id' => $territory->id]);
        $this->madina = Distributor::query()->create(['code' => 'D-0301', 'name' => 'মদিনা এন্টারপ্রাইজ', 'territory_id' => $territory->id]);

        $this->srUser = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $this->srUser->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, fn () => $this->srUser->givePermissionTo(Permission::findOrCreate('sales_intel.entry.create', 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->sr = TeamMember::query()->create(['user_id' => $this->srUser->id, 'code' => 'SR-0142', 'name' => 'রফিকুল ইসলাম', 'position' => 'sr']);

        $this->product = Product::query()->whereNotNull('code')->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();
    }

    // ───────────── ফোন (পর্দা ২২) ─────────────

    private function asSr(?User $who = null): void
    {
        Sanctum::actingAs(($who ?? $this->srUser)->fresh(), [AuthController::APP]);
    }

    /** @return array<string, mixed> */
    private function sale(array $extra = []): array
    {
        return $extra + ['kind' => 'secondary', 'mode' => 'product', 'entry_date' => now()->toDateString(), 'distributor_id' => $this->rahman->id,
            'lines' => [['product_id' => $this->product->id, 'qty' => 24, 'qty_returned' => 2]]];
    }

    public function test_the_phone_opens_with_what_the_sr_may_write(): void
    {
        $this->asSr();

        $data = $this->getJson('/api/v1/sales-intel/setup')->assertOk()->json('data');

        $this->assertSame('SR-0142', $data['me']['code']);
        $this->assertSame(['secondary', 'delivery', 'return', 'collection'], array_keys($data['kinds']), '⛔ প্রাইমারি ফোনে দেখানো হল');
        $this->assertContains('D-0217', array_column($data['distributors'], 'code'));
        $this->assertContains($this->product->code, array_column($data['products'], 'code'));
    }

    public function test_a_resend_from_the_phone_makes_one_entry_and_the_server_counts_the_money(): void
    {
        $this->asSr();
        // ⛔ পাঠানো টাকা মানা হয় না — পরিমাণ × পণ্যের দর
        $body = $this->sale(['gross' => '1', 'lines' => [['product_id' => $this->product->id, 'qty' => 24, 'qty_returned' => 2]]]);

        $first = $this->withHeader('Idempotency-Key', 'si-phone-0001')->postJson('/api/v1/sales-intel/entries', $body)->assertCreated()->json('data');
        $again = $this->withHeader('Idempotency-Key', 'si-phone-0001')->postJson('/api/v1/sales-intel/entries', $body)->assertCreated()->json('data');

        $this->assertSame($first['id'], $again['id']);
        $this->assertSame(1, Entry::query()->count(), '⛔ নেট ফিরে আসায় একই এন্ট্রি দুবার বসল');

        $entry = Entry::query()->firstOrFail();
        $rate = (string) $this->product->sale_price;
        $this->assertSame(0, bccomp(bcmul('22', $rate, 4), (string) $entry->net_amount, 4), '⛔ টাকা সার্ভারে হিসাব হয়নি');
        $this->assertSame('sr', $entry->source);
        $this->assertSame($this->sr->id, (int) $entry->sr_member_id, 'SR না বললে ফোনের মানুষটাই SR');
        $this->assertSame('draft', $entry->status);
    }

    public function test_the_phone_must_send_a_write_key(): void
    {
        $this->asSr();

        $this->postJson('/api/v1/sales-intel/entries', $this->sale())->assertStatus(428);
        $this->assertSame(0, Entry::query()->count());
    }

    public function test_primary_is_not_written_from_the_phone(): void
    {
        $this->asSr();

        $this->withHeader('Idempotency-Key', 'si-phone-0002')->postJson('/api/v1/sales-intel/entries', $this->sale(['kind' => 'primary']))->assertStatus(422);
        $this->assertSame(0, Entry::query()->count());
    }

    public function test_the_sr_sees_and_sends_only_their_own_entry(): void
    {
        $this->asSr();
        $id = $this->withHeader('Idempotency-Key', 'si-phone-0003')->postJson('/api/v1/sales-intel/entries', $this->sale())->assertCreated()->json('data.id');

        $other = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $other->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, fn () => $other->givePermissionTo('sales_intel.entry.create'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->asSr($other);

        $this->getJson("/api/v1/sales-intel/entries/{$id}")->assertNotFound();
        $this->withHeader('Idempotency-Key', 'si-phone-0004')->postJson("/api/v1/sales-intel/entries/{$id}/submit")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/sales-intel/entries')->assertOk()->json('data'));

        $this->asSr();
        $this->getJson("/api/v1/sales-intel/entries/{$id}")->assertOk()->assertJsonPath('data.lines.0.qty', '24.000');
        $this->withHeader('Idempotency-Key', 'si-phone-0005')->postJson("/api/v1/sales-intel/entries/{$id}/submit")
            ->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.editable', false);
    }

    public function test_the_phone_door_is_shut_when_the_company_turns_the_module_off(): void
    {
        app(SettingsService::class)->set(PhoneModules::key('sales_intel'), false);
        $this->asSr();

        $this->getJson('/api/v1/sales-intel/setup')->assertForbidden()->assertJsonPath('reason', PhoneModules::REASON);
    }

    public function test_an_entry_kept_on_the_phone_without_network_lands_once(): void
    {
        $change = fn (string $id, string $kind = 'secondary') => [
            'changeId' => $id, 'entityType' => 'SalesIntelEntry', 'entityId' => null, 'operation' => 'CREATE', 'clientVersion' => 1,
            'payloadJson' => json_encode($this->sale(['kind' => $kind, 'submit' => true])),
        ];
        $sync = app(\App\Core\Engines\Sync\SyncService::class);

        $first = $sync->push($this->srUser, 'phone-sr', 'sales_intel', [$change('local-1764900000000000-0')]);
        $again = $sync->push($this->srUser, 'phone-sr', 'sales_intel', [$change('local-1764900000000000-0')]);

        $this->assertSame(\App\Models\SyncChange::APPLIED, $first[0]['status']);
        $this->assertSame(\App\Models\SyncChange::DUPLICATE, $again[0]['status']);
        $this->assertSame(1, Entry::query()->count(), '⛔ নেট ফিরে আসায় জমা থাকা এন্ট্রি দুবার বসল');
        $entry = Entry::query()->firstOrFail();
        $this->assertSame($first[0]['entityId'], $entry->public_id);
        $this->assertSame('submitted', $entry->status);
        $this->assertSame($this->sr->id, (int) $entry->sr_member_id);

        $primary = $sync->push($this->srUser, 'phone-sr', 'sales_intel', [$change('local-1764900000000001-0', 'primary')]);
        $this->assertSame(\App\Models\SyncChange::REJECTED, $primary[0]['status'], 'প্রাইমারি ফোন থেকে বসে গেল');
        $this->assertSame(1, Entry::query()->count());
    }

    // ───────────── বাইরের সফটওয়্যার (পর্দা ১৯) ─────────────

    /** @param  list<string>  $scopes */
    private function key(array $scopes, ?Distributor $only = null, string $kind = 'api'): array
    {
        return ApiKey::issue(['name' => 'Rahman Tally', 'kind' => $kind, 'distributor_id' => $only?->id, 'scopes' => $scopes], $this->owner->id);
    }

    /** @return array<string, mixed> */
    private function outside(string $distributor = 'D-0217'): array
    {
        return ['kind' => 'secondary', 'entry_date' => now()->toDateString(), 'distributor' => $distributor,
            'lines' => [['product' => $this->product->code, 'qty' => 10, 'rate' => '999999']]];
    }

    private function send(string $token, array $body, string $idem = 'si-ext-00001'): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token, 'Idempotency-Key' => $idem])->postJson('/api/v1/sales-intel/ext/entries', $body);
    }

    public function test_an_unknown_or_revoked_key_is_turned_away(): void
    {
        $this->withHeader('Authorization', 'Bearer abos_si_nothing-like-this')->getJson('/api/v1/sales-intel/ext/products')->assertUnauthorized();
        $this->getJson('/api/v1/sales-intel/ext/products')->assertUnauthorized();

        [$key, $token] = $this->key(['read']);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/sales-intel/ext/products')->assertOk();

        $key->forceFill(['revoked_at' => now(), 'revoked_by' => $this->owner->id])->save();
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/sales-intel/ext/products')->assertUnauthorized();
    }

    public function test_a_key_does_only_what_it_was_given(): void
    {
        [, $token] = $this->key(['read']);

        $this->send($token, $this->outside())->assertForbidden();
        $this->assertSame(0, Entry::query()->count());
    }

    public function test_a_distributors_key_sends_only_its_own_and_the_entry_waits_for_a_person(): void
    {
        [$key, $token] = $this->key(['read', 'secondary'], $this->rahman);

        $this->send($token, $this->outside('D-0301'))->assertStatus(422);
        $this->assertSame(0, Entry::query()->count(), '⛔ রহমানের চাবি মদিনার বিক্রি পাঠাল');
        $this->assertSame(['D-0217'], array_column($this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/sales-intel/ext/distributors')->json('data'), 'code'));

        $sent = $this->send($token, $this->outside(), 'si-ext-00002')->assertCreated()->json('data');
        $this->send($token, $this->outside(), 'si-ext-00002')->assertCreated();
        $this->assertSame(1, Entry::query()->count(), '⛔ একই পাঠানো দুবার বসল');

        $entry = Entry::query()->firstOrFail();
        $this->assertSame($sent['id'], $entry->public_id);
        $this->assertSame('submitted', $entry->status, 'এসেই জমা — নিজে পাশ নয়');
        $this->assertSame('distributor', $entry->source);
        $this->assertSame($this->rahman->id, (int) $entry->distributor_id);
        $this->assertSame((int) $this->product->id, (int) $entry->lines()->value('product_id'), 'পণ্য কোডে চেনা');

        $this->assertTrue(ApiCall::query()->where('api_key_id', $key->id)->where('status', 422)->whereNotNull('error')->exists(), 'ফেরানো ডাকের কারণ লেখা নেই');
        $this->assertTrue(ApiCall::query()->where('api_key_id', $key->id)->where('status', 201)->where('entry_id', $entry->id)->exists(), 'বসা ডাকের সারি নেই');
        $this->assertNotNull($key->fresh()->last_used_at);
    }

    public function test_the_source_comes_from_the_kind_of_key(): void
    {
        [, $office] = $this->key(['secondary']);
        [, $abos] = $this->key(['secondary'], $this->madina, 'abos');

        $this->send($office, $this->outside(), 'si-ext-00003')->assertCreated();
        $this->send($abos, $this->outside('D-0301'), 'si-ext-00003')->assertCreated();

        $this->assertSame('office', Entry::query()->where('distributor_id', $this->rahman->id)->value('source'));
        $this->assertSame('abos', Entry::query()->where('distributor_id', $this->madina->id)->value('source'), 'দুই চাবির একই Idempotency-Key মিশে গেল');
    }
}
