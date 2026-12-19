<?php

declare(strict_types=1);

namespace App\Modules\Service\Demo;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\Equipment;
use App\Modules\Service\Models\Estimate;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Loaner;
use App\Modules\Service\Models\PriceItem;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\ContractService;
use App\Modules\Service\Services\JobBilling;
use App\Modules\Service\Services\JobCardService;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A sample repair shop in a DEMO company (CO, 20 Dec 2026 - the demo walk found all 77 service screens empty): technicians,
 *   a repair price list, an estimate, loaner phones, two customer machines, a draft service contract, and eight job cards in
 *   every state - received, with a technician, waiting for the customer's yes, in repair, ready, ready with its bill held at
 *   the counter, declined by the customer, cancelled.
 *
 * Through the real paths: [[JobCardService::receive()]], [[JobWorkflow]] (assign, quote, consent, move), [[JobBilling::bill()]]
 *   (a bill parked at the counter - no money moves until the counter takes it), [[ContractService::save()]] (a draft, never
 *   activated - activating bills). Set-up rows (technicians, price items, loaners, machines, the estimate) are plain rows, as
 *   their own screens save them. Labour-only quotes, so no stock is held.
 *
 * ⛔ No SMS can go, now or later: every sample phone starts 010 - not a mobile number, so [[\App\Core\Services\PartyMessages::phone()]]
 *   gives null and no intake, progress, ready, late or reminder text is ever queued. No mail. No user is made: the technicians
 *   are the company's own people (one to three of them).
 *
 * Safe to run again: rows looked up by name / note / problem text, one transaction, MARK written last; the company guard is the
 *   caller's ([[\App\Console\Commands\ServiceDemo]]).
 */
final class ServiceDemoSeeder
{
    public const MARK = 'service.demo_seeded_at';

    private const TAG = '[demo]';

    /** name => [device type, fault, labour, minutes, warranty days] */
    private const PRICES = [
        'Phone screen fitting' => ['phone', 'Broken screen', '800', 45, 90],
        'Phone battery fitting' => ['phone', 'Battery drains fast', '400', 30, 90],
        'Charging port cleaning' => ['phone', 'Does not charge', '300', 20, 30],
        'Laptop keyboard fitting' => ['laptop', 'Keys not working', '1200', 60, 90],
        'Laptop software reinstall' => ['laptop', 'Slow or will not start', '1500', 90, 30],
    ];

    /**
     * n => [customer, phone, device, brand, model, problem, end state, quote line or null]
     * ⓘ phones start 010 - no SMS path accepts them
     * ⓘ no serial / IMEI given, so the warranty check names the intake kind itself (a walk-in device: paid outside work)
     */
    private const JOBS = [
        1 => ['Nusrat Jahan', '01000550101', 'phone', 'Samsung', 'Galaxy A54', 'Screen cracked after a fall', 'received', null],
        2 => ['Habib Rahman', '01000550102', 'phone', 'Xiaomi', 'Redmi Note 12', 'Battery drains by noon', 'diagnosing', null],
        3 => ['Tania Akter', '01000550103', 'laptop', 'HP', 'ProBook 450', 'Several keys do not type', 'awaiting_consent', 'Laptop keyboard fitting'],
        4 => ['Rakib Hasan', '01000550104', 'phone', 'Apple', 'iPhone 12', 'Phone does not charge', 'in_repair', 'Charging port cleaning'],
        5 => ['Sumi Das', '01000550105', 'laptop', 'Lenovo', 'IdeaPad 3', 'Very slow, freezes at start', 'ready', 'Laptop software reinstall'],
        6 => ['Jamal Uddin', '01000550106', 'phone', 'Samsung', 'Galaxy M14', 'Battery swollen', 'billed', 'Phone battery fitting'],
        7 => ['Ruma Begum', '01000550107', 'phone', 'Oppo', 'A78', 'Screen lines after water splash', 'declined', 'Phone screen fitting'],
        8 => ['Kabir Hossain', '01000550108', 'tablet', 'Lenovo', 'Tab M10', 'Customer will buy a new one', 'cancelled', null],
    ];

    private array $technicians = [];

    /** @var array<string, PriceItem> */
    private array $prices = [];

    /** jobs that stayed earlier than planned (a signature the company asks for, or a counter that refused the held bill) */
    private int $short = 0;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly JobCardService $jobs,
        private readonly JobWorkflow $flow,
    ) {}

    /** @return array{done: bool, made: array<string, int>, short: int} */
    public function run(Company $company, User $by): array
    {
        if (filled($this->settings->get(self::MARK))) {
            return ['done' => false, 'made' => [], 'short' => 0];
        }

        return DB::transaction(function () use ($company): array {
            $made = [
                'technicians' => $this->technicians($company),
                'prices' => $this->prices(),
                'loaners' => $this->loaners(),
                'machines' => $this->machines(),
                'estimate' => $this->estimate(),
                'contract' => $this->contract(),
                'jobs' => $this->jobCards(),
            ];
            $this->settings->set(self::MARK, now()->toIso8601String());

            return ['done' => true, 'made' => $made, 'short' => $this->short];
        });
    }

    /** the company's own people, up to three - no user is made */
    private function technicians(Company $company): int
    {
        $skills = [['phone', 'screen', 'battery'], ['laptop', 'software'], ['phone', 'tablet', 'board_level']];
        $users = $company->users()->wherePivot('is_active', true)->orderBy('users.id')->limit(3)->get();

        foreach ($users->values() as $i => $user) {
            $this->technicians[] = Technician::query()->firstOrCreate(['user_id' => $user->id], [
                'branch_id' => CompanyContext::branchId(), 'skills' => $skills[$i], 'grade' => $i === 0 ? 'senior' : 'standard',
                'bench' => 'Bench '.($i + 1), 'daily_target' => 6, 'is_active' => true, 'created_by' => auth()->id(),
            ]);
        }

        return count($this->technicians);
    }

    private function prices(): int
    {
        foreach (self::PRICES as $name => [$type, $fault, $labour, $minutes, $warranty]) {
            $this->prices[$name] = PriceItem::query()->firstOrCreate(['name' => $name], [
                'device_type' => $type, 'fault' => $fault, 'labour_price' => $labour, 'minutes' => $minutes,
                'warranty_days' => $warranty, 'is_active' => true, 'created_by' => auth()->id(),
            ]);
        }

        return count($this->prices);
    }

    private function loaners(): int
    {
        foreach (['Loaner phone 1 (Android)' => '500', 'Loaner phone 2 (Android)' => '500'] as $name => $deposit) {
            Loaner::query()->firstOrCreate(['name' => $name], ['branch_id' => CompanyContext::branchId(), 'status' => Loaner::AVAILABLE,
                'condition_note' => 'Good, small scratch on the back', 'deposit_amount' => $deposit, 'created_by' => auth()->id()]);
        }

        return Loaner::query()->where('name', 'like', 'Loaner phone %')->count();
    }

    /** two machines at customers' places, each with its next service day */
    private function machines(): int
    {
        $rows = [
            'Office water purifier' => ['Green Valley School', '01000550201', 'PureIt', 'Classic 23L', 'Staff room, ground floor', 6],
            'Split air conditioner' => ['Rahman Textiles', '01000550202', 'Gree', '1.5 ton', 'Owner\'s office, 3rd floor', 4],
        ];

        foreach ($rows as $name => [$customer, $phone, $brand, $model, $place, $months]) {
            if (Equipment::query()->where('name', $name)->where('customer_name', $customer)->exists()) {
                continue;
            }
            $installed = Carbon::today()->subMonths($months + 1);
            Equipment::query()->create(['customer_name' => $customer, 'customer_phone' => $phone, 'name' => $name, 'brand' => $brand,
                'model' => $model, 'location' => $place, 'installed_on' => $installed, 'interval_months' => $months,
                'next_service_on' => Equipment::nextFrom(Carbon::today(), $months), 'note' => self::TAG, 'is_active' => true,
                'created_by' => auth()->id()]);
        }

        return Equipment::query()->where('note', self::TAG)->count();
    }

    /** a price told before any job - as the estimate screen writes it */
    private function estimate(): int
    {
        if (Estimate::query()->where('customer_phone', '01000550301')->exists()) {
            return 0;
        }
        $item = $this->prices['Phone screen fitting'];
        $lines = [['description' => (string) $item->name, 'amount' => (string) $item->labour_price], ['description' => 'Screen (original)', 'amount' => '3500']];
        $days = (int) $this->settings->get('service.quote_valid_days', 7);
        $estimate = Estimate::query()->create(['customer_name' => 'Mahmud Hasan', 'customer_phone' => '01000550301', 'device_type' => 'phone',
            'brand' => 'Samsung', 'model' => 'Galaxy S21', 'problem' => 'Asks the price of a new screen', 'branch_id' => CompanyContext::branchId(),
            'lines' => $lines, 'total' => array_reduce($lines, fn (string $s, array $l) => bcadd($s, $l['amount'], 4), '0'),
            'valid_until' => $days > 0 ? Carbon::today()->addDays($days) : null, 'created_by' => auth()->id()]);
        $estimate->forceFill(['document_no' => 'EST-'.str_pad((string) $estimate->id, 6, '0', STR_PAD_LEFT)])->save();

        return 1;
    }

    /** a yearly maintenance contract, kept as a draft (activating it bills the customer) - only on a customer already in the branch */
    private function contract(): int
    {
        // ⓘ a customer of this branch or of the whole company (branch empty - the demo businesses' customers, 20 Dec 2026); an office
        //   buyer first (the largest credit), not the walk-in customer
        $customer = Customer::query()->where(fn ($q) => $q->where('branch_id', CompanyContext::branchId())->orWhereNull('branch_id'))
            ->where('is_active', true)->orderByDesc('credit_limit')->orderBy('id')->first();
        if ($customer === null || Contract::query()->where('title', 'Yearly care - office phones')->exists()) {
            return 0;
        }
        try {
            app(ContractService::class)->save(null, ['kind' => Contract::AMC, 'customer_id' => $customer->id, 'title' => 'Yearly care - office phones',
                'starts_on' => Carbon::today()->toDateString(), 'ends_on' => Carbon::today()->addYear()->subDay()->toDateString(), 'price' => '12000',
                'covers' => Contract::LABOUR, 'visits_per_year' => 4, 'terms' => 'Labour on all covered phones; parts billed at the shop price.'], [
                    ['code' => 'DEMO-SN-0001', 'device_type' => 'phone', 'brand' => 'Samsung', 'model' => 'Galaxy A34', 'location' => 'Front desk'],
                    ['code' => 'DEMO-SN-0002', 'device_type' => 'phone', 'brand' => 'Samsung', 'model' => 'Galaxy A34', 'location' => 'Accounts'],
                ]);
        } catch (HeldForApproval|ValidationException) {
            $this->short++; // ⓘ a rule of this company says no - the shop shows without a contract

            return 0;
        }

        return 1;
    }

    private function jobCards(): int
    {
        $count = 0;

        foreach (self::JOBS as $n => [$name, $phone, $type, $brand, $model, $problem, $end, $priceName]) {
            $job = JobCard::query()->where('customer_phone', $phone)->where('problem', $problem)->first()
                ?? $this->jobs->receive(['customer_name' => $name, 'customer_phone' => $phone, 'device_type' => $type, 'brand' => $brand,
                    'model' => $model, 'problem' => $problem, 'promised_on' => Carbon::today()->addDays(3)->toDateString(),
                    'accessories' => [], 'conditions' => [], 'pre_checks' => []]);
            $count++;

            try {
                $this->carry($job->fresh(), $n, $end, $priceName === null ? null : $this->prices[$priceName]);
            } catch (HeldForApproval|ValidationException) {
                // ⓘ a step the company signs, or a counter rule that says no: the job stays where it is - a real state worth showing
                $this->short++;
            }
        }

        return $count;
    }

    /** moves one job on from the state it is in to the state it should show */
    private function carry(JobCard $job, int $n, string $end, ?PriceItem $price): void
    {
        if ($end === 'received' || in_array($job->status, [JobCard::DELIVERED, JobCard::CANCELLED], true)) {
            return;
        }
        if ($end === 'cancelled') {
            if ($job->status === JobCard::RECEIVED) {
                $this->flow->move($job, JobCard::CANCELLED, 'Customer will buy a new one - device handed back unopened');
            }

            return;
        }
        if ($job->status === JobCard::RECEIVED && $this->technicians !== []) {
            $job = $this->flow->assign($job, $this->technicians[$n % count($this->technicians)]);
        }
        if ($end === 'diagnosing' || $price === null || $job->status === JobCard::READY) {
            $this->bill($job, $end);

            return;
        }
        if ($job->status === JobCard::DIAGNOSING) {
            $job = $this->flow->quote($job, 'Checked: '.$price->fault, null, [[
                'kind' => QuoteLine::LABOUR, 'description' => (string) $price->name, 'qty' => '1', 'unit_price' => (string) $price->labour_price,
                'price_item_id' => $price->id,
            ]]);
        }
        if ($end === 'awaiting_consent' || $job->status !== JobCard::AWAITING_CONSENT) {
            return;
        }
        $job = $this->flow->consent($job, $end !== 'declined', 'phone', $end === 'declined' ? 'Too costly - will think about it' : 'Said yes on the phone');
        if ($end === 'declined' || $end === 'in_repair' || $job->status !== JobCard::IN_REPAIR) {
            return;
        }
        $checks = array_fill_keys($job->checksFor(), 'ok');
        $job = $this->flow->move($job, JobCard::READY, 'Repaired and tested', JobCard::REPAIRED, $checks);
        $this->bill($job, $end);
    }

    /** the one "billed" job: its bill is parked at the counter (no money until the counter takes it) */
    private function bill(JobCard $job, string $end): void
    {
        if ($end !== 'billed' || $job->status !== JobCard::READY || $job->sales_invoice_id !== null) {
            return;
        }
        $warehouse = Warehouse::query()->withoutGlobalScopes(['user-warehouse', Warehouse::VIEWED_BRANCH])->where('branch_id', $job->branch_id)
            ->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();
        if ($warehouse !== null) {
            // ⓘ the bill carries the job's own customer, opened by phone as the counter would - on the walk-in customer (limit 0) the
            //   parked bill held his credit and stopped the file's cash sales to him (Tab2, mgo run 2, 20 Dec 2026)
            $customerId = app(CustomerByPhone::class)->forPhone((int) CompanyContext::id(), (string) $job->customer_phone, (string) $job->customer_name,
                (int) $job->branch_id);
            Customer::query()->whereKey($customerId)->where('credit_limit', '<', '5000')->update(['credit_limit' => '5000']);
            $job->forceFill(['customer_id' => $customerId])->save();
            app(JobBilling::class)->bill($job->fresh(), (int) $warehouse->id);
        }
    }
}
