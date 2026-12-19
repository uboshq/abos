<?php

declare(strict_types=1);

namespace App\Modules\Crm\Demo;

use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Models\CannedReply;
use App\Modules\Crm\Models\Contact;
use App\Modules\Crm\Models\Event;
use App\Modules\Crm\Models\ForecastCall;
use App\Modules\Crm\Models\KbArticle;
use App\Modules\Crm\Models\Segment;
use App\Modules\Crm\Models\SocialPost;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\WebForm;
use App\Modules\Crm\Services\Activities;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\Contacts;
use App\Modules\Crm\Services\Events;
use App\Modules\Crm\Services\Forecasts;
use App\Modules\Crm\Services\Inbox;
use App\Modules\Crm\Services\Knowledge;
use App\Modules\Crm\Services\Segments;
use App\Modules\Crm\Services\SocialPosts;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Services\WebForms;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use App\Modules\Sales\Services\LeadService;
use App\Modules\Sales\Services\OpportunityService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * A sample CRM in a DEMO company (CO, 20 Dec 2026 - the demo walk found every CRM list of DEM empty): leads in every state, deals
 *   in every pipeline stage, the people at two leads, calls / meetings / to-dos, a forecast call, help-desk tickets, help articles,
 *   saved replies, a hand-picked segment, a campaign draft, a social post draft, an event and a web form.
 *
 * Through the real paths: [[LeadService::create()]] and [[OpportunityService::create()]] (Sales' own services - Sales code is not
 *   touched), [[Contacts::save()]], [[Activities]], [[Forecasts::call()]], [[TicketDesk]], [[Knowledge]], [[Inbox::saveCanned()]],
 *   [[Segments]], [[Campaigns::draft()]], [[SocialPosts::create()]], [[Events::create()]], [[WebForms::create()]].
 *
 * ⛔ Nothing goes out, now or later:
 *   - the campaign and the social post stay DRAFTS (never submitted, so never signed, sent or posted);
 *   - the event takes no registrations (registering texts a ticket); the web form takes no entries;
 *   - no survey is made: CSAT/NPS are off unless the owner switches them on ([[Surveys::settings()]]), and a made survey link is
 *     what the nightly run texts;
 *   - every sample phone starts 010 - not a mobile number, no SMS path accepts it; tickets carry a 010 number, not a customer;
 *   - no workflow is written, so no rule can text anyone; no user is made - the company's own people own the work.
 *
 * Safe to run again: rows looked up by name / subject / phone first, one transaction, MARK written last; the company guard is the
 *   caller's ([[\App\Console\Commands\CrmDemo]]).
 */
final class CrmDemoSeeder
{
    public const MARK = 'crm.demo_seeded_at';

    /** n => [shop, person, phone, source, status, value, note]; ⓘ phones start 010 */
    private const LEADS = [
        1 => ['Shapla Traders', 'Mizanur Rahman', '01000660101', 'field_visit', Lead::NEW, '45000', 'Wants a price list for the new shop'],
        2 => ['Meghna Pharmacy', 'Farhana Yasmin', '01000660102', 'referral', Lead::CONTACTED, '80000', 'Sent by an old customer; called once'],
        3 => ['Rupali Super Shop', 'Anwar Hossain', '01000660103', 'phone_call', Lead::QUALIFIED, '150000', 'Has the budget, decides alone'],
        4 => ['Bismillah Store', 'Kamal Uddin', '01000660104', 'walk_in', Lead::QUALIFIED, '30000', 'Came to the counter twice'],
        5 => ['Nabil Enterprise', 'Sohel Rana', '01000660105', 'web_form', Lead::NEW, '60000', 'Asked for a call back on the web form'],
        6 => ['Sonar Bangla Mart', 'Jahid Hasan', '01000660106', 'business_card', Lead::LOST, '25000', 'Met at the trade fair'],
    ];

    /** stage code => [title, party (lead n or customer i), value, close in days, note] */
    private const DEALS = [
        'PROS' => ['Opening stock for a new shop', 'lead:3', '150000', 30, 'First talk done'],
        'PROP' => ['Monthly supply - quarter one', 'customer:0', '240000', 20, 'Price sheet sent'],
        'NEGO' => ['Yearly rate contract', 'customer:1', '520000', 10, 'Asks two percent more off'],
        'WON' => ['Eid stock order', 'customer:2', '180000', 0, 'Signed and delivered'],
        'LOST' => ['Cold drinks for summer', 'customer:3', '90000', 0, 'Went with a cheaper supplier'],
    ];

    private int $short = 0;

    /** @var array<int, Lead> */
    private array $leads = [];

    public function __construct(private readonly SettingsService $settings) {}

    /** @return array{done: bool, made: array<string, int>, short: int} */
    public function run(Company $company, User $by): array
    {
        if (filled($this->settings->get(self::MARK))) {
            return ['done' => false, 'made' => [], 'short' => 0];
        }

        return DB::transaction(function () use ($company, $by): array {
            $companyId = (int) $company->id;
            $branchId = (int) (CompanyContext::branchId() ?? $company->defaultBranch()?->id);
            // ⓘ this branch's customers first, then the company's (branch empty or another branch) - only the branch's found none in
            //   a company whose customers sit elsewhere and four deals were skipped (Mac bq5, 20 Dec 2026); never the walk-in customer
            $walkIn = (int) app(SettingsService::class)->get('sales.walkin_customer_id');
            $customers = Customer::query()->where('is_active', true)->whereKeyNot($walkIn)
                ->orderByRaw('CASE WHEN branch_id = ? THEN 0 WHEN branch_id IS NULL THEN 1 ELSE 2 END', [$branchId])->orderBy('id')
                ->limit(6)->get()->values();

            $made = [
                'leads' => $this->leads($by, $branchId),
                'people' => $this->people($by),
                'deals' => $this->deals($by, $customers->all()),
                'activities' => $this->activities($by, $customers->all()),
                'forecast' => $this->forecast($companyId, $by),
                'tickets' => $this->tickets($companyId, $branchId, $by),
                'articles' => $this->articles($companyId, $by),
                'saved_replies' => $this->saved($companyId),
                'segment' => $this->segment($companyId, $by, $customers->pluck('id')->map(fn ($id) => (int) $id)->all()),
                'campaign_draft' => $this->campaign($companyId, $branchId, $by),
                'social_draft' => $this->social($companyId, $branchId, $by),
                'event' => $this->event($companyId, $branchId, $by),
                'web_form' => $this->webForm($companyId, $branchId, $by),
            ];
            $this->settings->set(self::MARK, now()->toIso8601String());

            return ['done' => true, 'made' => $made, 'short' => $this->short];
        });
    }

    private function leads(User $by, int $branchId): int
    {
        foreach (self::LEADS as $n => [$name, $person, $phone, $source, $status, $value, $note]) {
            $this->leads[$n] = Lead::query()->where('phone', $phone)->first() ?? $this->tried(fn () => app(LeadService::class)->create([
                'name' => $name, 'contact_person' => $person, 'phone' => $phone, 'source' => $source, 'status' => $status,
                'lost_reason' => $status === Lead::LOST ? 'Buys from his cousin\'s depot' : null, 'notes' => $note,
                'expected_value' => $value, 'branch_id' => $branchId, 'owner_user_id' => $by->id,
                'has_budget' => $n === 3, 'is_decision_maker' => $n === 3, 'has_need' => $n !== 6,
            ], $by));
        }
        $this->leads = array_filter($this->leads);

        return count($this->leads);
    }

    /** the people at two leads - the one who decides and the one who orders */
    private function people(User $by): int
    {
        $rows = [
            1 => [['Mizanur Rahman', 'Owner', '01000660101'], ['Rashida Begum', 'Shop manager', '01000660111']],
            3 => [['Anwar Hossain', 'Owner', '01000660103'], ['Tareq Aziz', 'Store keeper', '01000660113']],
        ];
        foreach ($rows as $n => $people) {
            $lead = $this->leads[$n] ?? null;
            if ($lead === null) {
                continue;
            }
            foreach ($people as $i => [$name, $title, $phone]) {
                if (! Contact::query()->where('lead_id', $lead->id)->where('name', $name)->exists()) {
                    $this->tried(fn () => app(Contacts::class)->save($by, null, $lead, ['name' => $name, 'job_title' => $title, 'phone' => $phone,
                        'influence' => $i === 0 ? 'high' : 'medium', 'is_primary' => $i === 0]));
                }
            }
        }

        return Contact::query()->whereIn('lead_id', array_map(fn (Lead $l) => $l->id, $this->leads))->count();
    }

    /** @param  list<Customer>  $customers */
    private function deals(User $by, array $customers): int
    {
        $service = app(OpportunityService::class);
        $service->ensureStages();
        $count = 0;
        foreach (self::DEALS as $code => [$title, $party, $value, $days, $note]) {
            if (Opportunity::query()->where('title', $title)->exists()) {
                $count++;

                continue;
            }
            $stage = OpportunityStage::query()->active()->where('code', $code)->first();
            [$kind, $at] = explode(':', $party);
            $partyId = $kind === 'lead' ? ($this->leads[(int) $at] ?? null)?->id : ($customers[(int) $at] ?? null)?->id;
            if ($stage === null || $partyId === null) {
                $this->short++;

                continue;
            }
            $made = $this->tried(fn () => $service->create([
                'title' => $title, $kind.'_id' => $partyId, 'stage_id' => $stage->id, 'estimated_value' => $value,
                'expected_close_date' => Carbon::today()->addDays($days)->toDateString(), 'salesperson_user_id' => $by->id,
                'remarks' => $note, 'lost_reason' => $code === 'LOST' ? 'Price - a cheaper supplier' : null,
                'competitor' => $code === 'LOST' ? 'Local wholesaler' : null,
            ], [], $by));
            $count += $made === null ? 0 : 1;
        }

        return $count;
    }

    /** @param  list<Customer>  $customers */
    private function activities(User $by, array $customers): int
    {
        if (Activity::query()->where('subject', 'like', '[demo]%')->exists()) {
            return Activity::query()->where('subject', 'like', '[demo]%')->count();
        }
        $deal = Opportunity::query()->where('title', 'Yearly rate contract')->first();
        $rows = array_filter([
            isset($this->leads[2]) ? ['kind' => 'call', 'call_direction' => 'out', 'lead_id' => $this->leads[2]->id, 'subject' => '[demo] First call to Meghna Pharmacy',
                'due_at' => Carbon::now()->subDay(), 'done' => 'Interested - wants the price list on paper'] : null,
            $deal !== null ? ['kind' => 'meeting', 'opportunity_id' => $deal->id, 'subject' => '[demo] Rate talk with the owner',
                'due_at' => Carbon::tomorrow()->setTime(11, 0), 'duration_minutes' => 45, 'location' => 'Their office'] : null,
            isset($customers[0]) ? ['kind' => 'todo', 'customer_id' => $customers[0]->id, 'subject' => '[demo] Send the new price sheet',
                'due_at' => Carbon::yesterday()->setTime(17, 0)] : null,
            isset($this->leads[4]) ? ['kind' => 'visit', 'lead_id' => $this->leads[4]->id, 'subject' => '[demo] Visit Bismillah Store',
                'due_at' => Carbon::today()->addDays(2)->setTime(15, 0), 'location' => 'Shop'] : null,
            isset($this->leads[5]) ? ['kind' => 'call', 'call_direction' => 'out', 'lead_id' => $this->leads[5]->id, 'subject' => '[demo] Call back the web-form lead',
                'due_at' => Carbon::now()->addHours(2)] : null,
        ]);
        $count = 0;
        foreach ($rows as $row) {
            $done = $row['done'] ?? null;
            unset($row['done']);
            $activity = $this->tried(fn () => app(Activities::class)->schedule([...$row, 'owner_user_id' => $by->id], $by->id));
            if ($activity !== null && $done !== null) {
                app(Activities::class)->complete($activity, $done);
            }
            $count += $activity === null ? 0 : 1;
        }

        return $count;
    }

    /** this month's own call - the number the salesperson stands behind */
    private function forecast(int $companyId, User $by): int
    {
        $month = Carbon::today()->startOfMonth();
        if (ForecastCall::query()->where('subject_user_id', $by->id)->whereDate('month', $month->toDateString())->exists()) {
            return 1;
        }

        return $this->tried(fn () => app(Forecasts::class)->call($companyId, $month->toImmutable(), (int) $by->id, '700000', (int) $by->id, null, 'commit')) === null ? 0 : 1;
    }

    /** help desk: open, answered, waiting on an internal note, resolved - no customer row, a 010 number; the desk's own router hands them out */
    private function tickets(int $companyId, int $branchId, User $by): int
    {
        $rows = [
            ['01000660201', 'Rina Akter', 'Wrong item in the parcel', 'Got 500 ml instead of 1 litre', 'phone', 'high', 'open'],
            ['01000660202', 'Saiful Islam', 'Invoice copy needed', 'Needs last month\'s invoice for his accounts', 'whatsapp', 'normal', 'answered'],
            ['01000660203', 'Laboni Das', 'Delivery came late', 'Promised Monday, came Thursday', 'facebook', 'normal', 'noted'],
            ['01000660204', 'Arif Hossain', 'How to return a damaged pack', 'One carton was wet', 'walk_in', 'low', 'resolved'],
        ];
        $desk = app(TicketDesk::class);
        $count = 0;
        foreach ($rows as [$phone, $name, $subject, $about, $channel, $priority, $end]) {
            $ticket = Ticket::query()->where('contact_mobile', $phone)->where('subject', $subject)->first()
                ?? $this->tried(fn () => $desk->open($companyId, ['branch_id' => $branchId, 'contact_name' => $name, 'contact_mobile' => $phone,
                    'subject' => $subject, 'description' => $about, 'channel' => $channel, 'priority' => $priority], $by->id));
            if ($ticket === null) {
                continue;
            }
            $count++;
            if ($ticket->status !== 'open' || $end === 'open') {
                continue;
            }
            match ($end) {
                'answered' => $desk->reply($ticket, 'Sent the invoice copy to your WhatsApp. Anything else?', false, $by->id),
                'noted' => $desk->reply($ticket, 'Rider was off sick that week - check the route plan.', true, $by->id),
                default => null,
            };
            if ($end === 'resolved') {
                $desk->reply($ticket, 'Please bring the wet carton to any branch; we change it the same day.', false, $by->id);
                $desk->change($ticket->fresh(), ['status' => 'resolved']);
            }
        }

        return $count;
    }

    private function articles(int $companyId, User $by): int
    {
        $rows = [
            ['How to return a damaged item', "Bring the item and its bill to any branch within 7 days.\nWe check it and change it the same day.", 'Returns', true, true],
            ['Delivery times by area', "Inside the city: next day.\nOutside the city: 2 to 4 days by courier.", 'Delivery', true, true],
            ['Desk: what to ask on a late-delivery call', "Ask the order number, the promised day and the area.\nCheck the route plan before answering.", 'Desk', false, false],
        ];
        $kb = app(Knowledge::class);
        foreach ($rows as [$title, $body, $category, $public, $publish]) {
            if (KbArticle::query()->where('title', $title)->exists()) {
                continue;
            }
            $article = $kb->write($companyId, ['title' => $title, 'body' => $body, 'category' => $category, 'for_customers' => $public], $by->id);
            if ($publish) {
                $kb->publish($article);
            }
        }

        return KbArticle::query()->whereIn('title', array_column($rows, 0))->count();
    }

    private function saved(int $companyId): int
    {
        $rows = [
            ['thanks', 'Thank you', 'Thank you for telling us. We are on it and will call you today.', 'General'],
            ['invoice', 'Invoice copy', 'We have sent the invoice copy. Please check and tell us if anything is missing.', 'Billing'],
            ['late', 'Late delivery', 'Sorry for the delay. Your parcel is with the rider and will reach you today.', 'Delivery'],
        ];
        foreach ($rows as [$shortcut, $title, $body, $category]) {
            if (! CannedReply::query()->where('shortcut', $shortcut)->exists()) {
                $this->tried(fn () => app(Inbox::class)->saveCanned($companyId, ['shortcut' => $shortcut, 'title' => $title, 'body' => $body,
                    'category' => $category, 'owner_user_id' => null, 'is_active' => true]));
            }
        }

        return CannedReply::query()->whereIn('shortcut', array_column($rows, 0))->count();
    }

    /** @param  list<int>  $customerIds */
    private function segment(int $companyId, User $by, array $customerIds): int
    {
        $name = 'Regular shops (demo)';
        $segment = Segment::query()->where('name', $name)->first();
        if ($segment === null) {
            $segment = app(Segments::class)->save($companyId, $name, 'static', [], $by->id);
            if ($customerIds !== []) {
                app(Segments::class)->add($segment, $customerIds);
            }
        }

        return 1;
    }

    /** a draft only - never submitted, so it is never signed or sent */
    private function campaign(int $companyId, int $branchId, User $by): int
    {
        $segment = Segment::query()->where('name', 'Regular shops (demo)')->first();
        $name = 'Winter offer (draft)';
        if ($segment === null || Campaign::query()->where('name', $name)->exists()) {
            return $segment === null ? 0 : 1;
        }

        return $this->tried(fn () => app(Campaigns::class)->draft($companyId, ['branch_id' => $branchId, 'segment_id' => $segment->id, 'name' => $name,
            'road' => 'sms', 'body' => 'Winter offer: 5% off on orders above 10,000 till the month end.'], $by->id)) === null ? 0 : 1;
    }

    /** a draft only - never submitted, so never posted */
    private function social(int $companyId, int $branchId, User $by): int
    {
        $message = 'New stock is in: winter care range, now at all branches.';
        if (SocialPost::query()->where('message', $message)->exists()) {
            return 1;
        }

        return $this->tried(fn () => app(SocialPosts::class)->create($companyId, $branchId, ['network' => 'facebook', 'message' => $message], (int) $by->id)) === null ? 0 : 1;
    }

    /** an open event with seats - nobody registered (registering texts a ticket) */
    private function event(int $companyId, int $branchId, User $by): int
    {
        $title = 'Retailer meet - new season range';
        if (Event::query()->where('title', $title)->exists()) {
            return 1;
        }
        $start = Carbon::today()->addDays(14)->setTime(16, 0);

        return $this->tried(fn () => app(Events::class)->create($companyId, $branchId, ['title' => $title, 'about' => 'See the new range, meet the team, place early orders.',
            'starts_at' => $start->toDateTimeString(), 'ends_at' => $start->copy()->addHours(2)->toDateTimeString(), 'place' => 'Head office hall',
            'seats' => 40, 'owner_user_id' => $by->id], (int) $by->id)) === null ? 0 : 1;
    }

    /** a web form ready to take enquiries - no entry is sent to it */
    private function webForm(int $companyId, int $branchId, User $by): int
    {
        $name = 'Become a retailer';
        if (WebForm::query()->where('name', $name)->exists()) {
            return 1;
        }

        return $this->tried(fn () => app(WebForms::class)->create($companyId, ['branch_id' => $branchId, 'name' => $name, 'owner_user_id' => $by->id,
            'thank_you' => 'Thank you - our sales team will call you.', 'per_hour_limit' => 5])) === null ? 0 : 1;
    }

    /**
     * One step; a company rule that says no (a signature, a stage gate, a record rule) leaves that row out and is counted.
     *
     * @template T
     *
     * @param  callable(): T  $step
     * @return T|null
     */
    private function tried(callable $step): mixed
    {
        try {
            return DB::transaction(fn () => $step());
        } catch (HeldForApproval|ValidationException|InvalidArgumentException|LogicException) {
            $this->short++;

            return null;
        }
    }
}
