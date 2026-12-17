<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\PartyMessageOptout;
use App\Models\SmsGatewayPhone;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Recall;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৮ — রিকল SMS: ব্র্যান্ড-মডেল আর সিরিয়ালের সীমা ধরে; এক ফোনে একবার; "বার্তা নয়" বলা গ্রাহক বাদ;
 *    ছাড়ের কথা থাকলে পাঠানো নয়; নিশ্চিত না করলে নয়; খাতায় লেখা থাকে।
 */
final class ARecallReachesTheOwnersOfAModelTest extends TestCase
{
    use RefreshDatabase;

    private int $here;

    private int $before;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->here = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->here);
        app(SettingsService::class)->set('service.enabled', true);
        SmsGatewayPhone::query()->create(['company_id' => $company->id, 'name' => 'Office phone', 'token_hash' => hash('sha256', 'svc-recall'),
            'daily_limit' => 500, 'is_active' => true]);
        $this->before = (int) SmsOutbox::query()->max('id');
    }

    public function test_the_owners_of_the_model_in_the_serial_range_get_one_sms_each(): void
    {
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $quiet = Customer::query()->firstOrFail();
        PartyMessageOptout::query()->create(['party_type' => 'customer', 'party_id' => $quiet->id, 'party_name' => 'x', 'reason' => 'asked']);

        $this->job('01711000101', 'A15', 'SN1005');
        $this->job('01711000101', 'A15', 'SN1007');           // ⓘ একই ফোন — একবার
        $this->job('01711000102', 'A15', 'SN1050');
        $this->job('01711000103', 'A15', 'SN2001');           // ⓘ সীমার বাইরে
        $this->job('01711000104', 'A25', 'SN1006');           // ⓘ অন্য মডেল
        $this->job('01711000105', 'A15', 'SN1010', $quiet->id); // ⓘ "বার্তা নয়"
        $quiet->forceFill(['phone' => '01711000106'])->save();
        $this->job('01711000106', 'A15', 'SN1011');             // ⓘ সেই গ্রাহকের ফোন, হাঁটা-গ্রাহক হয়ে — তবুও নয় (abos-64)

        $f = ['brand' => 'Samsung', 'model' => 'A15', 'serial_from' => 'SN1000', 'serial_to' => 'SN1999'];
        $this->actingAs($owner)->get(route('service.recall.index', $f))->assertOk()
            ->assertSee('data-recall-count', false)->assertSee('data-recall-send', false);

        $this->post(route('service.recall.store'), $f + ['message' => 'Dear :name, your :device needs a free check, 20% off', 'confirm' => '1'])
            ->assertSessionHasErrors('message');
        $this->post(route('service.recall.store'), $f + ['message' => 'Dear :name, please bring your :device for a battery check.'])
            ->assertSessionHasErrors('confirm');
        $this->post(route('service.recall.store'), $f + ['message' => 'Dear :name, please bring your :device for a battery check.', 'confirm' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect(route('service.recall.index'));
        // ⓘ abos-64 — একই রিকল ১০ মিনিটে আবার নয়
        $this->post(route('service.recall.store'), $f + ['message' => 'Dear :name, please bring your :device for a battery check.', 'confirm' => '1'])
            ->assertSessionHasErrors('message');
        $this->assertSame(0, \App\Modules\Service\Services\RecallDesk::mentionsDiscount('Battery may freeze, please come') ? 1 : 0);
        $this->assertTrue(\App\Modules\Service\Services\RecallDesk::mentionsDiscount('বিশেষ অফার আছে'));

        $sent = SmsOutbox::query()->where('id', '>', $this->before)->get();
        $this->assertCount(2, $sent);
        $this->assertStringContainsString('Samsung A15', (string) $sent->first()->body);
        $recall = Recall::query()->firstOrFail();
        $this->assertSame(2, (int) $recall->sent);
        $this->assertSame(2, (int) $recall->opted_out);
    }

    private function job(string $phone, string $model, string $serial, ?int $customerId = null): void
    {
        JobCard::query()->create([
            'branch_id' => $this->here, 'document_no' => 'JOB-R-'.uniqid(), 'intake_kind' => JobCard::OWN_PAID, 'status' => JobCard::DELIVERED,
            'customer_id' => $customerId, 'customer_name' => 'Rahim', 'customer_phone' => $phone, 'device_type' => 'phone', 'brand' => 'Samsung',
            'model' => $model, 'serial_no' => $serial, 'problem' => 'battery', 'diagnosis_fee' => '0', 'stage_since' => now(), 'received_at' => now(),
        ]);
    }
}
