<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Crm\Models\DocView;
use App\Modules\Crm\Models\SharedDoc;
use App\Modules\Crm\Services\DocViews;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\TakesKeysAway;
use Tests\TestCase;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৭ — পাঠানো কাগজ কে কবে কতক্ষণ দেখল ([[DocViews]], [[DocShareController]], [[DocPublicController]])।
 *
 * ⓘ যা ধরে: চাবি ছাড়া ভাগ ৪০৩; কেবল PDF; লিংক একবারই দেখানো, ডাটাবেজে কেবল sha256; লগইন ছাড়া পাতা আর ফাইল খোলে,
 *   প্রতিটি খোলা খাতায়, পাঠানো মানুষ ঘণ্টায় একবার খবর পান; "এখনো দেখছি" ১০ সেকেন্ডের কমে গোনে না, ৪ ঘণ্টার বেশি জমে না,
 *   অন্য কাগজের খোলায় জমে না; বাতিল লিংক ৪০৪; আর রেকর্ডের পাতায় সারি আর মোট।
 */
final class ASellerSeesWhoReadThePaperTest extends TestCase
{
    use RefreshDatabase;
    use TakesKeysAway;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        Permission::findOrCreate('crm.doc.share', 'web');
        $this->boss->givePermissionTo('crm.doc.share');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->boss->fresh());
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('offer.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
    }

    /** ভাগ করে খোলা টোকেন — পর্দা একবারই দেখায় */
    private function share(Customer $customer): string
    {
        $url = $this->post(route('crm.doc.share'), ['type' => 'customer', 'id' => $customer->id, 'title' => 'Price list', 'file' => $this->pdf(), 'days' => 7])
            ->assertSessionHasNoErrors()->assertSessionHas('doc_link')->getSession()->get('doc_link');

        return basename((string) parse_url((string) $url, PHP_URL_PATH));
    }

    public function test_without_the_key_nothing_is_shared_and_only_a_pdf_goes(): void
    {
        $customer = Customer::query()->firstOrFail();
        $this->post(route('crm.doc.share'), [
            'type' => 'customer', 'id' => $customer->id, 'title' => 'Notes', 'file' => UploadedFile::fake()->createWithContent('notes.txt', 'plain words'),
        ])->assertSessionHasErrors('file');

        $this->boss = $this->takeKeys($this->boss, 'crm.doc.share');
        $this->post(route('crm.doc.share'), ['type' => 'customer', 'id' => $customer->id, 'title' => 'X', 'file' => $this->pdf()])->assertForbidden();
        $this->assertSame(0, SharedDoc::query()->count());
    }

    public function test_each_open_is_kept_the_sender_hears_once_an_hour_and_time_adds_up(): void
    {
        $customer = Customer::query()->firstOrFail();
        $token = $this->share($customer);
        $doc = SharedDoc::query()->firstOrFail();
        $this->assertSame(hash('sha256', $token), $doc->token_hash);
        $this->assertSame(0, DB::table('crm_shared_docs')->where('token_hash', $token)->count());
        auth()->logout();

        $this->get(route('crm.doc.public', $token))->assertOk()->assertSee('Price list');
        $this->get(route('crm.doc.file', $token))->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('crm.doc.public', $token))->assertOk();
        $this->assertSame(2, DocView::query()->withoutGlobalScopes()->where('shared_doc_id', $doc->id)->count());
        $this->assertSame(1, Notification::query()->where('user_id', $this->boss->id)->where('type', 'crm.doc_viewed')->count());

        $docs = app(DocViews::class);
        $view = DocView::query()->withoutGlobalScopes()->where('shared_doc_id', $doc->id)->orderBy('id')->firstOrFail();
        $t = now()->toImmutable();
        $this->assertTrue($docs->beat($doc, $view->public_id, $t->addSeconds(15)));
        $this->assertFalse($docs->beat($doc, $view->public_id, $t->addSeconds(18)));
        $this->assertTrue($docs->beat($doc, $view->public_id, $t->addSeconds(30)));
        $this->assertSame(30, (int) $view->fresh()->seconds);

        $other = SharedDoc::query()->create([
            'company_id' => $doc->company_id, 'title' => 'Other', 'customer_id' => $customer->id,
            'token_hash' => hash('sha256', 'x'), 'expires_at' => now()->addDay(), 'created_by' => $this->boss->id,
        ]);
        $this->assertFalse($docs->beat($other, $view->public_id, $t->addSeconds(60)));

        $this->assertFalse($docs->beat($doc, $view->public_id, $t->addHours(5)));
        $this->assertLessThanOrEqual(DocViews::MAX_SECONDS, (int) $view->fresh()->seconds);

        $this->actingAs($this->boss->fresh())->get(route('customer.show', $customer->id))->assertOk()
            ->assertSee(__('crm::doc.panel_title'))->assertSee('Price list');
    }

    /** ⛔ অতিথির পাতার অডিট (২৪ ডিসেম্বর ২০২৬): "এখনো দেখছি"-তে `view` অ্যারে হলে আগে `(string)` অ্যারে থেকে ৫০০ — এখন কেবল "গোনা হলো না" */
    public function test_a_list_where_the_view_belongs_counts_nothing_not_a_500(): void
    {
        $token = $this->share(Customer::query()->firstOrFail());
        auth()->logout();
        $this->get(route('crm.doc.public', $token))->assertOk();
        $view = DocView::query()->withoutGlobalScopes()->firstOrFail();

        $this->postJson(route('crm.doc.beat', $token), ['view' => [$view->public_id]])->assertOk()->assertJson(['ok' => false]);
        $this->post(route('crm.doc.beat', $token).'?view[]='.$view->public_id)->assertOk()->assertJson(['ok' => false]);
        $this->assertSame(0, (int) $view->fresh()->seconds);
    }

    public function test_a_closed_link_opens_nothing(): void
    {
        $customer = Customer::query()->firstOrFail();
        $token = $this->share($customer);
        $doc = SharedDoc::query()->firstOrFail();
        $this->post(route('crm.doc.revoke', $doc->id))->assertSessionHasNoErrors();
        auth()->logout();

        $this->get(route('crm.doc.public', $token))->assertNotFound();
        $this->get(route('crm.doc.file', $token))->assertNotFound();
        $this->get(route('crm.doc.public', str_repeat('a', 40)))->assertNotFound();
        $this->assertSame(0, DocView::query()->withoutGlobalScopes()->count());
    }
}
