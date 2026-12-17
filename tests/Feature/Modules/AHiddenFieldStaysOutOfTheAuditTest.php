<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Support\CompanyContext;
use App\Models\AuditFieldChange;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\User;
use App\Modules\MasterData\Models\Vehicle;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মডেলের `$hidden` ঘর অডিটে যায় না — তৈরি, বদল, মোছা (গোড়ার সমাধান, ২০ ডিসেম্বর ২০২৬; [[AuditEngine::withoutHidden()]])।
 *
 * কেন: বাইরের লিংকের টোকেন, প্রিভিউ-পাসওয়ার্ডের হ্যাশ, পেমেন্ট লিংকের চাবি — মডেল JSON থেকে লুকায়, কিন্তু অডিটের
 * old/new-এ খোলা বসত; প্রতিটা মডেলে auditIgnores() মনে রাখার ওপর ভরসা চলে না।
 * ⓘ encrypted ঘর আগের মতোই "••••" হয়ে থাকে — মান নেই, কেবল "বদলেছে" ঘটনাটা (সাপ্লায়ারের ব্যাংক হিসাব)।
 *
 * ভাঙার উপায়: `changesOf()`, `attributesOf()` বা `record()` থেকে `withoutHidden()` সরালে — এই পরীক্ষা লাল।
 */
final class AHiddenFieldStaysOutOfTheAuditTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'DHAKA METRO TA 99-0001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    private function vehicle(): Vehicle
    {
        return Vehicle::query()->create([
            'code' => 'V-77', 'name_en' => 'Blue Truck', 'registration_no' => 'DHAKA METRO TA 11-2233',
            'capacity_kg' => 3000, 'owner_type' => 'own',
        ]);
    }

    public function test_an_edit_of_a_hidden_field_leaves_no_old_or_new_value(): void
    {
        $vehicle = $this->vehicle()->makeHidden('registration_no');

        $vehicle->forceFill(['registration_no' => self::SECRET, 'name_en' => 'Red Truck'])->save();

        $trail = AuditTrail::query()->where('auditable_type', Vehicle::class)->where('auditable_id', $vehicle->id)
            ->where('action', AuditTrail::UPDATED)->latest('id')->firstOrFail();
        $fields = AuditFieldChange::query()->where('audit_trail_id', $trail->id)->pluck('field')->all();

        $this->assertContains('name_en', $fields, 'ⓘ খোলা ঘরের বদল আগের মতোই লেখা');
        $this->assertNotContains('registration_no', $fields, '⛔ $hidden ঘরের বদল অডিটে বসল।');
        $this->assertDatabaseMissing('audit_field_changes', ['new_value' => self::SECRET]);
        $this->assertDatabaseMissing('audit_field_changes', ['old_value' => 'DHAKA METRO TA 11-2233']);
    }

    public function test_an_edit_of_only_a_hidden_field_writes_no_empty_edit_row(): void
    {
        $vehicle = $this->vehicle()->makeHidden('registration_no');
        $before = AuditTrail::query()->where('action', AuditTrail::UPDATED)->count();

        $vehicle->forceFill(['registration_no' => self::SECRET])->save();

        $this->assertSame($before, AuditTrail::query()->where('action', AuditTrail::UPDATED)->count(), '⛔ কেবল লুকোনো ঘর বদলে ফাঁকা "সম্পাদনা" সারি বসল।');
    }

    public function test_the_creation_snapshot_and_a_hand_passed_change_skip_hidden_fields(): void
    {
        $engine = app(AuditEngine::class);
        $vehicle = (new Vehicle(['code' => 'V-78', 'name_en' => 'Truck', 'registration_no' => self::SECRET]))->makeHidden('registration_no');

        $snap = $engine->attributesOf($vehicle);
        $this->assertArrayHasKey('name_en', $snap);
        $this->assertArrayNotHasKey('registration_no', $snap, '⛔ জন্মের ছবিতে $hidden ঘর।');

        // ⓘ record()-এ হাতে দেওয়া বদলও ছাঁকা — কেউ changesOf() পাশ কাটালেও
        $saved = $this->vehicle()->makeHidden('registration_no');
        $trail = $engine->record($saved, AuditTrail::UPDATED, ['registration_no' => ['a', self::SECRET], 'name_en' => ['a', 'b']]);
        $this->assertNotNull($trail);
        $this->assertSame(['name_en'], AuditFieldChange::query()->where('audit_trail_id', $trail->id)->pluck('field')->all());
    }

    public function test_an_encrypted_hidden_field_keeps_only_the_masked_event(): void
    {
        $model = new class extends Model
        {
            protected $table = 'vehicles';

            protected $guarded = [];

            protected $hidden = ['secret_no', 'plain_token'];

            protected function casts(): array
            {
                return ['secret_no' => 'encrypted'];
            }
        };
        $model->forceFill(['secret_no' => '1234567890', 'plain_token' => 'tok-abc', 'name_en' => 'X']);

        $snap = app(AuditEngine::class)->attributesOf($model);

        $this->assertSame([null, AuditEngine::HIDDEN], $snap['secret_no'] ?? null, 'ⓘ encrypted ঘর ঢাকা অবস্থায় থাকে');
        $this->assertArrayNotHasKey('plain_token', $snap, '⛔ খোলা $hidden ঘর জন্মের ছবিতে।');
        $this->assertArrayHasKey('name_en', $snap);
    }
}
