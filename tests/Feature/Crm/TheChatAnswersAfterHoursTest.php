<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\ChatWidget;
use App\Modules\Crm\Models\Conversation;
use App\Modules\Crm\Models\ConversationMessage;
use App\Modules\Crm\Services\Knowledge;
use App\Modules\Crm\Services\LiveChat;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৪ — চ্যাটের নিয়মের বট ([[ChatBot]], [[LiveChat::send()]])।
 *
 * ⓘ যা ধরে: বট ডিফল্টে বন্ধ; অফিস বন্ধে প্রথম বার্তায় দূরে-থাকার কথা; জ্ঞানভাণ্ডারের গ্রাহক-খোলা লেখা দেখায়, ভিতরের লেখা নয়;
 *   মোবাইল একবার চায়, নম্বর দিলে এজেন্টের নোট (দর্শক দেখেন না); "মানুষ" চাইলে হাতবদল; মানুষ উত্তর দিলে বট চুপ; ঘণ্টায় ৩-এর বেশি নয়।
 */
final class TheChatAnswersAfterHoursTest extends TestCase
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
        $this->post(route('crm.chat.store'), ['name' => 'Bot site', 'branch_id' => $this->company->defaultBranch()->id,
            'origins' => 'https://shop.example.com', 'greeting' => 'Hi'])->assertSessionHasNoErrors();

        return ChatWidget::query()->latest('id')->firstOrFail();
    }

    /** @return list<string> দর্শক যা দেখেন, আমাদের দিকের কথা */
    private function botSaid(ChatWidget $widget, string $key): array
    {
        return collect(app(LiveChat::class)->messages($widget, $key))->where('from', 'us')->pluck('body')->values()->all();
    }

    public function test_off_by_default_then_after_hours_articles_and_a_phone_once(): void
    {
        $widget = $this->widget();
        $chat = app(LiveChat::class);
        $key = Str::random(40);
        $chat->send($widget, $key, 'hello warranty', null, CarbonImmutable::parse('2026-12-20 23:00'));
        $this->assertSame([], $this->botSaid($widget, $key));

        app(Knowledge::class)->publish(app(Knowledge::class)->write($this->company->id, ['title' => 'Warranty rules', 'body' => 'Every warranty lasts one year from the bill date.', 'for_customers' => true], $this->boss->id));
        app(Knowledge::class)->publish(app(Knowledge::class)->write($this->company->id, ['title' => 'Warranty cost sheet', 'body' => 'Internal warranty cost figures.', 'for_customers' => false], $this->boss->id));
        $this->post(route('crm.chat.bot', $widget->id), ['bot_on' => 1, 'bot_kb' => 1, 'bot_asks_phone' => 1, 'open_from' => '09:00', 'open_to' => '18:00', 'open_days' => [1, 2, 3, 4, 5, 6, 7]])
            ->assertSessionHasNoErrors();
        $widget->refresh();

        $fresh = Str::random(40);
        $chat->send($widget, $fresh, 'my warranty please', null, CarbonImmutable::parse('2026-12-20 23:00'));
        $said = $this->botSaid($widget, $fresh);
        $this->assertSame(__('crm::chat.bot_away'), $said[0]);
        $this->assertStringContainsString('Warranty rules', $said[1]);
        $this->assertStringNotContainsString('cost sheet', implode(' ', $said));
        $this->assertSame(__('crm::chat.bot_ask_phone'), $said[2]);

        $chat->send($widget, $fresh, 'call me 01711-234567', null, CarbonImmutable::parse('2026-12-20 23:05'));
        $conversation = Conversation::query()->withoutGlobalScopes()->where('address', LiveChat::addressOf((int) $widget->id, $fresh))->firstOrFail(); // ⓘ ঠিকানায় চাবির sha256, কাঁচা চাবি নয় (21 Dec)
        $this->assertSame(1, ConversationMessage::query()->withoutGlobalScopes()->where('conversation_id', $conversation->id)->where('direction', 'note')->where('body', 'like', '%01711234567%')->count());
        $this->assertSame(1, collect($this->botSaid($widget, $fresh))->filter(fn ($b) => $b === __('crm::chat.bot_ask_phone'))->count());
        $this->assertStringNotContainsString('01711234567', implode(' ', $this->botSaid($widget, $fresh)));
    }

    public function test_a_person_asked_for_hands_over_and_a_human_reply_silences_the_bot(): void
    {
        $widget = $this->widget();
        $widget->update(['bot_on' => true, 'bot_kb' => false, 'bot_asks_phone' => false]);
        $chat = app(LiveChat::class);
        $key = Str::random(40);

        $chat->send($widget, $key, 'I want to talk to a human', null, CarbonImmutable::parse('2026-12-21 11:00'));
        $this->assertSame([__('crm::chat.bot_handoff')], $this->botSaid($widget, $key));

        $conversation = Conversation::query()->withoutGlobalScopes()->where('address', LiveChat::addressOf((int) $widget->id, $key))->firstOrFail(); // ⓘ ঠিকানায় চাবির sha256, কাঁচা চাবি নয় (21 Dec)
        $conversation->forceFill(['first_human_at' => now()])->save();
        $chat->send($widget, $key, 'human again please', null, CarbonImmutable::parse('2026-12-21 11:01'));
        $this->assertCount(1, $this->botSaid($widget, $key));
    }

    public function test_hours_may_run_past_midnight(): void
    {
        $widget = new \App\Modules\Crm\Models\ChatWidget(['open_from' => '20:00', 'open_to' => '02:00', 'open_days' => []]);
        $bot = app(\App\Modules\Crm\Services\ChatBot::class);
        $day = \Carbon\CarbonImmutable::parse('2027-01-05');

        $this->assertTrue($bot->isOpen($widget, $day->setTime(23, 30)));
        $this->assertTrue($bot->isOpen($widget, $day->setTime(1, 15)));
        $this->assertFalse($bot->isOpen($widget, $day->setTime(12, 0)));
    }
}
