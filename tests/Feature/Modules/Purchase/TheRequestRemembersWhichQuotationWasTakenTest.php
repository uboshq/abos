<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Purchase\Models\Quotation;
use App\Modules\Purchase\Models\Rfq;
use App\Modules\Purchase\Reports\QuotationAwardReport;
use App\Modules\Purchase\Services\RfqService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * An RFQ remembers whose quotation was taken, by whom, and why it was not the lowest.
 *
 * Claims:
 *  - taking the lowest needs no reason, closes the RFQ and is shown on its page;
 *  - taking a dearer one, or changing an earlier choice, is refused without a reason;
 *  - an expired quotation, one from another RFQ, and one on an unsent RFQ are refused;
 *  - only the holder of `purchase.rfq.award` may choose;
 *  - the report shows the choice beside the lowest of that day, and another company sees none of it.
 */
final class TheRequestRemembersWhichQuotationWasTakenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Rfq $rfq;

    private Product $product;

    /** @var array<string, Supplier> */
    private array $who = [];

    /** @var array<string, Quotation> */
    private array $quotes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        app(SettingsService::class)->set('purchase.screen_requisitions', true);
        app(SettingsService::class)->set('purchase.full_process', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->product = Product::query()->orderBy('id')->firstOrFail();

        foreach (['low', 'dear', 'old'] as $key) {
            $this->who[$key] = Supplier::query()->create(['code' => 'QA-'.$key, 'name_en' => 'QA '.$key, 'name_bn' => 'QA '.$key, 'is_active' => true]);
        }

        $service = app(RfqService::class);
        $this->rfq = $service->send($this->draft());
        $this->quotes['low'] = $this->quote('low', '20');
        $this->quotes['dear'] = $this->quote('dear', '30');
        $this->quotes['old'] = $this->quote('old', '1', ['quoted_on' => now()->subDays(9)->toDateString(), 'valid_until' => now()->subDay()->toDateString()]);
    }

    public function test_taking_the_lowest_closes_the_request_and_shows_on_its_page(): void
    {
        $this->take('low')->assertSessionHasNoErrors()->assertRedirect(route('purchase.rfq.show', $this->rfq));

        $rfq = $this->rfq->fresh();
        $this->assertSame($this->quotes['low']->id, (int) $rfq->awarded_quotation_id);
        $this->assertSame(auth()->id(), (int) $rfq->awarded_by);
        $this->assertNotNull($rfq->awarded_at);
        $this->assertSame(DocumentStatus::CLOSED, $rfq->status);

        $this->get(route('purchase.rfq.show', $rfq))->assertOk()
            ->assertSee('data-rfq-award', false)
            ->assertSee(__('purchase::quotes.taken').': QA low')
            ->assertDontSee('purchase::quotes.');
    }

    public function test_a_dearer_one_and_a_changed_choice_need_a_reason(): void
    {
        $this->take('dear')->assertSessionHasErrors('award_reason');
        $this->assertNull($this->rfq->fresh()->awarded_quotation_id);

        $this->take('dear', 'Delivers in three days')->assertSessionHasNoErrors();
        $this->assertSame('Delivers in three days', $this->rfq->fresh()->award_reason);

        $this->take('low')->assertSessionHasErrors('award_reason');
        $this->assertSame($this->quotes['dear']->id, (int) $this->rfq->fresh()->awarded_quotation_id);

        $this->take('low', 'The other one withdrew')->assertSessionHasNoErrors();
        $this->assertSame($this->quotes['low']->id, (int) $this->rfq->fresh()->awarded_quotation_id);
    }

    public function test_an_expired_or_foreign_quotation_and_an_unsent_request_are_refused(): void
    {
        $this->take('old', 'It was the cheapest')->assertSessionHasErrors('quotation_id');

        $service = app(RfqService::class);
        $other = $service->send($this->draft());
        $foreign = $service->quote(['rfq_id' => $other->id, 'supplier_id' => $this->who['low']->id, 'quoted_on' => now()->toDateString()],
            [['product_id' => $this->product->id, 'qty' => '5', 'rate' => '9']]);
        $this->post(route('purchase.rfq.award', $this->rfq), ['quotation_id' => $foreign->id])->assertSessionHasErrors('quotation_id');
        $this->assertNull($this->rfq->fresh()->awarded_quotation_id);

        $this->post(route('purchase.rfq.award', $this->draft()), ['quotation_id' => $foreign->id])->assertForbidden();
    }

    public function test_only_the_holder_of_the_key_chooses(): void
    {
        $buyer = User::factory()->create(['current_company_id' => $this->company->id]);
        $buyer->companies()->attach($this->company->id, ['is_active' => true]);
        $buyer->branches()->attach($this->company->defaultBranch()->id, ['company_id' => $this->company->id]);
        CompanyContext::forCompany($this->company->id, fn () => $buyer->givePermissionTo('purchase.rfq.view', 'purchase.rfq.create', 'purchase.quotation.create'));
        $this->actingAs($buyer->fresh());

        $this->take('low')->assertForbidden();
        $this->assertNull($this->rfq->fresh()->awarded_quotation_id);
    }

    public function test_the_report_sets_the_choice_beside_the_lowest(): void
    {
        $this->assertCount(0, $this->rows());
        $this->take('dear', 'Delivers in three days');

        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame('QA dear', $rows[0]['supplier_name']);
        $this->assertSame('Delivers in three days', $rows[0]['reason']);
        $this->assertSame(0, bccomp('150', (string) $rows[0]['total'], 4));
        $this->assertSame(0, bccomp('100', (string) $rows[0]['lowest'], 4), 'the expired quotation of 5 is not the lowest');
        $this->assertSame(0, bccomp('50', (string) $rows[0]['above_lowest'], 4));

        $this->get(route('purchase.report.show', ['slug' => 'quotation-awards']))->assertOk()
            ->assertSee('QA dear')->assertDontSee('purchase::quotes.')
            ->assertSee(route('purchase.rfq.show', $this->rfq->id), false);

        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $this->assertCount(0, CompanyContext::forCompany($other->id, fn (): array => $this->rows()));
    }

    /** @return TestResponse<Response> */
    private function take(string $who, ?string $reason = null): TestResponse
    {
        return $this->from(route('purchase.rfq.show', $this->rfq))
            ->post(route('purchase.rfq.award', $this->rfq), ['quotation_id' => $this->quotes[$who]->id, 'award_reason' => $reason]);
    }

    private function draft(): Rfq
    {
        return app(RfqService::class)->create(['trx_date' => now()->toDateString()], [['product_id' => $this->product->id, 'qty' => '5']],
            array_map(fn (Supplier $s) => $s->id, array_values($this->who)));
    }

    /** @param  array<string, mixed>  $more */
    private function quote(string $who, string $rate, array $more = []): Quotation
    {
        return app(RfqService::class)->quote(['rfq_id' => $this->rfq->id, 'supplier_id' => $this->who[$who]->id, 'quoted_on' => now()->toDateString(), ...$more],
            [['product_id' => $this->product->id, 'qty' => '5', 'rate' => $rate]]);
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        $rows = app(ReportEngine::class)->run(QuotationAwardReport::KEY, ['from' => now()->toDateString(), 'to' => now()->toDateString()], perPage: 100)->rows;

        return array_values(collect($rows)->map(fn ($row): array => (array) $row)->all());
    }
}
