<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Services\JobParts;
use App\Modules\Service\Services\JobWorkflow;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * ⭐ দুই কাজ একই মুহূর্তে শেষ মাল ধরে — [[JobParts::reserve()]] (সার্ভিস ধাপ ৩, ৬খ)।
 *
 * ⓘ দৃশ্য: কাজ ক-এর "হ্যাঁ"-র লেনদেন গুদামে কত আছে পড়ল (প্রথম `floor_change`-এর যোগফল)। ঠিক তখন আরেক সংযোগে কাজ খ
 *   ১টা ধরে কমিট করে। তারপর ক তার পড়া সংখ্যা ধরে ধরে।
 * ⛔ তালা না থাকলে ক পুরনো সংখ্যায় সবটা ধরে — বিক্রয়যোগ্য ঋণাত্মক, দুই কাজ মিলে মজুদের বেশি ধরা।
 * ⭐ তালা থাকলে খ ক-এর কমিট পর্যন্ত আটকে থাকে (এখানে ১ সেকেন্ডে সময় পার), অথবা খ ঘাটতি পায় — দুই পথেই মাল ঋণাত্মক নয়।
 *
 * ⓘ দুই সংযোগই READ COMMITTED: InnoDB-র ফাঁক-তালা (gap lock) অ্যাপের নিজের তালার কাজ ঢেকে দিত, অথবা ডেডলকে শেষ হত —
 *   এখানে মাপা হয় অ্যাপ নিজে তালা দেয় কি না।
 *
 * ভাঙার উপায়: আজকের কোডেই লাল — `JobParts::reserve()` মজুদ পড়ে তালা ছাড়া (`$this->stock->availableQty()`), আর
 *   `StockService::move(reserved: …)` ডাকে `fromAvailable` ছাড়া, তাই move-এর ভেতরেও তালাসহ গোনা হয় না।
 */
final class TwoJobsKeptTheLastPartTest extends TestCase
{
    use DatabaseMigrations;

    private const SECOND = 'service_two';

    private Product $product;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);
        $settings->set('service.sms.stages', '');
        $settings->set('service.quote_signature', false);
        $settings->set('service.parts.reserve', true);

        $this->mock(SmsOutboxService::class, function (MockInterface $m): void {
            $m->shouldReceive('hasPhone')->andReturn(true);
            $m->shouldReceive('queue')->andReturn(new SmsOutbox);
        });

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('track_batch', false)->where('is_service', false)->where('is_active', true)->orderBy('id')->firstOrFail();
        app(StockService::class)->move(product: $this->product, warehouse: $this->warehouse, sourceType: StockService::ADJUSTMENT,
            sourceId: (int) $this->product->id, floor: '3');

        config(['database.connections.'.self::SECOND => config('database.connections.'.DB::getDefaultConnection())]);
        DB::purge(self::SECOND);
        DB::connection(self::SECOND)->statement('SET SESSION innodb_lock_wait_timeout = 1');
        DB::connection(self::SECOND)->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }

    /** ⓘ [[TwoCountersSoldPastTheLimitTest]]-এর মতো — কমিট হওয়া সারি পরের ক্লাসে না পড়ে থাকে */
    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select('SHOW TABLES') as $row) {
            $table = array_values((array) $row)[0];
            if ($table !== 'migrations') {
                DB::table($table)->truncate();
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        DB::purge(self::SECOND);

        parent::tearDown();
    }

    public function test_two_jobs_at_once_never_keep_more_than_the_shelf_has(): void
    {
        $have = $this->available();
        $this->assertSame(1, bccomp($have, '0', 4), 'দৃশ্যটাই বানানো যায়নি — মাল নেই।');
        $first = $this->quoted($have);
        $second = $this->quoted('1');

        $secondRan = false;
        $secondStopped = null;
        $main = DB::getDefaultConnection();
        $armed = true;

        Event::listen(QueryExecuted::class, function (QueryExecuted $q) use (&$armed, &$secondRan, &$secondStopped, $main, $second): void {
            if (! $armed || $q->connectionName !== $main || DB::transactionLevel() === 0
                || ! str_contains($q->sql, 'stock_movements') || ! str_contains($q->sql, 'floor_change')) {
                return;
            }
            $armed = false;

            DB::setDefaultConnection(self::SECOND);
            try {
                app(JobWorkflow::class)->consent(JobCard::query()->findOrFail($second->id), true, 'phone', null);
                $secondRan = true;
            } catch (\Throwable $e) {
                $secondStopped = $e;
            } finally {
                DB::setDefaultConnection($main);
            }
        });

        $first = app(JobWorkflow::class)->consent($first, true, 'phone', null);

        $this->assertFalse($armed, 'দৃশ্যটাই বানানো যায়নি — কাজ ক মজুদ পড়েনি, তাই খ মাঝখানে ঢোকেনি।');
        $this->assertTrue($secondRan || $secondStopped !== null);

        $held = bcadd($this->held($first), $this->held($second), 4);
        $this->assertLessThanOrEqual(0, bccomp($held, $have, 4),
            "⛔ দুই কাজ মিলে {$held} ধরল, অথচ ছিল {$have} — একই শেষ মাল দুবার ধরা হলো (JobParts::reserve তালা ছাড়া পড়ে)।");
        $this->assertGreaterThanOrEqual(0, bccomp($this->available(), '0', 4),
            "⛔ বিক্রয়যোগ্য মাল ঋণাত্মক: {$this->available()}।");
    }

    private function available(): string
    {
        return app(StockService::class)->availableQty($this->product->fresh(), $this->warehouse);
    }

    private function held(JobCard $job): string
    {
        return (string) (app(JobParts::class)->held($job)[(int) $this->product->id] ?? '0');
    }

    private function quoted(string $qty): JobCard
    {
        $job = JobCard::query()->create([
            'branch_id' => $this->warehouse->branch_id ?? CompanyContext::branchId(), 'document_no' => 'JOB-2-'.uniqid(), 'received_at' => now()->subDay(),
            'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::AWAITING_CONSENT, 'customer_name' => 'Test', 'customer_phone' => '01700000000',
            'device_type' => 'phone', 'brand' => 'Test', 'model' => 'T1', 'problem' => 'screen', 'diagnosis_fee' => '0', 'stage_since' => now(),
            'quote_version' => 1, 'quote_total' => '1500', 'diagnosis' => 'Broken screen',
        ]);
        QuoteLine::query()->create(['job_card_id' => $job->id, 'kind' => QuoteLine::PART, 'product_id' => $this->product->id, 'description' => 'Part',
            'qty' => $qty, 'unit_price' => '1500', 'amount' => '1500', 'line_no' => 1]);

        return $job->fresh();
    }
}
