<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Promotion;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Support\PromotionCombines;
use App\Modules\Promotion\Support\PromotionStatus;
use App\Modules\Promotion\Support\PromotionType;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * সই হওয়া অফারের মেয়াদ বাড়ানো নতুন সই চায় (১৮ অক্টোবরের নিরীক্ষা ⚠️ প্রচার; বাগ-সারাংশ খ-৬, ২ ডিসেম্বর ২০২৬)।
 *
 * ⛔ যা পাহারা দেয়:
 * - কেবল `promotion.update` চাবি দিয়ে বাড়ানো যায় না — নতুন দিনগুলোর ছাড় আগের সইয়ে ছিল না।
 * - সইয়ের চাবি থাকলেও যিনি অফারটা বানালেন তিনি নিজে বাড়ান না।
 * - সইয়ের চাবির অন্য কেউ বাড়াতে পারেন; কমানো `promotion.update` দিয়েই চলে (মালিক, ২৬ সেপ্টেম্বর)।
 */
final class AnOfferWasStretchedWithoutANewSignatureTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    /** @param list<string> $keys */
    private function person(array $keys): User
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->companies()->attach($this->company->id, ['is_active' => true]);
        $u->forceFill(['current_company_id' => $this->company->id])->save();
        foreach (['promotion.view', ...$keys] as $key) {
            $u->givePermissionTo(Permission::findOrCreate($key, 'web'));
        }

        return $u->fresh();
    }

    private function runningOffer(User $maker): Promotion
    {
        $offer = new Promotion(['name_en' => 'Offer', 'name_bn' => 'অফার', 'starts_on' => Carbon::today(), 'ends_on' => Carbon::today()->addWeek()]);
        $offer->code = 'PROM-X-0001';
        $offer->type = PromotionType::BUY_X_GET_Y;
        $offer->status = PromotionStatus::ACTIVE;
        $offer->combines = PromotionCombines::BEST;
        $offer->created_by = $maker->id;
        $offer->save();

        return $offer;
    }

    public function test_only_another_signer_can_stretch_it_but_anyone_with_the_key_can_cut_it(): void
    {
        $clerk = $this->person(['promotion.update']);
        $maker = $this->person(['promotion.update', 'promotion.approve']);
        $signer = $this->person(['promotion.update', 'promotion.approve']);
        $offer = $this->runningOffer($maker);
        $week = Carbon::today()->addWeek()->toDateString();
        $month = Carbon::today()->addMonth()->toDateString();

        $this->actingAs($clerk)->post(route('promotion.reschedule', $offer), ['ends_on' => $month])->assertSessionHasErrors('ends_on');
        $this->actingAs($maker)->post(route('promotion.reschedule', $offer), ['ends_on' => $month])->assertSessionHasErrors('ends_on');
        $this->assertSame($week, $offer->fresh()?->ends_on->toDateString(), '⛔ সই ছাড়াই অফারের মেয়াদ বাড়ল');

        $this->actingAs($signer)->post(route('promotion.reschedule', $offer), ['ends_on' => $month])->assertSessionHasNoErrors();
        $this->assertSame($month, $offer->fresh()?->ends_on->toDateString());

        $shorter = Carbon::today()->addDays(3)->toDateString();
        $this->actingAs($clerk)->post(route('promotion.reschedule', $offer), ['ends_on' => $shorter])->assertSessionHasNoErrors();
        $this->assertSame($shorter, $offer->fresh()?->ends_on->toDateString());
    }
}
