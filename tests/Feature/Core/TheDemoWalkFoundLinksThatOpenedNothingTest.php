<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\Ownership;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Models\SalesInvoice;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ মালিকের নির্দেশে mgo ডেমোর A–Z হাঁটা, ২৩ ডিসেম্বর ২০২৬ — ৪টা কোম্পানির ৪,৩২১ পাতায় ৫০০ শূন্য, কিন্তু চারটা জায়গায় পর্দার
 *   লিংক চাপলে কেবল ৪০৪: যা খোলে না তা দেখানো ফাঁক। প্রতিটার দুই দিক — যেখানে থাকার কথা আছে, যেখানে নয় সেখানে নেই।
 */
final class TheDemoWalkFoundLinksThatOpenedNothingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    /** ১ · "মাল কীভাবে যাবে" কেবল চালানের বিলে — চালান ছাড়া বিলে (কাউন্টারের বিল) ঠিকানাটা ৪০৪ দিত */
    public function test_the_transport_row_shows_only_on_a_bill_that_has_a_challan(): void
    {
        $bill = new SalesInvoice;
        $bill->forceFill(['id' => 987654, 'company_id' => $this->company->id, 'status' => DocumentStatus::DRAFT, 'trx_date' => now()->toDateString(), 'document_no' => 'INV-T-1']);
        $bill->exists = true;
        $transport = route('sales.invoice.transport', 987654);

        $bill->setAttribute('has_challan', false);
        $this->assertStringNotContainsString($transport, view('sales::invoice.partials.row-menu', ['invoice' => $bill])->render(),
            '⛔ চালান ছাড়া বিলে "মাল কীভাবে যাবে" — চাপলে ৪০৪।');

        $bill->setAttribute('has_challan', true);
        $this->assertStringContainsString($transport, view('sales::invoice.partials.row-menu', ['invoice' => $bill])->render());
    }

    /** ২ · অনলাইন মেরামত-অনুরোধ বন্ধ থাকলে বাইরের পাতাই নেই — তখন লিংক নয়, "চালু করুন" */
    public function test_the_booking_link_shows_only_while_online_requests_are_on(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $link = route('service.book.form', ['company' => strtolower((string) $this->company->code)]);

        $settings->set('service.booking.enabled', false);
        $this->get(route('service.booking.index'))->assertOk()->assertSee('data-booking-off', false)->assertDontSee($link, false);
        $this->get($link)->assertNotFound();

        $settings->set('service.booking.enabled', true);
        $this->get(route('service.booking.index'))->assertOk()->assertSee($link, false)->assertDontSee('data-booking-off', false);
        $this->get($link)->assertOk();
    }

    /** ৩ · হেডারে "সব শাখা" থাকলে অপেক্ষার পর্দা খোলে না — আগে কারণ ছাড়া ৪০৪, এখন কাজের তালিকায় ফিরে কারণ */
    public function test_the_queue_screen_asks_for_one_branch_instead_of_a_bare_404(): void
    {
        app(SettingsService::class)->set('service.enabled', true);
        // ⓘ ডেমোর মালিকের মতো: "সব শাখা", চলতি শাখা খালি — প্রসঙ্গের শাখাও তখন খালি ([[ResolveCompanyContext]])
        $this->owner->forceFill(['view_all_branches' => true, 'current_branch_id' => null])->save();

        $this->actingAs($this->owner->fresh())->get(route('service.queue.screen'))
            ->assertRedirect(route('service.job.index'))
            ->assertSessionHasErrors(['branch' => __('service::message.queue_pick_branch')]);
    }

    /** ৪ · মালিকের তালিকায় নিজের অন্য কোম্পানির মানুষ — নাম আছে, সম্পাদনার লিংক নয় (চলতি কোম্পানিতে চাপলে ৪০৪ পেত) */
    public function test_a_person_of_another_own_company_is_listed_but_not_linked_to_an_edit_that_404s(): void
    {
        $other = Company::query()->where('code', 'FMART')->firstOrFail();
        $there = User::factory()->create(['name' => 'Only In Fmart', 'is_active' => true]);
        $there->companies()->attach($other->id, ['is_active' => true]);

        $page = $this->get(route('system_admin.user.index'))->assertOk();
        $page->assertSee('Only In Fmart')->assertSee('data-user-elsewhere', false)
            ->assertDontSee('href="'.route('system_admin.user.edit', $there).'"', false);

        // ⓘ চলতি কোম্পানির মানুষের লিংক আগের মতোই
        $here = User::factory()->create(['name' => 'Here In Tdepot', 'is_active' => true]);
        $here->companies()->attach($this->company->id, ['is_active' => true]);
        $this->get(route('system_admin.user.index'))->assertOk()->assertSee('href="'.route('system_admin.user.edit', $here).'"', false);
    }

    /** ৫ · এক শাখার পাতা (সেলুনের "আজ"/"লাইন") "সব শাখা"-তে — শুধু ৪০৪ নয়, কারণসহ পাতা; এক শাখা বাছলে খোলে */
    public function test_a_one_branch_page_explains_itself_when_all_branches_are_picked(): void
    {
        app(SettingsService::class)->set('beauty.enabled', true);
        // ⓘ ডেমোর মালিকের মতো: "সব শাখা", চলতি শাখা খালি — প্রসঙ্গের শাখাও তখন খালি ([[ResolveCompanyContext]])
        $this->owner->forceFill(['view_all_branches' => true, 'current_branch_id' => null])->save();

        $this->actingAs($this->owner->fresh())->get(route('beauty.queue.index'))
            ->assertStatus(409)->assertSee(__('core.one_branch_page.title'));

        $this->owner->forceFill(['view_all_branches' => false, 'current_branch_id' => $this->company->defaultBranch()?->id])->save();
        $this->actingAs($this->owner->fresh())->get(route('beauty.queue.index'))->assertOk();
    }

    /** ৬ · রিপোর্টের কাগজ-লিংক বন্ধ পর্দায় নয় — [[x-ui.drill]] মেনুর একই প্রশ্ন করে */
    public function test_a_report_link_to_a_switched_off_screen_stays_plain_text(): void
    {
        $refuses = app(RefuseSwitchedOffScreens::class);
        $drill = file_get_contents(resource_path('views/components/ui/drill.blade.php'));
        $this->assertStringContainsString('RefuseSwitchedOffScreens::class)->refuses(', (string) $drill, '⛔ ড্রিল-লিংক বন্ধ পর্দা দেখে না।');
        $this->assertIsBool($refuses->refuses('sales.invoice.index'));
    }

    /** ৭ · অনলাইন অর্ডারের "ছাপুন" কেবল উপহারের অর্ডারে — ছাপার কাগজটাই উপহারের রসিদ */
    public function test_the_order_print_item_is_only_on_a_gift_order(): void
    {
        $view = file_get_contents(app_path('Modules/Commerce/Resources/views/order/show.blade.php'));
        $this->assertMatchesRegularExpression('/\$order->is_gift \? \[\x27label\x27 => __\(\x27core\.row_menu\.print\x27\)/', (string) $view,
            '⛔ উপহার নয় এমন অর্ডারেও "ছাপুন" — উপহারের রসিদ ৪০৪ দিত।');
    }

    /** ৮ · "মালিকানা হস্তান্তর" মেনুতে কেবল মালিকের — business_admin সব চাবি পেলেও নয় */
    public function test_the_ownership_row_shows_only_to_the_owner(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->companies()->attach($this->company->id, ['is_active' => true]);
        CompanyContext::forCompany($this->company->id, fn () => $admin->assignRole(Role::findOrCreate(PermissionSyncer::ADMIN_ROLE, 'web')));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($admin->fresh());

        $this->assertFalse(Ownership::viewerOwnsThisCompany(), '⛔ মালিক নন, অথচ "মালিকানা হস্তান্তর" দেখবেন।');
        $this->get(route('system_admin.ownership.show'))->assertForbidden();
    }
}
