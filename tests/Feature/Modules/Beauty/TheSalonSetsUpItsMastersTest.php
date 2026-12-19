<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Booking\BeautyWorkingTime;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\ProfessionalSkill;
use App\Modules\Beauty\Models\Resource;
use App\Modules\Beauty\Models\ResourceType;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServicePrice;
use App\Modules\Beauty\Models\ServiceVariant;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিউটি B1 — মাস্টার পর্দা (abos-64): সেবা, কর্মী, চেয়ার/রুম/যন্ত্র, শাখার প্রোফাইল।
 *
 * দাবি:
 * - সেবা: processing-এর টুকরোর যোগ ≠ সেবার সময় হলে ফেরত; ঠিক হলে [{"kind","min"}] হয়ে বসে (বুকিং ইঞ্জিন এটাই পড়ে)।
 * - একই নামে দ্বিতীয় সেবা থামে, "আলাদা" টিকে এগোয়; ঠিকানায় public_id, সংখ্যা নয়।
 * - তালিকার দাম দাম-ইঞ্জিন থেকে: শাখার বিশেষ দাম দেখা শাখায় জেতে; বিশেষ দাম শাখা/ব্র্যান্ড/স্তর ছাড়া নেওয়া হয় না।
 * - কর্মী: দক্ষতা দ্বিতীয়বার দিলে নতুন সারি নয়, মাত্রা বদলায়; একটা লগইন দুই কর্মীতে নয়।
 * - চেয়ার/রুম: একই নাম অন্য শাখায় চলে, একই শাখায় থামে।
 * - শাখা: সময়-খণ্ড একে অপরের ওপর পড়লে ফেরত; রমজানের পরিসরে সপ্তাহের সময়ের বদলে রমজানের সময় ([[BeautyWorkingTime::branchOpen()]]); ছুটির দিনে কিছু না।
 * - মেনুতে সেবা, কর্মী, রিসোর্স আর planned নয়।
 */
final class TheSalonSetsUpItsMastersTest extends TestCase
{
    use RefreshDatabase;

    private int $company;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->company = (int) $company->id;
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        app(\App\Core\Services\SettingsService::class)->set('beauty.enabled', true);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_a_service_keeps_its_pieces_its_name_guard_and_its_branch_price(): void
    {
        $form = ['code' => 'COL', 'name_en' => 'Root colour', 'duration_min' => 60, 'price' => '2000', 'gender' => 'any', 'active' => '1', 'online_bookable' => '1',
            'piece_kind' => ['work', 'wait', 'work'], 'piece_min' => [20, 30, 5]];
        $this->post(route('beauty.service.store'), $form)->assertSessionHasErrors('piece_min');

        $this->post(route('beauty.service.store'), [...$form, 'piece_min' => [20, 30, 10]])->assertSessionHasNoErrors();
        $service = Service::query()->where('code', 'COL')->firstOrFail();
        // ⓘ MySQL-এর JSON ঘর চাবির ক্রম নিজে সাজায় — টুকরোর ক্রম আর মান মেলে, চাবির ক্রম নয় (assertEquals)
        $this->assertEquals([['kind' => 'work', 'min' => 20], ['kind' => 'wait', 'min' => 30], ['kind' => 'work', 'min' => 10]], json_decode((string) $service->processing, true));

        $this->post(route('beauty.service.store'), [...$form, 'code' => 'COL2', 'piece_kind' => [], 'piece_min' => []])->assertSessionHasErrors('name_en');
        $this->post(route('beauty.service.store'), [...$form, 'code' => 'COL2', 'piece_kind' => [], 'piece_min' => [], 'allow_duplicate' => '1'])->assertSessionHasNoErrors();

        $this->get(route('beauty.service.edit', $service->public_id))->assertOk()->assertSee('data-service-form', false);
        $this->get('/beauty/services/'.$service->id.'/edit')->assertNotFound();

        $this->post(route('beauty.service.part.store', [$service->public_id, 'price']), ['price' => '1500'])->assertSessionHasErrors('brand_id');
        $this->post(route('beauty.service.part.store', [$service->public_id, 'price']), ['price' => '2500', 'branch_id' => $this->branch])->assertSessionHasNoErrors();
        $this->post(route('beauty.service.part.store', [$service->public_id, 'variant']), ['name' => 'Long hair', 'extra_min' => 15, 'extra_price' => '500'])->assertSessionHasNoErrors();
        $this->assertSame(1, ServiceVariant::query()->where('service_id', $service->id)->count());

        $this->get(route('beauty.service.index'))->assertOk()->assertSee('data-service-list', false)
            ->assertSee(\App\Core\Support\Money::format('2500'), false);

        $price = ServicePrice::query()->where('service_id', $service->id)->firstOrFail();
        $this->delete(route('beauty.service.part.destroy', [$service->public_id, 'price', $price->public_id]))->assertSessionHasNoErrors();
        $this->assertSame(0, ServicePrice::query()->where('service_id', $service->id)->count());
    }

    public function test_a_professional_keeps_one_row_per_skill_and_one_login(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $base = ['tier' => 'senior', 'engagement' => 'staff', 'home_branch_id' => $this->branch, 'active' => '1', 'online_visible' => '1'];
        $this->post(route('beauty.professional.store'), [...$base, 'display_name' => 'Dipa', 'user_id' => $owner->id])->assertSessionHasNoErrors();
        $dipa = Professional::query()->where('display_name', 'Dipa')->firstOrFail();
        $this->post(route('beauty.professional.store'), [...$base, 'display_name' => 'Rumi', 'user_id' => $owner->id])->assertSessionHasErrors('user_id');

        $this->post(route('beauty.professional.part.store', [$dipa->public_id, 'skill']), ['new_skill' => 'Balayage', 'level' => 2, 'certified_until' => now()->addDays(10)->toDateString()])->assertSessionHasNoErrors();
        $skill = ProfessionalSkill::query()->where('professional_id', $dipa->id)->firstOrFail();
        $this->post(route('beauty.professional.part.store', [$dipa->public_id, 'skill']), ['skill_id' => $skill->skill_id, 'level' => 4])->assertSessionHasNoErrors();
        $this->assertSame(1, ProfessionalSkill::query()->where('professional_id', $dipa->id)->count());
        $this->assertSame(4, (int) ProfessionalSkill::query()->where('professional_id', $dipa->id)->value('level'));

        $this->post(route('beauty.professional.part.store', [$dipa->public_id, 'branch']), ['branch_id' => $this->branch, 'from' => '2027-01-10', 'to' => '2027-01-05'])->assertSessionHasErrors('to');
        $this->get(route('beauty.professional.index'))->assertOk()->assertSee('data-professional-list', false);
    }

    public function test_the_same_chair_name_may_sit_in_two_branches_but_not_twice_in_one(): void
    {
        $this->post(route('beauty.resource.type.store'), ['name' => 'Styling chair', 'kind' => 'chair'])->assertSessionHasNoErrors();
        $type = ResourceType::query()->where('name', 'Styling chair')->firstOrFail();
        $other = (int) Branch::query()->where('id', '!=', $this->branch)->value('id');
        $row = ['type_id' => $type->id, 'name' => 'Chair 1', 'capacity' => 1, 'active' => '1'];

        $this->post(route('beauty.resource.store'), [...$row, 'branch_id' => $this->branch])->assertSessionHasNoErrors();
        $this->post(route('beauty.resource.store'), [...$row, 'branch_id' => $this->branch])->assertSessionHasErrors('name');
        if ($other > 0) {
            $this->post(route('beauty.resource.store'), [...$row, 'branch_id' => $other])->assertSessionHasNoErrors();
        }
        $this->assertSame($other > 0 ? 2 : 1, Resource::query()->where('name', 'Chair 1')->count());
        $this->get(route('beauty.resource.index'))->assertOk()->assertSee('data-resource-list', false);
    }

    public function test_the_branch_hours_refuse_overlaps_and_ramadan_hours_win_in_their_range(): void
    {
        $branch = Branch::query()->findOrFail($this->branch);
        $form = ['timezone' => 'Asia/Dhaka', 'booking_lead_min' => 60, 'booking_horizon_days' => 30, 'cancel_window_min' => 240];
        $this->put(route('beauty.branch.update', $branch->public_id), [...$form, 'open' => [1 => ['10:00', '12:00']], 'close' => [1 => ['13:00', '20:00']]])
            ->assertSessionHasErrors('open.1');

        $week = array_fill(0, 7, ['10:00', '14:00']);
        $close = array_fill(0, 7, ['13:00', '20:00']);
        $this->put(route('beauty.branch.update', $branch->public_id), [...$form, 'open' => $week, 'close' => $close,
            'special' => [['label' => 'Ramadan', 'from' => '2027-02-08', 'to' => '2027-03-09', 'open' => ['10:00'], 'close' => ['16:00']]]])->assertSessionHasNoErrors();
        $opens = json_decode((string) BranchProfile::query()->where('branch_id', $this->branch)->value('opens'), true);
        $this->assertSame([['10:00', '13:00'], ['14:00', '20:00']], $opens['1']);

        $time = app(BeautyWorkingTime::class);
        $this->assertCount(2, $time->branchOpen($this->branch, CarbonImmutable::parse('2027-01-11')), 'সাধারণ দিনে দুই খণ্ড');
        $this->assertCount(1, $time->branchOpen($this->branch, CarbonImmutable::parse('2027-02-15')), 'রমজানে এক খণ্ড');

        $this->post(route('beauty.branch.closure.store', $branch->public_id), ['date' => '2027-01-11', 'reason' => 'Holiday'])->assertSessionHasNoErrors();
        $this->assertSame([], $time->branchOpen($this->branch, CarbonImmutable::parse('2027-01-11')));
        $this->get(route('beauty.branch.index'))->assertOk()->assertSee('data-branch-list', false);
    }

    public function test_the_master_menu_is_no_longer_planned(): void
    {
        $menu = (array) (require base_path('app/Modules/Beauty/module.php'))['menu']['master'];
        foreach (['beauty.service.index', 'beauty.professional.index', 'beauty.resource.index', 'beauty.branch.index'] as $route) {
            $item = collect($menu)->firstWhere('route', $route);
            $this->assertNotNull($item, $route);
            $this->assertArrayNotHasKey('planned', $item, $route);
        }
    }
}
