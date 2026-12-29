<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** একেবারে খালি তালিকা "নতুন বানান" দেয় — কেবল যিনি বানাতে পারেন তাঁকে (অডিট ২৭ সেপ্টেম্বর খ C-06; ৩০ ডিসেম্বর ২০২৬)। */
final class AnEmptyListOffersToMakeTheFirstOneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);

        $list = fn (string $rows) => fn () => Blade::render('<x-ui.table :rows="'.$rows.'" :columns="[[\'key\' => \'name\', \'label\' => \'নাম\']]" />');
        $pages = 'new \Illuminate\Pagination\LengthAwarePaginator([], 0, 25)';

        Route::middleware(['web', 'auth'])->group(function () use ($list, $pages): void {
            Route::get('/zz/keyed', $list($pages))->name('zz.keyed.index');
            Route::get('/zz/keyed/new', fn () => '')->middleware('can:customer.create')->name('zz.keyed.create');
            Route::get('/zz/side', $list('[]'))->name('zz.side.index');
            Route::get('/zz/side/new', fn () => '')->middleware('can:customer.create')->name('zz.side.create');
            Route::get('/zz/open', $list($pages))->name('zz.open.index');
            Route::get('/zz/open/new', fn () => '')->name('zz.open.create');
            Route::get('/zz/none', $list($pages))->name('zz.none.index');
        });
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_who_may_make_one_gets_the_button(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->get('/zz/keyed')->assertOk()->assertSee(route('zz.keyed.create'), false)->assertSee(__('core.empty.create'));
        $this->get('/zz/keyed?q=x')->assertOk()->assertDontSee(route('zz.keyed.create'), false)->assertSee(__('core.empty.clear_filters'));
    }

    public function test_no_button_leads_to_a_closed_or_missing_door(): void
    {
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        foreach (['/zz/side', '/zz/open', '/zz/none'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('data-empty-action', false);
        }

        $reader = User::factory()->create(['current_company_id' => $this->company->id]);
        $reader->companies()->attach($this->company->id, ['is_active' => true]);
        $this->actingAs($reader);

        $this->get('/zz/keyed')->assertOk()->assertDontSee('data-empty-action', false);
    }
}
