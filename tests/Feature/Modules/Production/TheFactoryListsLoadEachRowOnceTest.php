<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * ⛔ প্রোডাকশন স্যুট প্রথমবার লাইভের আগে লাইন-ধরে নিরীক্ষা (CO, ২৩ ডিসেম্বর ২০২৬), ধাপ ৬: তালিকায় সারি-প্রতি কোয়েরি নেই।
 *   ⓘ lazy-load-এর পাহারা কেবল local-এ চালু (AppServiceProvider), পরীক্ষায় নয় — তাই এখানে চালু করে ফ্যাক্টরির ডেমোর ভরা
 *   তালিকাগুলো খোলা; কোনো সম্পর্ক সারি-প্রতি আলাদা পড়লে তার নাম ধরা।
 */
final class TheFactoryListsLoadEachRowOnceTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_production_list_loads_its_relations_up_front(): void
    {
        $this->seed(DemoSeeder::class);
        config(['abos.demo_site' => true]);
        $this->assertSame(0, Artisan::call('demo:business', ['kind' => 'factory', '--demo' => true]), Artisan::output());

        $company = Company::query()->where('code', 'DEMOFACTORY')->sole();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('login_id', 'factory')->sole());

        $lazy = [];
        Model::preventLazyLoading(true);
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) use (&$lazy): void {
            $lazy[$model::class.'::'.$relation] = true;
        });

        try {
            foreach (['production.order.index', 'production.bom.index', 'production.workcenter.index', 'production.qcspec.index',
                'production.qc.index', 'production.jobwork.index', 'production.maintenance.index', 'production.floor.index',
                'production.capacity.index', 'production.mrp.index'] as $name) {
                $before = count($lazy);
                $this->get(route($name))->assertOk();
                if (count($lazy) > $before) {
                    $lazy[$name] = true;
                }
            }
        } finally {
            Model::preventLazyLoading(false);
            Model::handleLazyLoadingViolationUsing(null);
        }

        $this->assertSame([], array_keys($lazy), "⛔ তালিকায় সারি-প্রতি আলাদা পড়া (lazy-load) — পাতার নাম আর সম্পর্ক:\n".implode("\n", array_keys($lazy)));
    }
}
