<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Services\Activities;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * ⛔ "শেষ" আর "বাতিল" একসাথে এলে দ্বিতীয়টা তালা পেরিয়ে "আর খোলা নেই" পায় — আগেরটার ওপর লেখে না
 *   ([[Activities::complete()]], Service Mgt-এর রিভিউ, ১৯ ডিসেম্বর ২০২৬)।
 */
final class AnActivityClosesOnlyOnceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_stale_copy_cannot_cancel_what_was_already_done(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);
        $activities = app(Activities::class);
        $call = $activities->schedule(['kind' => 'call', 'call_direction' => 'out', 'subject' => 'Price call',
            'owner_user_id' => $owner->id, 'customer_id' => Customer::query()->orderBy('id')->value('id'),
            'due_at' => CarbonImmutable::now()->subHour(), 'duration_minutes' => 10], $owner->id);
        $stale = Activity::query()->findOrFail($call->id);

        $activities->complete($call, 'Agreed on the price');
        $this->assertSame('done', $call->status);

        try {
            $activities->cancel($stale, 'Customer did not pick up');
            $this->fail('A stale copy closed a finished activity again.');
        } catch (LogicException) {
        }

        $row = Activity::query()->findOrFail($call->id);
        $this->assertSame('done', $row->status);
        $this->assertSame('Agreed on the price', $row->outcome);
    }
}
