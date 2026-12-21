<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\CustomerMailbox;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\BranchSender;
use App\Modules\Crm\Models\TrackedEmail;
use App\Modules\Crm\Services\SalesEmails;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ CRM ষষ্ঠ তালিকা ৪২ — মেইলের ছাঁচ: আরও চলক, শাখার প্রেরক, বন্ধ করলে মেইল নয় ([[SalesEmails]], [[BranchSender]])।
 *
 * ⓘ Mail-এর দরজা নকল ([[CustomerMailbox]]) — কোন বাক্স থেকে গেল আর কে বন্ধ করেছেন, ধরে রাখে।
 */
final class AMailGoesFromTheBranchAndNeverToWhoStoppedTest extends TestCase
{
    use RefreshDatabase;
    use HasBranchCustomers;

    private Company $company;

    private User $boss;

    private object $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->homeTheDemoCustomers($this->company->id, (int) $this->company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);

        $this->mailbox = new class implements CustomerMailbox
        {
            /** @var list<array<string, mixed>> */
            public array $sent = [];

            /** @var list<string> */
            public array $stoppedList = [];

            public function canSend(User $user): bool
            {
                return true;
            }

            public function send(User $user, string $to, string $subject, string $text, array $tracking = [], ?string $fromBox = null): string
            {
                $this->sent[] = compact('to', 'subject', 'text', 'fromBox');

                return '<b'.count($this->sent).'@abos.test>';
            }

            public function sharedBoxes(): array
            {
                return ['box-sales-dhaka' => 'sales@dhaka.test'];
            }

            public function stopped(string $to): bool
            {
                return in_array(mb_strtolower($to), $this->stoppedList, true);
            }

            public function canSendPromotions(): bool
            {
                return false;
            }

            public function sendPromotion(string $to, string $subject, string $text, string $source, array $tracking = []): ?string
            {
                return null;
            }
        };
        $this->app->instance(CustomerMailbox::class, $this->mailbox);
    }

    private function customer(): Customer
    {
        $customer = Customer::query()->whereNotNull('branch_id')->firstOrFail();
        $customer->forceFill(['email' => 'buyer@example.com', 'phone' => '01711000000'])->saveQuietly();

        return $customer->fresh();
    }

    public function test_the_new_fields_fill_in(): void
    {
        $customer = $this->customer();
        $emails = app(SalesEmails::class);
        $record = $emails->record($this->boss, 'customer', (int) $customer->id);
        $branch = Branch::query()->findOrFail($customer->branch_id);

        $this->assertSame('01711000000 buyer@example.com '.$branch->name(),
            $emails->fill('{phone} {email} {branch}', $record, $this->boss));
    }

    public function test_the_mail_goes_from_the_branch_sender(): void
    {
        $customer = $this->customer();

        $this->post(route('crm.email.templates.sender'), ['branch_id' => $customer->branch_id, 'mailbox' => 'box-sales-dhaka'])
            ->assertSessionHasNoErrors();
        $this->assertSame('box-sales-dhaka', BranchSender::query()->where('branch_id', $customer->branch_id)->value('mailbox'));
        $this->get(route('crm.email.templates'))->assertOk()->assertSee('data-branch-senders', false)->assertSee('sales@dhaka.test');

        $this->post(route('crm.email.send'), [
            'type' => 'customer', 'id' => $customer->id, 'to' => 'buyer@example.com', 'subject' => 'Hello', 'body' => 'Hi',
        ])->assertSessionHasNoErrors();
        $this->assertSame('box-sales-dhaka', $this->mailbox->sent[0]['fromBox']);

        // খালি = কর্মীর নিজের বাক্স
        $this->post(route('crm.email.templates.sender'), ['branch_id' => $customer->branch_id, 'mailbox' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, BranchSender::query()->count());
    }

    public function test_a_mailbox_that_is_not_a_shared_box_is_refused(): void
    {
        $customer = $this->customer();
        $this->post(route('crm.email.templates.sender'), ['branch_id' => $customer->branch_id, 'mailbox' => 'someone-elses-box'])
            ->assertSessionHasErrors('mailbox');
        $this->assertSame(0, BranchSender::query()->count());
    }

    public function test_who_stopped_mail_gets_no_mail_and_the_page_says_so(): void
    {
        $customer = $this->customer();
        $this->mailbox->stoppedList = ['buyer@example.com'];

        $this->get(route('crm.email.compose', ['type' => 'customer', 'id' => $customer->id]))->assertOk()
            ->assertSee('data-unsubscribed', false);

        $this->post(route('crm.email.send'), [
            'type' => 'customer', 'id' => $customer->id, 'to' => 'Buyer@Example.com', 'subject' => 'Hello', 'body' => 'Hi',
        ])->assertSessionHasErrors('to');
        $this->assertSame([], $this->mailbox->sent);
        $this->assertSame(0, TrackedEmail::query()->count());
    }

    public function test_a_person_without_the_manage_key_cannot_set_a_sender(): void
    {
        $customer = $this->customer();
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $this->company->id]);
        $this->actingAs($clerk)->post(route('crm.email.templates.sender'), ['branch_id' => $customer->branch_id, 'mailbox' => 'box-sales-dhaka'])
            ->assertForbidden();
    }
}
