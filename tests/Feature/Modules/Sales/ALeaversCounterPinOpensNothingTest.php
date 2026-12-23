<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Sales\Services\CounterPins;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⛔ ব্যবসার নিয়ম ভাঙার খোঁজ, ২৩ ডিসেম্বর ২০২৬: চাকরি ছাড়া কর্মীর কাউন্টার-পিন তখনও অনুমোদক আর সাক্ষী হিসেবে চলত — পুরনো ফোন
 *   গাইডের বেশি দামে কেনা, হাতে-লেখা কার্ড স্লিপ, ড্রয়ার থেকে টাকা তোলা। পিনের সারি কোম্পানিতে প্রবেশ বন্ধ হওয়ার পরেও থাকে।
 */
final class ALeaversCounterPinOpensNothingTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->clerk = User::query()->create(['name' => 'PIN Leaver', 'email' => 'pin-leaver@abos.test', 'password' => 'Leaver-pass-2026', 'is_active' => true]);
        $this->clerk->companies()->attach($this->company->id, ['is_active' => true]);
        app(CounterPins::class)->set($this->clerk, '4826');
    }

    public function test_a_working_clerks_pin_still_opens(): void
    {
        app(CounterPins::class)->verify($this->clerk->id, '4826', 'approver_pin');
        $this->addToAssertionCount(1);
    }

    public function test_a_clerk_who_left_this_company_cannot_approve_with_the_old_pin(): void
    {
        DB::table('company_user')->where('user_id', $this->clerk->id)->where('company_id', $this->company->id)->update(['is_active' => false]);

        try {
            app(CounterPins::class)->verify($this->clerk->id, '4826', 'approver_pin');
            $this->fail('⛔ চলে-যাওয়া কর্মীর পিনে অনুমোদন হলো');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('approver_pin', $e->errors());
        }
    }

    public function test_a_switched_off_user_cannot_witness_with_the_old_pin(): void
    {
        $this->clerk->forceFill(['is_active' => false])->save();

        try {
            app(CounterPins::class)->verify($this->clerk->id, '4826', 'witness_pin');
            $this->fail('⛔ বন্ধ করা ব্যবহারকারীর পিনে সাক্ষী হলো');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('witness_pin', $e->errors());
        }
    }
}
