<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Services\Inbox;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৩ — ওয়েবসাইটের লাইভ চ্যাট ইনবক্সে ([[LiveChat]], [[ChatPublicController]], [[Inbox]])।
 *
 * ⓘ যা ধরে: উইজেট বানাতে সাইটের ঠিকানা ঠিক হওয়া চাই; চ্যাটের পাতা কেবল সেই সাইটে iframe হয় (frame-ancestors), ভুল চাবি বা বন্ধ
 *   উইজেটে ৪০৪; দর্শকের বার্তা উইজেটের শাখার ইনবক্সে 'chat' হয়ে বসে; কর্মী ইনবক্স থেকে উত্তর দেন আর দর্শক তা পান, ভেতরের নোট
 *   পান না; অন্য দর্শক কিছুই দেখেন না; উইজেটের ঘণ্টার সীমা পেরোলে ৪২৯।
 */
final class AWebsiteVisitorChatsIntoTheInboxTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->boss = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->boss);
    }

    private function widget(): ChatWidget
    {
        $this->post(route('crm.chat.store'), [
            'name' => 'Shop site chat',
            'branch_id' => $this->company->defaultBranch()->id,
            'origins' => "https://shop.example.com\nhttps://www.example.com/path",
            'greeting' => 'Hi there',
        ])->assertSessionHasNoErrors();

        return ChatWidget::query()->latest('id')->firstOrFail();
    }

    public function test_a_widget_needs_real_websites_and_shows_its_line(): void
    {
        $this->post(route('crm.chat.store'), [
            'name' => 'Bad', 'branch_id' => $this->company->defaultBranch()->id, 'origins' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('origins');

        $widget = $this->widget();
        $this->assertSame(['https://shop.example.com', 'https://www.example.com'], $widget->originList());
        $this->assertSame(40, strlen($widget->token));

        $this->get(route('crm.chat.show', $widget->id))->assertOk()->assertSee($widget->token)->assertSee('crm-chat-widget.js');
        $this->get(route('crm.chat.index'))->assertOk()->assertSee('Shop site chat');
    }

    public function test_the_chat_page_opens_only_inside_the_listed_sites(): void
    {
        $widget = $this->widget();
        $key = Str::random(40);
        auth()->logout();

        $response = $this->get(route('crm.chat.frame', [$widget->token, 'v' => $key]))->assertOk()->assertSee('Hi there');
        $this->assertStringContainsString('frame-ancestors https://shop.example.com https://www.example.com',
            (string) $response->headers->get('Content-Security-Policy'));

        $this->get(route('crm.chat.frame', [$widget->token, 'v' => 'short']))->assertNotFound();

        $widget->update(['is_active' => false]);
        $this->get(route('crm.chat.frame', [$widget->token, 'v' => $key]))->assertNotFound();
        $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => $key, 'body' => 'Hello'])->assertNotFound();
    }

    public function test_a_visitor_writes_the_inbox_answers_and_only_that_visitor_sees_it(): void
    {
        $widget = $this->widget();
        $key = Str::random(40);
        $other = Str::random(40);
        auth()->logout();

        $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => $key, 'body' => 'Do you have size 42?', 'name' => 'Mita'])
            ->assertOk()->assertJson(['ok' => true]);

        $conversation = Conversation::acrossDealers()->withoutGlobalScopes()->where('channel', 'chat')->firstOrFail();
        $this->assertSame((int) $widget->branch_id, (int) $conversation->branch_id);
        $this->assertSame('Mita', $conversation->contact_name);
        $this->assertSame(1, (int) $conversation->unread);

        $this->actingAs($this->boss);
        $this->post(route('crm.inbox.reply', $conversation->id), ['body' => 'Yes, in black and brown.'])->assertSessionHasNoErrors();
        app(Inbox::class)->note($conversation->fresh(), 'Keep a pair aside', (int) $this->boss->id);
        auth()->logout();

        $mine = $this->getJson(route('api.crm.chat.messages', [$widget->token, 'v' => $key]))->assertOk()->json('messages');
        $this->assertSame(['me', 'us'], array_column($mine, 'from'));
        $this->assertSame('Yes, in black and brown.', $mine[1]['body']);
        $this->assertNotContains('Keep a pair aside', array_column($mine, 'body'));

        $after = $this->getJson(route('api.crm.chat.messages', [$widget->token, 'v' => $key, 'after' => $mine[1]['id']]))->json('messages');
        $this->assertSame([], $after);

        $this->assertSame([], $this->getJson(route('api.crm.chat.messages', [$widget->token, 'v' => $other]))->json('messages'));
    }

    /**
     * ⛔ অতিথির পাতার অডিট (২৪ ডিসেম্বর ২০২৬): চাবি বা লেখার জায়গায় অ্যারে (`?v[]=x`, `{"body":["x"]}`) আগে `(string)` অ্যারে থেকে
     *   ৫০০ দিত — এখন ভুল চাবির মতোই: পাতা ৪০৪, API ৪২২; কোনো বার্তা বসে না।
     */
    public function test_a_list_where_a_key_or_a_message_belongs_is_refused_not_a_500(): void
    {
        $widget = $this->widget();
        $key = Str::random(40);
        auth()->logout();

        $this->get('/crm/chat/'.$widget->token.'?v[]='.$key)->assertNotFound();
        $this->getJson(route('api.crm.chat.messages', $widget->token).'?v[]='.$key)->assertStatus(422);
        $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => [$key], 'body' => 'Hello'])->assertStatus(422);
        $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => $key, 'body' => ['Hello']])->assertStatus(422);

        $this->assertSame(0, Conversation::acrossDealers()->withoutGlobalScopes()->where('channel', 'chat')->count());
    }

    public function test_the_widget_hourly_cap_holds(): void
    {
        $widget = $this->widget();
        $widget->update(['hourly_cap' => 10]);
        auth()->logout();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => Str::random(40), 'body' => 'm'.$i])->assertOk();
        }

        $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => Str::random(40), 'body' => 'one more'])->assertStatus(429);
        $this->postJson(route('api.crm.chat.send', $widget->token), ['v' => Str::random(40), 'body' => ''])->assertStatus(422);
    }
}
