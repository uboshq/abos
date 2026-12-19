<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Notifications\GiftCardMail;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * ⭐ গিফট কার্ড আবার পাঠানো (pos.gift_cards.resend) — টেস্ট-ফাঁক খোঁজায় (২০ ডিসেম্বর ২০২৬) কোনো টেস্ট ছিল না।
 *
 *   ⓵ SMS কার্ডে লেখা নম্বরে যায় (প্রাপক, না থাকলে ক্রেতা) — আসল বাক্সে সারি, বার্তায় নম্বর আর বাকি; গোপন কোড (PIN) কখনো নয়
 *   ⓶ কার্ডে মোবাইল না থাকলে ফেরে, বাক্সে কিছু বসে না — হাতে লেখা নম্বরে পাঠানোর ঘর নেই
 *   ⓷ মেইল কার্ডের ঠিকানায়; ঠিকানা না থাকলে ফেরে
 *   ⓸ ক্যানেল কেবল sms বা email
 */
final class AGiftCardIsResentOnlyToItsOwnNumberTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
    }

    private function sold(): GiftCard
    {
        $cash = Account::query()->postable()->active()->where('money_kind', Account::CASH)->orderBy('code')->firstOrFail();
        $this->post(route('pos.gift_cards.sell'), ['amount' => '1500', 'money_account_id' => $cash->id])->assertSessionHasNoErrors();

        return GiftCard::query()->latest('id')->firstOrFail();
    }

    public function test_the_sms_goes_to_the_number_on_the_card_with_its_code_and_never_a_secret(): void
    {
        $card = $this->sold();
        $card->forceFill(['recipient_mobile' => '01711000111', 'buyer_mobile' => '01811000222'])->save();
        $before = SmsOutbox::query()->count();

        // ⛔ ফর্মে অন্য নম্বর পাঠালেও সেটা নেওয়া হয় না
        $this->post(route('pos.gift_cards.resend', $card->public_id), ['channel' => 'sms', 'phone' => '01999999999'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($before + 1, SmsOutbox::query()->count());
        $sms = SmsOutbox::query()->latest('id')->firstOrFail();
        $this->assertSame('01711000111', (string) $sms->phone, '⛔ বার্তা প্রাপকের নম্বরে গেল না।');
        $this->assertSame('pos_gift_card', (string) $sms->source);
        $this->assertSame((int) $card->id, (int) $sms->source_id);
        $this->assertStringContainsString((string) $card->code, (string) $sms->body);
        $this->assertStringNotContainsStringIgnoringCase('pin', (string) $sms->body, '⛔ আবার-পাঠানো বার্তায় গোপন কোডের কথা এল।');
        $this->assertStringNotContainsString('01999999999', (string) $sms->phone);
    }

    public function test_a_card_without_a_mobile_is_refused_and_nothing_is_queued(): void
    {
        $card = $this->sold();
        $card->forceFill(['recipient_mobile' => null, 'buyer_mobile' => null, 'customer_id' => null])->save();
        $before = SmsOutbox::query()->count();

        $this->post(route('pos.gift_cards.resend', $card->public_id), ['channel' => 'sms'])->assertSessionHasErrors('channel');
        $this->assertSame($before, SmsOutbox::query()->count(), '⛔ নম্বর ছাড়া কার্ডের বার্তা বাক্সে বসল।');

        $this->post(route('pos.gift_cards.resend', $card->public_id), ['channel' => 'whatsapp'])->assertSessionHasErrors('channel');
    }

    public function test_the_mail_goes_to_the_address_on_the_card_and_none_without_one(): void
    {
        Notification::fake();
        $card = $this->sold();
        $card->forceFill(['recipient_email' => 'friend@example.test', 'buyer_email' => null, 'customer_id' => null])->save();

        $this->post(route('pos.gift_cards.resend', $card->public_id), ['channel' => 'email'])->assertSessionHasNoErrors();
        Notification::assertSentOnDemand(GiftCardMail::class,
            fn (GiftCardMail $mail, array $channels, AnonymousNotifiable $to): bool => ($to->routes['mail'] ?? null) === 'friend@example.test');

        $card->forceFill(['recipient_email' => null])->save();
        $this->post(route('pos.gift_cards.resend', $card->public_id), ['channel' => 'email'])->assertSessionHasErrors('channel');
        Notification::assertSentOnDemandTimes(GiftCardMail::class, 1);
    }
}
