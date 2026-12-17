<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Service\Models\Booking;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ৫৭: কাউন্টারের QR স্ক্যান করে গ্রাহক নিজে জমার ফর্ম ভরেন।
 *
 * ⓘ যা ধরে: সেটিং বন্ধে পাতা নেই; অচেনা শাখায় পাতা নেই; ভরা ফর্ম সেই শাখার আজকের "দোকানে আছেন" খসড়া হয়, দোকান
 *   সাথে সাথে খবর পায়; কাউন্টারের তালিকায় সবার ওপরে আর QR দেখা যায়; "নিন" চাপলে ভরা জমার ফর্ম।
 */
final class TheCustomerFillsTheFormAtTheCounterTest extends TestCase
{
    use RefreshDatabase;

    private string $code;

    private string $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->code = strtolower((string) $company->code);
        $this->branch = strtolower((string) $company->defaultBranch()?->code);
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.booking.enabled', true);
        $settings->set('service.sms.on_intake', false);
    }

    public function test_the_page_is_closed_until_the_shop_turns_it_on(): void
    {
        $this->get(route('service.book.here', ['company' => $this->code, 'branch' => $this->branch]))->assertNotFound();

        app(SettingsService::class)->set('service.self_intake', true);
        $this->get(route('service.book.here', ['company' => $this->code, 'branch' => $this->branch]))->assertOk()
            ->assertSee(__('service::field.self_intake_title'))->assertDontSee('name="preferred_slot"', false);
        $this->get(route('service.book.here', ['company' => $this->code, 'branch' => 'no-such-branch']))->assertNotFound();
    }

    /** ⓘ abos-64-এর রিভিউ — দ্বিতীয় শাখার QR সেই শাখায় খসড়া বসায়; বন্ধ শাখা বা অনলাইন অনুরোধ বন্ধে পাতা নেই */
    public function test_each_branch_has_its_own_qr_and_a_closed_one_has_none(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.self_intake', true);
        $main = \App\Models\Branch::query()->findOrFail(CompanyContext::branchId());
        $second = $main->replicate();
        $second->forceFill(['code' => 'QRB2', 'is_default' => false, 'public_id' => (string) \Illuminate\Support\Str::uuid()])->save(); // ⓘ sv22: replicate-এ public_id-ও আসে

        $this->post(route('service.book.here.store', ['company' => $this->code, 'branch' => 'qrb2']), [
            'name' => 'Second Shop', 'phone' => '01711000007', 'problem' => 'charging port',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame((int) $second->id, (int) Booking::query()->where('phone', \App\Core\Services\PartyMessages::phone('01711000007'))->value('branch_id'), '⛔ দ্বিতীয় শাখার QR-এর খসড়া অন্য শাখায় গেল।');

        $second->forceFill(['is_active' => false])->save();
        $this->get(route('service.book.here', ['company' => $this->code, 'branch' => 'qrb2']))->assertNotFound();

        $settings->set('service.booking.enabled', false);
        $this->get(route('service.book.here', ['company' => $this->code, 'branch' => $this->branch]))->assertNotFound();
    }

    public function test_a_filled_form_waits_at_the_top_of_the_counter_list(): void
    {
        app(SettingsService::class)->set('service.self_intake', true);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $older = Booking::query()->create(['branch_id' => CompanyContext::branchId(), 'name' => 'Online Karim', 'phone' => '01711000009',
            'problem' => 'battery', 'state' => Booking::NEW, 'manage_token' => str_repeat('b', 40)]);

        $this->post(route('service.book.here.store', ['company' => $this->code, 'branch' => $this->branch]), [
            'name' => 'Walk Rahim', 'phone' => '01711000008', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen broken',
            'preferred_on' => now()->addDays(9)->toDateString(), 'home_visit' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $walk = Booking::query()->where('phone', \App\Core\Services\PartyMessages::phone('01711000008'))->firstOrFail();
        $this->assertTrue($walk->walk_in);
        $this->assertSame(now()->toDateString(), $walk->preferred_on->toDateString(), '⛔ দোকানে দাঁড়ানো গ্রাহকের দিন আজ নয়।');
        $this->assertFalse($walk->home_visit, '⛔ QR-এর ফর্মে বাড়িতে যাওয়ার অনুরোধ ঢুকে গেল।');
        $this->assertSame((int) CompanyContext::branchId(), (int) $walk->branch_id);
        $this->assertTrue(Notification::query()->where('user_id', $owner->id)->where('type', 'service.booking')->where('priority', 'high')->exists(),
            '⛔ দোকান জানল না যে গ্রাহক কাউন্টারে দাঁড়িয়ে।');

        $this->actingAs($owner);
        $this->get(route('service.booking.index'))->assertOk()
            ->assertSeeInOrder(['Walk Rahim', 'Online Karim'])
            ->assertSee(__('service::field.walk_in'))
            ->assertSee('data-self-intake', false);
        $this->post(route('service.booking.accept', ['booking' => $walk->id]))->assertRedirect();
        $this->assertNotNull($older->fresh());
    }
}
