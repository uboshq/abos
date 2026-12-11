<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\TradeInGuideService;
use App\Modules\Sales\Services\TradeInService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ দামের গাইড বসে একটা একটা, বা CSV থেকে একসাথে — সব ঠিক হলে তবেই ([[TradeInGuideService]])।
 *
 * ভাঙার উপায় (প্রতিটা একটা পরীক্ষা লাল করে):
 * - CSV-তে ভুল সারি ফেলে বাকিগুলো বসিয়ে দিলে — "একটাও নয়" পরীক্ষা লাল।
 * - পুরনো জোড়া বা নম্বরহীন পণ্যে গাইড বসতে দিলে — মডেলের পরীক্ষা লাল।
 * - একই মডেল-গ্রেড দুবার থাকলে চুপ থাকলে — দুবারের পরীক্ষা লাল।
 */
final class APriceGuideIsSetOneByOneOrFromAFileTest extends TestCase
{
    use RefreshDatabase;

    private Product $phone;

    private TradeInGuideService $guides;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->phone = Product::query()->firstOrFail();
        $this->phone->forceFill(['track_serial' => true])->save();
        UsedGrade::ensureFor();
        $this->guides = app(TradeInGuideService::class);
    }

    private function grade(string $code): int
    {
        return (int) UsedGrade::query()->where('code', $code)->value('id');
    }

    /** @param  array<string, string>  $expected */
    private function refused(callable $act, array $expected): void
    {
        $before = TradeInGuide::query()->get(['model_product_id', 'grade_id', 'price'])->toArray();

        try {
            $act();
            $this->fail('⛔ থামার কথা, গাইড বসে গেল');
        } catch (ValidationException $e) {
            foreach ($expected as $field => $message) {
                $this->assertSame([$message], $e->errors()[$field] ?? null, json_encode($e->errors(), JSON_UNESCAPED_UNICODE));
            }
        }

        $this->assertSame($before, TradeInGuide::query()->get(['model_product_id', 'grade_id', 'price'])->toArray(), '⛔ থামার পরেও গাইড বদলেছে');
    }

    public function test_one_guide_is_set_then_changed_in_place(): void
    {
        $this->guides->set($this->phone->id, $this->grade('B'), '15000');
        $this->guides->set($this->phone->id, $this->grade('B'), '14500.50');

        $this->assertSame(1, TradeInGuide::query()->count(), 'এক মডেল-গ্রেডে একটাই সারি');
        $this->assertSame('14500.5000', TradeInGuide::priceFor($this->phone->id, $this->grade('B')));
    }

    public function test_a_removed_guide_comes_back_when_set_again(): void
    {
        $this->guides->set($this->phone->id, $this->grade('B'), '15000')->delete();
        $this->assertNull(TradeInGuide::priceFor($this->phone->id, $this->grade('B')));

        $this->guides->set($this->phone->id, $this->grade('B'), '16000');
        $this->assertSame('16000.0000', TradeInGuide::priceFor($this->phone->id, $this->grade('B')));
        $this->assertSame(1, TradeInGuide::withTrashed()->count());
    }

    public function test_a_guide_only_sits_on_a_new_numbered_model_a_known_grade_and_a_plain_price(): void
    {
        $twin = app(TradeInService::class)->usedTwinOf($this->phone);
        $plain = Product::query()->whereKeyNot($this->phone->id)->whereKeyNot($twin->id)->firstOrFail();
        $plain->forceFill(['track_serial' => false])->save();

        $this->refused(fn () => $this->guides->set($twin->id, $this->grade('B'), '100'), ['model_product_id' => __('sales::trade_in_guide.bad_model')]);
        $this->refused(fn () => $this->guides->set($plain->id, $this->grade('B'), '100'), ['model_product_id' => __('sales::trade_in_guide.bad_model')]);
        $this->refused(fn () => $this->guides->set($this->phone->id, 999999, '100'), ['grade_id' => __('sales::trade_in_guide.bad_grade')]);

        foreach (['0', '-5', '1e3', '15,000', '', '1.23456'] as $price) {
            $this->refused(fn () => $this->guides->set($this->phone->id, $this->grade('B'), $price), ['price' => __('sales::trade_in_guide.bad_price')]);
        }
    }

    /** ⭐ CSV — শিরোনাম বাদ, নতুন/বদল/একই গোনা; গ্রেড ছোট হাতেও */
    public function test_a_file_sets_many_guides_and_says_what_changed(): void
    {
        $this->guides->set($this->phone->id, $this->grade('A'), '20000');
        $this->guides->set($this->phone->id, $this->grade('B'), '15000');

        $count = $this->guides->import([
            ['model_code', 'grade', 'price'],
            [$this->phone->code, 'A', '20000'],
            [$this->phone->code, 'b', '14000'],
            [$this->phone->code, 'C', '9000'],
        ]);

        $this->assertSame(['added' => 1, 'changed' => 1, 'same' => 1], $count);
        $this->assertSame('14000.0000', TradeInGuide::priceFor($this->phone->id, $this->grade('B')));
        $this->assertSame('9000.0000', TradeInGuide::priceFor($this->phone->id, $this->grade('C')));
    }

    /** ⛔ একটা সারি ভুল — একটাও বসে না; প্রতিটা ভুল সারি নম্বরসহ */
    public function test_one_bad_row_and_nothing_in_the_file_is_written(): void
    {
        $code = $this->phone->code;

        $this->refused(fn () => $this->guides->import([
            [$code, 'A', '20000'],
            ['NO-SUCH-CODE', 'B', '100'],
            [$code, 'Z', '100'],
            [$code, 'C', 'abc'],
        ]), [
            'rows.2' => __('sales::trade_in_guide.bad_row', ['line' => 2, 'code' => 'NO-SUCH-CODE', 'grade' => 'B', 'why' => __('sales::trade_in_guide.bad_model')]),
            'rows.3' => __('sales::trade_in_guide.bad_row', ['line' => 3, 'code' => $code, 'grade' => 'Z', 'why' => __('sales::trade_in_guide.bad_grade')]),
            'rows.4' => __('sales::trade_in_guide.bad_row', ['line' => 4, 'code' => $code, 'grade' => 'C', 'why' => __('sales::trade_in_guide.bad_price')]),
        ]);

        $this->assertSame(0, TradeInGuide::query()->count(), '⛔ ঠিক সারি ১-ও বসেনি — সব না হলে কিছুই নয়');
    }

    public function test_the_same_model_and_grade_twice_in_a_file_is_refused(): void
    {
        $code = $this->phone->code;

        $this->refused(fn () => $this->guides->import([[$code, 'A', '20000'], [$code, 'a', '19000']]), [
            'rows.2' => __('sales::trade_in_guide.bad_row', ['line' => 2, 'code' => $code, 'grade' => 'A',
                'why' => __('sales::trade_in_guide.twice', ['line' => 1])]),
        ]);
    }

    public function test_an_empty_or_too_long_file_is_refused(): void
    {
        $this->refused(fn () => $this->guides->import([]), ['file' => __('sales::trade_in_guide.empty')]);
        $this->refused(fn () => $this->guides->import([['model_code', 'grade', 'price']]), ['file' => __('sales::trade_in_guide.empty')]);

        $rows = array_fill(0, TradeInGuideService::MAX_ROWS + 1, [$this->phone->code, 'A', '1']);
        $this->refused(fn () => $this->guides->import($rows), ['file' => __('sales::trade_in_guide.too_many', ['max' => TradeInGuideService::MAX_ROWS])]);
    }
}
