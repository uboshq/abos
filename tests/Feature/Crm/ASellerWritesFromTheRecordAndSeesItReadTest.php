<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Contracts\CustomerMailbox;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Crm\Models\EmailTemplate;
use App\Modules\Crm\Models\TrackedEmail;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৪ — রেকর্ড থেকে ১:১ মেইল, তৈরি লেখা, খোলা/ক্লিক ([[SalesEmails]], [[CampaignTracking]])।
 *
 * ⓘ Mail-এর দরজা এখানে একটা নকল ([[CustomerMailbox]]) — কী গেল, কোন খোলার ছবি আর লিংকের ঘুরপথ নিয়ে, তা ধরে রাখে।
 * ⓘ যা ধরে: তৈরি লেখার চলক বসে; মেইল যায় মাপার চাবিসহ আর খাতায় বসে; খোলার ছবি ডাকলে প্রথমবার পাঠানো কর্মীর ঘণ্টায় খবর (একবারই);
 *   ক্লিকের ঘুরপথ আসল লিংকে যায় আর গোনে; বাক্স না থাকলে কিছু যায় না, খাতায়ও না; রেকর্ডের পাতায় মেইলের অংশ দেখা যায়।
 */
final class ASellerWritesFromTheRecordAndSeesItReadTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $boss;

    private object $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);

        $this->mailbox = new class implements CustomerMailbox
        {
            public bool $hasBox = true;

            /** @var list<array<string, mixed>> */
            public array $sent = [];

            public function canSend(User $user): bool
            {
                return $this->hasBox;
            }

            public function send(User $user, string $to, string $subject, string $text, array $tracking = [], ?string $fromBox = null): string
            {
                $this->sent[] = compact('to', 'subject', 'text', 'tracking');

                return '<m'.count($this->sent).'@abos.test>';
            }

            public function canSendPromotions(): bool
            {
                return false;
            }

            public function sharedBoxes(): array
            {
                return [];
            }

            public function stopped(string $to): bool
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
        $customer = Customer::query()->firstOrFail();
        $customer->forceFill(['email' => 'buyer@example.com'])->saveQuietly();

        return $customer->fresh();
    }

    public function test_a_template_fills_in_and_the_mail_goes_with_its_tracking(): void
    {
        $customer = $this->customer();
        $this->post(route('crm.email.templates.store'), [
            'name' => 'Price follow-up', 'subject' => 'Your price, {name}', 'body' => "Dear {name},\nSee https://shop.example.com/offer\n— {agent}", 'shared' => 1,
        ])->assertSessionHasNoErrors();
        $template = EmailTemplate::query()->firstOrFail();
        $this->assertNull($template->owner_user_id);

        $this->get(route('crm.email.compose', ['type' => 'customer', 'id' => $customer->id, 'template' => $template->id]))->assertOk()
            ->assertSee('Your price, '.$customer->name())->assertSee('buyer@example.com');

        $this->post(route('crm.email.send'), [
            'type' => 'customer', 'id' => $customer->id, 'to' => 'buyer@example.com', 'template_id' => $template->id,
            'subject' => 'Your price', 'body' => "Hello\nSee https://shop.example.com/offer",
        ])->assertSessionHasNoErrors()->assertRedirect(route('customer.show', $customer->id));

        $row = TrackedEmail::query()->firstOrFail();
        $this->assertSame((int) $customer->id, (int) $row->customer_id);
        $this->assertSame('<m1@abos.test>', $row->message_id);
        $this->assertSame(1, (int) $template->fresh()->uses);

        $sent = $this->mailbox->sent[0];
        $this->assertSame(route('crm.track.open', $row->track_token), $sent['tracking']['open']);
        $this->assertSame(route('crm.track.click', [$row->track_token, 0]), $sent['tracking']['links']['https://shop.example.com/offer']);

        $this->get(route('customer.show', $customer->id))->assertOk()->assertSee('data-record-emails', false)->assertSee('Your price');
    }

    public function test_an_open_tells_the_sender_once_and_a_click_goes_to_the_real_link(): void
    {
        $customer = $this->customer();
        $this->post(route('crm.email.send'), [
            'type' => 'customer', 'id' => $customer->id, 'to' => 'buyer@example.com', 'subject' => 'Hello', 'body' => 'See https://shop.example.com/a',
        ])->assertSessionHasNoErrors();
        $row = TrackedEmail::query()->firstOrFail();
        auth()->logout();

        $this->get(route('crm.track.open', $row->track_token))->assertOk();
        $this->get(route('crm.track.open', $row->track_token))->assertOk();
        $this->assertSame(2, (int) $row->fresh()->open_count);
        $this->assertSame(1, Notification::query()->where('user_id', $this->boss->id)->where('type', 'crm.email_opened')->count());

        $this->get(route('crm.track.click', [$row->track_token, 0]))->assertRedirect('https://shop.example.com/a');
        $this->get(route('crm.track.click', [$row->track_token, 5]))->assertNotFound();
        $this->assertSame(1, (int) $row->fresh()->click_count);

        $this->actingAs($this->boss);
        $this->get(route('crm.email.index'))->assertOk()->assertSee(__('crm::email.clicked_n', ['n' => 1]))->assertSee('100%');
    }

    public function test_without_a_mailbox_nothing_goes_and_nothing_is_kept(): void
    {
        $customer = $this->customer();
        $this->mailbox->hasBox = false;

        $this->post(route('crm.email.send'), [
            'type' => 'customer', 'id' => $customer->id, 'to' => 'buyer@example.com', 'subject' => 'Hello', 'body' => 'Hi',
        ])->assertSessionHasErrors('body');

        $this->assertSame(0, TrackedEmail::query()->count());
        $this->assertSame([], $this->mailbox->sent);

        $this->get(route('crm.email.compose', ['type' => 'opportunity', 'id' => 999999]))->assertNotFound();
    }
}
