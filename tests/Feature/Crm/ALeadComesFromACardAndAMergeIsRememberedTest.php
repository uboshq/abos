<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\LeadMerge;
use App\Modules\Crm\Services\CardReader;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৯ — ভিজিটিং কার্ড থেকে লিড, আর একত্র করার ইতিহাস ([[CardReader]], [[CardScanController]], [[LeadDuplicates]])।
 *
 * ⓘ যা ধরে: কার্ডের লেখা থেকে প্রতিষ্ঠান, মানুষ, ফোন, মেইল, ঠিকানা — বাংলা অঙ্কেও; একই ফোনের লিড থাকলে টিক ছাড়া নতুন হয় না;
 *   টিক দিলে লিড হয় "ভিজিটিং কার্ড" উৎসে, ছবি সঙ্গে থাকে আর কেবল দেখার মানুষই খোলেন; চাবি ছাড়া পাতা ৪০৩;
 *   দুই লিড এক করলে খাতায় থাকে আগে কী ছিল, কোন ঘর এল, কয়টা কী সরল — দুই লিডের পাতাতেই দেখা যায়।
 */
final class ALeadComesFromACardAndAMergeIsRememberedTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        Permission::findOrCreate('crm.card.scan', 'web');
        $this->owner->givePermissionTo('crm.card.scan');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());
    }

    private function lead(string $name, string $phone, ?string $email = null): Lead
    {
        return app(LeadService::class)->create(['name' => $name, 'phone' => $phone, 'email' => $email, 'source' => 'other', 'status' => Lead::NEW, 'owner_user_id' => $this->owner->id], $this->owner);
    }

    public function test_the_rules_find_each_field_with_its_reason(): void
    {
        $read = app(CardReader::class)->read("Rahim Uddin\nSales Manager\nBengal Electronics Ltd.\nHouse 12, Road 5, Dhanmondi, Dhaka 1205\nMobile: +880 1711-234567\nrahim@bengal.com.bd\nwww.bengal.com.bd");
        $this->assertSame('Bengal Electronics Ltd.', $read['fields']['name']);
        $this->assertSame('Rahim Uddin', $read['fields']['contact_person']);
        $this->assertSame('01711234567', $read['fields']['phone']);
        $this->assertSame('rahim@bengal.com.bd', $read['fields']['email']);
        $this->assertStringContainsString('Road 5', $read['fields']['address']);
        $this->assertStringContainsString('Sales Manager', $read['fields']['notes']);
        $this->assertSame('company_word', $read['why']['name']);

        $bn = app(CardReader::class)->read("করিম ট্রেডার্স\nআব্দুল করিম\n০১৮১২৩৪৫৬৭৮\nনিউ মার্কেট, ঢাকা");
        $this->assertSame('করিম ট্রেডার্স', $bn['fields']['name']);
        $this->assertSame('01812345678', $bn['fields']['phone']);
    }

    public function test_a_twin_stops_the_new_lead_until_ticked_and_the_card_stays_with_it(): void
    {
        $old = $this->lead('Bengal Electronics', '01711-234567');

        $this->postJson(route('crm.card.read'), ['text' => "Bengal Electronics Ltd.\nRahim Uddin\n01711234567"])->assertOk()
            ->assertJsonPath('fields.phone', '01711234567')->assertJsonPath('twins.0.url', route('sales.lead.show', $old->id));

        $form = ['name' => 'Bengal Electronics Ltd.', 'contact_person' => 'Rahim Uddin', 'phone' => '01711234567', 'card' => UploadedFile::fake()->image('card.jpg', 300, 180)];
        $this->post(route('crm.card.store'), $form)->assertSessionHasErrors('still_new');
        $this->assertSame(0, Lead::query()->where('name', 'Bengal Electronics Ltd.')->count());

        $response = $this->post(route('crm.card.store'), [...$form, 'card' => UploadedFile::fake()->image('card.jpg', 300, 180), 'still_new' => 1])->assertSessionHasNoErrors();
        $lead = Lead::query()->latest('id')->firstOrFail();
        $response->assertRedirect(route('sales.lead.show', $lead->id));
        $this->assertSame('business_card', $lead->source);
        $this->assertNotNull(app(CardReader::class)->cardOf($lead));
        $this->get(route('crm.card.image', $lead->id))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_without_the_key_the_page_is_shut(): void
    {
        $this->owner->revokePermissionTo('crm.card.scan');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->owner->fresh());

        $this->get(route('crm.card.create'))->assertForbidden();
        $this->post(route('crm.card.store'), ['name' => 'X'])->assertForbidden();
    }

    public function test_a_merge_is_remembered_on_both_leads(): void
    {
        $keep = $this->lead('Karim Traders', '01812345678');
        $drop = $this->lead('Karim Trading', '01812-345678', 'karim@example.com');

        $this->post(route('crm.lead.merge', [$keep->id, $drop->id]))->assertSessionHasNoErrors();

        $merge = LeadMerge::query()->firstOrFail();
        $this->assertSame((int) $keep->id, (int) $merge->kept_lead_id);
        $this->assertSame($drop->document_no, $merge->dropped_no);
        $this->assertSame('Karim Trading', $merge->dropped_before['name']);
        $this->assertSame('karim@example.com', $merge->filled['email']);
        $this->assertArrayHasKey('activities', $merge->moved);
        $this->assertSame('karim@example.com', $keep->fresh()->email);

        $this->get(route('sales.lead.show', $keep->id))->assertOk()->assertSee(__('crm::card.merges'))->assertSee($drop->document_no);
        $this->get(route('sales.lead.show', $drop->id))->assertOk()->assertSee($keep->document_no);
    }
}
