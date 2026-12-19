<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Core\Support\NotificationKinds;
use App\Models\Company;
use App\Models\Notification;
use App\Models\User;
use App\Modules\Crm\Models\DeskSetting;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketEscalation;
use App\Modules\Crm\Services\AngerWatch;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৬ — রাগ বাড়লে সতর্কতা ([[AngerWatch]])।
 *
 * ⛔ যা ধরে: মেটানো টিকিট আবার খুললে সিঁড়ির খাতায় কারণসহ এক সারি, টিকিট এক ধাপ উপরে, তত্ত্বাবধায়কের ঘণ্টিতে নোটিশ — দ্বিতীয়বার
 *   খুললে আবার নয়; শব্দ-তালিকার শব্দ ধরা পড়ে (বড়-ছোট হাতের তফাত নেই), তালিকা খালি হলে নিয়ম ঘুমায়; বারবার লেখার নিয়ম ০-তে ঘুমায়,
 *   চালু করলে তৃতীয় লেখায় জাগে; নোটিশের ধরন খাতায় চেনা।
 */
final class AnAngryCustomerIsSeenEarlyTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private User $boss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->orderBy('id')->firstOrFail();
        if ($this->customer->branch_id === null) {
            $this->customer->forceFill(['branch_id' => $this->company->defaultBranch()?->id])->saveQuietly();
        }
        $this->boss = User::factory()->create(['email' => 'boss@desk.test', 'is_active' => true]);
        $this->boss->companies()->attach($this->company->id, ['is_active' => true]);
    }

    private function rules(int $count = 0, ?string $words = null): void
    {
        DeskSetting::query()->updateOrCreate(['company_id' => $this->company->id], ['warn_percent' => 75, 'supervisor_user_id' => $this->boss->id,
            'skill_wait_minutes' => 30, 'anger_repeat_count' => $count, 'anger_repeat_days' => 2, 'anger_words' => $words]);
    }

    private function open(string $subject = 'Bill is wrong'): Ticket
    {
        return app(TicketDesk::class)->open($this->company->id, ['customer_id' => $this->customer->id, 'subject' => $subject, 'priority' => 'normal']);
    }

    /** @return list<string> */
    private function levels(Ticket $ticket): array
    {
        return TicketEscalation::query()->where('ticket_id', $ticket->id)->orderBy('id')->pluck('level')->all();
    }

    public function test_a_settled_ticket_opened_again_is_raised_once_and_the_supervisor_is_told(): void
    {
        $this->rules();
        $desk = app(TicketDesk::class);
        $ticket = $this->open();
        $desk->change($ticket, ['status' => 'resolved']);

        $desk->customerSays($ticket->fresh(), 'It broke again');
        $this->assertSame(['anger_reopened'], $this->levels($ticket));
        $this->assertSame('high', $ticket->fresh()->priority);
        $this->assertSame(1, Notification::query()->where('user_id', $this->boss->id)->where('type', 'crm.ticket_anger')->count());

        $desk->change($ticket->fresh(), ['status' => 'resolved']);
        $desk->change($ticket->fresh(), ['status' => 'in_progress']);
        $this->assertSame(['anger_reopened'], $this->levels($ticket), 'one rule, one row, once per ticket');
        $this->assertSame('high', $ticket->fresh()->priority);
        $this->assertTrue(NotificationKinds::knows('crm.ticket_anger'));
    }

    public function test_a_word_from_the_companys_list_is_caught_and_an_empty_list_sleeps(): void
    {
        $this->rules(0, '');
        $quiet = $this->open('I will go to the CONSUMER COURT');
        $this->assertSame([], $this->levels($quiet));

        $this->rules(0, "fraud, consumer court\nমামলা");
        $loud = $this->open('I will go to the Consumer Court');
        $this->assertSame(['anger_word'], $this->levels($loud));
        $this->assertSame('consumer court', TicketEscalation::query()->where('ticket_id', $loud->id)->value('reason'));
        $this->assertSame('মামলা', app(AngerWatch::class)->wordIn('মামলা করব', "fraud, মামলা"));
    }

    public function test_writing_again_and_again_sleeps_at_zero_and_wakes_at_the_third_time(): void
    {
        $this->rules(0);
        $first = $this->open('One');
        app(TicketDesk::class)->customerSays($first, 'Any news?');
        app(TicketDesk::class)->customerSays($first->fresh(), 'Hello?');
        $this->assertSame([], $this->levels($first));

        $this->rules(3);
        $second = $this->open('Two');
        $this->assertSame(['anger_repeat'], $this->levels($second));
        $this->assertNotNull(Notification::query()->where('user_id', $this->boss->id)->where('type', 'crm.ticket_anger')->first());

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(5));
        \Illuminate\Support\Carbon::setTestNow(CarbonImmutable::now());
        $third = $this->open('Three, much later');
        $this->assertSame([], $this->levels($third), 'old writing falls out of the window');
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
    }
}
