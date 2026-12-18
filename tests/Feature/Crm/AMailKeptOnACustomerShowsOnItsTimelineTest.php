<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\CustomerMailHistory;
use App\Core\Services\NoCustomerMailHistory;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Services\CustomerTimeline;
use App\Modules\Customer\Models\Customer;
use App\Modules\Mail\Models\MailAccount;
use App\Modules\Mail\Models\MailLink;
use App\Modules\Mail\Services\MailCustomerMailHistory;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Gmail/Outlook/কোম্পানির বাক্স থেকে "গ্রাহকের পাতায় রাখা" মেইল CRM-এর টাইমলাইনে, আর টাইমলাইন গ্রাহকের পাতায় (১৯ ডিসেম্বর ২০২৬).
 *
 * - মেইল আসে মেইল মডিউলের দরজা দিয়ে ([[CustomerMailHistory]]); মেইল বন্ধ থাকলে কিছু না।
 * - ⛔ এই গ্রাহক-ID ধরেই — অন্য গ্রাহকের পাতায় রাখা মেইল এখানে নয়।
 * - গ্রাহকের পাতা CRM-এর নাম জানে না, কেবল record-panels ডাকে।
 */
final class AMailKeptOnACustomerShowsOnItsTimelineTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Customer $customer;

    private Customer $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        [$this->customer, $this->other] = Customer::query()->orderBy('id')->limit(2)->get()->all();

        $box = MailAccount::query()->create([
            'user_id' => null, 'kind' => MailAccount::SHARED, 'provider' => 'gmail', 'email' => 'sales@depot.test',
            'imap_host' => 'imap.gmail.com', 'imap_port' => 993, 'imap_secure' => 'ssl',
            'smtp_host' => 'smtp.gmail.com', 'smtp_port' => 465, 'smtp_secure' => 'ssl',
            'secret' => 'x', 'status' => MailAccount::ACTIVE,
        ]);
        foreach ([[$this->customer, '<a1@gmail>', 'Price of 20 drums'], [$this->other, '<b1@gmail>', 'Someone else asks']] as [$who, $id, $subject]) {
            MailLink::query()->create(['mail_account_id' => $box->id, 'message_id' => $id, 'subject' => $subject,
                'from_email' => 'buyer@example.com', 'sent_at' => now()->subHour(), 'linkable_type' => $who->getMorphClass(),
                'linkable_id' => $who->id, 'linked_by' => $this->owner->id]);
        }
    }

    public function test_a_kept_mail_is_on_its_own_customers_timeline_only(): void
    {
        $this->app->bind(CustomerMailHistory::class, MailCustomerMailHistory::class);

        $mails = app(CustomerTimeline::class)->for($this->customer)->where('kind', 'mail')->values();

        $this->assertCount(1, $mails);
        $this->assertSame('Price of 20 drums · buyer@example.com', $mails[0]->note);
        $this->assertSame('mail_link', $mails[0]->sourceType);
    }

    public function test_without_mail_the_timeline_has_no_mail_rows(): void
    {
        $this->app->bind(CustomerMailHistory::class, NoCustomerMailHistory::class);

        $this->assertCount(0, app(CustomerTimeline::class)->for($this->customer)->where('kind', 'mail'));
    }

    public function test_the_customer_page_shows_the_timeline_panel(): void
    {
        $this->app->bind(CustomerMailHistory::class, MailCustomerMailHistory::class);

        $this->get(route('customer.show', $this->customer))->assertOk()
            ->assertSee(__('crm::timeline.panel_title'))
            ->assertSee('Price of 20 drums')
            ->assertDontSee('Someone else asks');
    }
}
