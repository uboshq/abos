<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Models\QueueTicket;
use App\Core\Engines\Queue\QueueEngine;
use App\Core\Engines\Queue\QueueRefused;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটি — ওয়াক-ইন লাইন (B0 নকশা, নমুনা ট্যাব ২; abos-64-এর ভাগ)।
 *
 * দাবি:
 * - টোকেন শাখা + দিনে W-01, W-02 …; VIP আর বয়স্ক আগে ডাক পান, তারপর নম্বরের ক্রম।
 * - ডাকলে ফোনে SMS যায় (আসল আউটবক্স); অবস্থার বাইরে কাজ ফেরে; চলে গেলে "হারানো" গোনায় আসে।
 * - ⛔ টিভিতে নাম/ফোন কখনো নয়, কেবল নম্বর; চাবি ভুল = ৪০৪। ⛔ QR থেকে এক ফোনে দিনে ৩টার বেশি নয়।
 */
final class TheWalkInQueueTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $this->company->defaultBranch()?->id;
        CompanyContext::set($this->company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_tokens_count_up_and_vip_and_elder_are_called_first(): void
    {
        $desk = app(QueueEngine::class);
        $a = QueueTicket::query()->findOrFail($desk->issue($this->branch, ['name' => 'Rubina', 'services' => ['Brow']]));
        $b = QueueTicket::query()->findOrFail($desk->issue($this->branch, ['name' => 'Zahid', 'priority' => 'vip', 'services' => ['Cut', 'Beard']]));
        $c = QueueTicket::query()->findOrFail($desk->issue($this->branch, ['name' => 'Nana', 'priority' => 'elder']));

        $this->assertSame(['W-01', 'W-02', 'W-03'], [$a->token(), $b->token(), $c->token()]);
        $this->assertSame(['W-02', 'W-03', 'W-01'], array_map(fn (array $t) => QueueEngine::token($t['number']), $desk->waiting($this->branch)));
        $this->assertSame('Cut + Beard', $b->servicesText());

        $this->get(route('beauty.queue.index'))->assertOk()->assertSee('data-queue-waiting', false)->assertSee('W-02');
    }

    public function test_calling_texts_the_phone_and_leaving_is_counted_as_lost(): void
    {
        $desk = app(QueueEngine::class);
        $t = QueueTicket::query()->findOrFail($desk->issue($this->branch, ['name' => 'Zahid', 'phone' => '01711-000000']));

        // ⛔ ডিফল্টে স্বয়ংক্রিয় SMS বন্ধ (মালিকের নিয়ম) — ডাকলেও কিছু যায় না
        $quiet = QueueTicket::query()->findOrFail($desk->issue($this->branch, ['name' => 'Quiet', 'phone' => '01711-000001']));
        $this->post(route('beauty.queue.call', $quiet->public_id), ['station' => 'Chair 1'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sms_outbox', ['source' => 'beauty.queue']);

        app(SettingsService::class)->set('beauty.queue_sms', true);
        $this->post(route('beauty.queue.call', $t->public_id), ['station' => 'Chair 3'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sms_outbox', ['phone' => '01711000000', 'source' => 'beauty.queue', 'source_id' => $t->id]);

        $this->post(route('beauty.queue.finish', $t->public_id))->assertSessionHasErrors('state');
        $this->post(route('beauty.queue.serve', $t->public_id))->assertSessionHasNoErrors();
        $this->post(route('beauty.queue.finish', $t->public_id))->assertSessionHasNoErrors();
        $this->assertSame(QueueTicket::DONE, $t->fresh()->state);

        $gone = $desk->issue($this->branch, ['name' => 'Late']);
        $this->post(route('beauty.queue.leave', QueueTicket::query()->findOrFail($gone)->public_id), ['reason' => 'late'])->assertSessionHasNoErrors();
        // ⓘ Quiet-কে ডাকা হয়েছে, চেয়ারে বসেনি — এখনও অপেক্ষায় গোনা (bq2, 20 Dec 2026)
        $this->assertSame(QueueTicket::CALLED, $quiet->fresh()->state);
        $this->assertSame(['waiting' => 1, 'serving' => 0, 'done' => 1, 'left' => 1], array_slice($desk->stats($this->branch), 0, 4));
    }

    public function test_the_tv_shows_numbers_only_and_wants_the_key(): void
    {
        app(QueueEngine::class)->issue($this->branch, ['name' => 'Secret Name', 'phone' => '01711000001']);
        $token = 'k'.str_repeat('x', 39);
        app(SettingsService::class)->set('beauty.queue_token', $token);
        $code = strtolower($this->company->code);

        $this->assertAuthenticated();
        $this->get(route('beauty.queue.tv', ['company' => $code, 'branch' => $this->branch, 'token' => $token]))->assertOk()
            ->assertSee('W-01')->assertDontSee('Secret Name')->assertDontSee('01711000001');
        $this->assertAuthenticated(); // ⛔ GET-এ লগআউট নয় — যেকোনো পাতায় লিংক বসিয়ে কর্মীদের বের করা যেত (Tab3-এর review)
        // BeautyQueueScreenDoor: a wrong key, or the old key after a new one, opens nothing
        $this->get(route('beauty.queue.tv', ['company' => $code, 'branch' => $this->branch, 'token' => 'wrong']))->assertNotFound();
        app(SettingsService::class)->set('beauty.queue_token', 'n'.str_repeat('y', 39));
        $this->get(route('beauty.queue.tv', ['company' => $code, 'branch' => $this->branch, 'token' => $token]))->assertNotFound();
        $this->get(route('beauty.queue.join', ['company' => $code, 'branch' => $this->branch, 'token' => $token]))->assertNotFound();
    }

    public function test_the_guest_sees_her_own_token_only_by_its_public_id(): void
    {
        $ticket = QueueTicket::query()->findOrFail(app(QueueEngine::class)->issue($this->branch, ['name' => 'Secret Name', 'phone' => '01711000003']));
        $code = strtolower($this->company->code);
        auth()->logout();

        $this->get(route('beauty.queue.mine', ['company' => $code, 'ticket' => $ticket->public_id]))->assertOk()->assertDontSee('Secret Name');
        // BeautyQueueTicketDoor: a made-up id or the row number opens nothing
        $this->get(route('beauty.queue.mine', ['company' => $code, 'ticket' => (string) \Illuminate\Support\Str::uuid7()]))->assertNotFound();
        $this->get(route('beauty.queue.mine', ['company' => $code, 'ticket' => (string) $ticket->id]))->assertNotFound();
    }

    public function test_one_phone_takes_at_most_three_tokens_a_day_from_the_door(): void
    {
        $desk = app(QueueEngine::class);
        for ($i = 0; $i < 3; $i++) {
            $desk->issue($this->branch, ['name' => 'Guest', 'phone' => '01711000002'], 'qr');
        }

        $this->expectException(QueueRefused::class);
        $desk->issue($this->branch, ['name' => 'Guest', 'phone' => '01711000002'], 'qr');
    }
}
