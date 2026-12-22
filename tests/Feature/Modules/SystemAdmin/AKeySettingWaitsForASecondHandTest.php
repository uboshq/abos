<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SystemAdmin;

use App\Core\Engines\Approval\OwnerSelfApproval;
use App\Core\Services\SettingsService;
use App\Core\Services\SignedSettings;
use App\Core\Support\CompanyContext;
use App\Models\AuditTrail;
use App\Models\Company;
use App\Models\SettingChange;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ কন্ট্রোল প্যানেলের পরিকল্পনা, দফা ৭ — "অনুমোদন, বাকির সীমা আর বেতনের সেটিং বদলালে দ্বিতীয় সই লাগে (আপনার আগের সিদ্ধান্ত)";
 * মালিক, ৭ নভেম্বর ২০২৬: "baki kaj gulo kore rako"।
 *
 * দাবি, আসল ফর্ম দিয়ে:
 *  - জরুরি সেটিং (অনুমোদনের নিজের সীমা) বদলালে সঙ্গে সঙ্গে বসে না — অপেক্ষায় যায়; সাধারণ সেটিং আগের মতোই সঙ্গে সঙ্গে বসে।
 *  - অন্য একজন অনুমোদন দিলে তবেই বসে; ফেরত দিলে আগের মতো থাকে।
 *  - যিনি চাইলেন তিনি নিজে অনুমোদন দিতে পারেন না — মালিক ছাড়া (২০ নভেম্বর ২০২৬), দাগ আর রিপোর্টসহ।
 *  - অনুমোদন দেওয়ার মতো আর কেউ না থাকলে বদল আটকে যায়, কারণসহ; কিছুই লেখা হয় না।
 *  - তিনটা সেটিং-পর্দাতেই পাহারা (প্রতিষ্ঠানের সেটিংস, কন্ট্রোল প্যানেল, হিসাবের সেটিংস) — বাকির সীমা আর বেতনের চাবিও আওতায়।
 */
final class AKeySettingWaitsForASecondHandTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'approval.self_limit';

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    public function test_a_key_setting_waits_and_another_hand_puts_it_in_place(): void
    {
        $second = $this->secondAdmin();
        $before = (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY));
        $wanted = (string) ((int) $before + 5000);

        $this->actingAs($this->owner)->put(route('system_admin.settings.update'), ['settings' => $this->asTheScreenSends([self::KEY => $wanted])])->assertRedirect();

        $this->assertSame($before, (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY)), '⛔ জরুরি সেটিং এক হাতেই বসে গেল — দ্বিতীয় সই ছাড়া।');
        $change = SettingChange::query()->where('key', self::KEY)->where('status', SettingChange::PENDING)->first();
        $this->assertNotNull($change, '⛔ বদলটা অপেক্ষায় লেখা হয়নি।');
        $this->assertSame($wanted, $change->new_value, '⛔ অপেক্ষার সারিতে চাওয়া মান নেই।');
        $this->assertSame((int) $this->owner->id, (int) $change->requested_by, '⛔ কে চাইলেন তা লেখা নেই।');

        // ⛔ কর্মী নিজের চাওয়ায় নিজে নয় — মালিকের চাওয়া ছাপিয়ে তাঁর নিজের চাওয়া
        $maker = $this->secondAdmin();
        // ⓘ এই চাবি পর্দায় কেবল সুপার অ্যাডমিনের, তাই চাওয়াটা সেবা দিয়ে
        $this->assertTrue(app(SignedSettings::class)->propose(self::KEY, $wanted, $maker));
        $change = SettingChange::query()->where('key', self::KEY)->where('status', SettingChange::PENDING)->latest('id')->firstOrFail();
        $this->assertSame((int) $maker->id, (int) $change->requested_by);
        $this->actingAs($maker)->post(route('system_admin.setting-change.sign', $change->public_id));
        $this->assertSame($before, (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY)), '⛔ যিনি চাইলেন তিনি নিজেই অনুমোদন দিয়ে বসালেন।');

        // ⓘ পাতায় অন্যজনের জন্য বোতাম, নিজের জন্য নয়
        $mine = (string) $this->actingAs($maker)->get(route('system_admin.control-panel'))->assertOk()->getContent();
        $this->assertStringContainsString('data-setting-change="'.self::KEY.'"', $mine, '⛔ অপেক্ষার বদল কন্ট্রোল প্যানেলে দেখা যায় না।');
        $signs = route('system_admin.setting-change.sign', $change->public_id);
        $this->assertStringNotContainsString($signs, $mine, '⛔ যিনি চাইলেন তাঁর সামনেই "অনুমোদন দিন" বোতাম।');
        $theirs = (string) $this->actingAs($second)->get(route('system_admin.control-panel'))->assertOk()->getContent();
        $this->assertStringContainsString($signs, $theirs, '⛔ দ্বিতীয়জনের সামনে "অনুমোদন দিন" বোতাম নেই।');

        $this->actingAs($second)->post(route('system_admin.setting-change.sign', $change->public_id))->assertRedirect();
        $this->assertSame($wanted, (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY)), '⛔ দ্বিতীয় হাতের অনুমোদনেও সেটিং বসেনি।');
        $this->assertSame(SettingChange::SIGNED, $change->fresh()->status, '⛔ অনুমোদনের পরেও বদলটা "অপেক্ষায়"।');
        $this->assertSame((int) $second->id, (int) $change->fresh()->decided_by, '⛔ কে অনুমোদন দিলেন তা লেখা নেই।');
        $this->assertFalse(app(OwnerSelfApproval::class)->ofPaper($change->fresh()), '⛔ দুই হাতের বদলে মালিকের দাগ।');
        $this->assertCount(0, $this->reportRows(), '⛔ দুই হাতের বদল মালিকের রিপোর্টে।');
        $this->assertTrue(AuditTrail::query()->forRecord(SettingChange::class, (int) $change->id)->exists(), '⛔ বদলের চাওয়া আর অনুমোদন নিরীক্ষায় নেই।');
    }

    /** ⭐ মালিক, ২০ নভেম্বর ২০২৬ — নিজের বদলে নিজে, দাগ আর মাসের রিপোর্টসহ; দ্বিতীয় কেউ না থাকলেও */
    public function test_the_owner_applies_his_own_change_with_the_mark_and_a_report_row(): void
    {
        User::query()->whereKeyNot($this->owner->id)->update(['is_active' => false]);
        $wanted = (string) ((int) SignedSettings::stored(app(SettingsService::class)->get(self::KEY)) + 700);

        $this->actingAs($this->owner)->put(route('system_admin.settings.update'), ['settings' => $this->asTheScreenSends([self::KEY => $wanted])])->assertRedirect();
        $change = SettingChange::query()->where('key', self::KEY)->where('status', SettingChange::PENDING)->sole();
        $this->assertNotSame($wanted, (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY)), '⛔ অনুমোদনের আগেই বসল।');
        $this->assertStringContainsString('data-setting-change-sign', (string) $this->get(route('system_admin.control-panel'))->assertOk()->getContent());

        $this->post(route('system_admin.setting-change.sign', $change->public_id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($wanted, (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY)), '⛔ মালিকের অনুমোদনে বসেনি।');
        $this->assertTrue(app(OwnerSelfApproval::class)->ofPaper($change->fresh()), '⛔ দাগ নেই।');
        $this->get(route('system_admin.control-panel'))->assertOk()->assertSee('data-owner-self-mark', false);

        // ⛔ দাগ কেবল ওই বদলের সারিতে — একই মুহূর্তের একই চাবির আরেক বদলে নয়
        app(SettingsService::class)->set(self::KEY, (string) ((int) $wanted + 1));
        $history = (string) $this->get(route('system_admin.control-panel'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($history, 'data-owner-self-mark'), '⛔ দাগ ভুল সারিতে, বা একাধিক সারিতে।');
        $first = \Illuminate\Support\Str::betweenFirst($history, 'data-control-history', '</li>');
        $this->assertStringNotContainsString('data-owner-self-mark', $first, '⛔ পরের সাধারণ বদলে দাগ।');

        $rows = $this->reportRows();
        $this->assertCount(1, $rows, '⛔ মাসের রিপোর্টে সারি নেই।');
        $this->assertSame(app(SignedSettings::class)->labelOf(self::KEY), (string) ((array) $rows->first())['document_no']);
        $this->get(route('accounts.report.show', ['slug' => 'owner-self-approved']))->assertOk()
            ->assertSee(route('system_admin.control-panel'), false);
    }

    public function test_a_sent_back_change_leaves_the_setting_as_it_was(): void
    {
        $second = $this->secondAdmin();
        $before = (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY));

        $this->actingAs($this->owner)->put(route('system_admin.settings.update'), ['settings' => $this->asTheScreenSends([self::KEY => (string) ((int) $before + 100)])]);
        $change = SettingChange::query()->where('key', self::KEY)->where('status', SettingChange::PENDING)->first();
        // ⓘ নিজের বার্তায় থামা — খোঁজ-না-পাওয়ার সাধারণ ত্রুটিতে নয় (Mac, ৭ নভেম্বর ২০২৬: C1 ঐ ত্রুটিতে মরছিল)
        $this->assertNotNull($change, '⛔ সেটিংসের পাতা থেকে জরুরি সেটিং অপেক্ষায় গেল না — এক হাতেই বসল বা হারাল।');

        $this->actingAs($second)->post(route('system_admin.setting-change.reject', $change->public_id), ['note' => 'না'])->assertRedirect();

        $this->assertSame(SettingChange::REJECTED, $change->fresh()->status, '⛔ ফেরতের পরেও বদলটা অপেক্ষায়।');
        $this->assertSame($before, (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY)), '⛔ ফেরত দেওয়া বদলও বসে গেল।');
    }

    public function test_with_nobody_else_to_approve_the_change_is_refused_and_nothing_is_written(): void
    {
        $before = (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY));
        // ⓘ সেটিংসের চাবিওয়ালা একজনই কর্মী চালু — মালিকের নিজের পথ আলাদা
        $only = $this->secondAdmin();
        User::query()->whereKeyNot($only->id)->update(['is_active' => false]);

        $key = 'credit_control.risk_points_block';
        $was = (string) SignedSettings::stored(app(SettingsService::class)->get($key));
        $response = $this->actingAs($only)->put(route('system_admin.settings.update'), ['settings' => $this->asTheScreenSends([$key => (string) ((int) $was + 9)])]);
        $this->assertSame($was, (string) SignedSettings::stored(app(SettingsService::class)->get($key)), '⛔ দ্বিতীয় কেউ নেই, তবু এক হাতে বসে গেল।');

        $this->assertSame($before, (string) SignedSettings::stored(app(SettingsService::class)->get(self::KEY)), '⛔ দ্বিতীয় কেউ নেই, তবু এক হাতে বসে গেল।');
        $this->assertSame(0, SettingChange::query()->count(), '⛔ অনুমোদনের কেউ নেই, তবু অপেক্ষার সারি লেখা হলো — কেউ কখনো ছাড়বে না।');
        $said = implode(' ', (array) $response->getSession()?->get('setting_waits', []));
        $this->assertStringContainsString(trim(explode(':', __('system_admin::settings.change_blocked'))[0]), $said, '⛔ কেন আটকাল তা বলা হলো না।');
    }

    public function test_an_ordinary_setting_still_saves_at_once(): void
    {
        $this->secondAdmin();
        $key = 'hr.show_left_employees';
        $was = (bool) app(SettingsService::class)->get($key);

        $this->actingAs($this->owner)->put(route('system_admin.settings.update'), ['settings' => $this->asTheScreenSends([$key => $was ? null : '1'])]);

        $this->assertSame(! $was, (bool) app(SettingsService::class)->get($key), '⛔ সাধারণ সেটিংও আটকে গেল — কেবল জরুরিগুলো দ্বিতীয় হাত চায়।');
        $this->assertSame(0, SettingChange::query()->count(), '⛔ সাধারণ সেটিংয়ের জন্য অপেক্ষার সারি।');
    }

    public function test_credit_limit_and_salary_settings_are_guarded_too(): void
    {
        $signed = app(SignedSettings::class);

        foreach (['approval.self_limit', 'customer.credit_limit_enabled', 'customer.zero_limit_blocks', 'credit_control.risk_points_block', 'hr.attendance_affects_salary'] as $key) {
            $this->assertTrue($signed->guards($key), "⛔ জরুরি সেটিং পাহারার বাইরে: {$key}");
        }
        $this->assertFalse($signed->guards('hr.show_left_employees'), '⛔ সাধারণ সেটিংও পাহারায় — সব বদল দুই হাতে গেলে কাজ থেমে যায়।');

        // ⓘ ১২ ডিসেম্বর ২০২৬: সেটিংসের পাতা আর রিটেইল সেটিং বসায় [[SettingsWriter]] দিয়ে — পাহারাটা সেখানে থাকতেই হবে
        $this->assertStringContainsString('$this->signed->guards($key)', (string) file_get_contents(app_path('Core/Services/SettingsWriter.php')),
            '⛔ সেটিং বসানোর ভাগের ক্লাসে পাহারা নেই — জরুরি সেটিং এক হাতে বদলানো যায়।');

        foreach (['SystemAdmin/Http/Controllers/SettingsController.php', 'SystemAdmin/Http/Controllers/ControlPanelController.php', 'Accounts/Http/Controllers/AccountsSettingsController.php', 'Pos/Http/Controllers/RetailSettingsController.php'] as $screen) {
            $code = (string) file_get_contents(app_path('Modules/'.$screen));
            $this->assertTrue(str_contains($code, '$signed->guards($key)') || str_contains($code, 'SettingsWriter::class)->apply('),
                "⛔ এই সেটিং-পর্দায় পাহারা নেই — জরুরি সেটিং এখান দিয়ে এক হাতে বদলানো যায়: {$screen}");
        }
    }

    /** @return \Illuminate\Support\Collection<int, mixed> */
    private function reportRows(): \Illuminate\Support\Collection
    {
        $rows = app(\App\Core\Engines\Report\ReportEngine::class)->run(\App\Modules\Accounts\Reports\OwnerSelfApprovedReport::KEY,
            ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()], 1, 200)->rows;

        return collect($rows)->filter(fn ($r) => ((array) $r)['source_type'] === SettingChange::drillSourceType())->values();
    }

    private function secondAdmin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->companies()->attach($this->company, ['is_active' => true]);
        $user->forceFill(['current_company_id' => $this->company->id, 'current_branch_id' => $this->company->defaultBranch()?->id])->save();
        CompanyContext::forCompany($this->company->id, function () use ($user): void {
            $user->givePermissionTo(Permission::findOrCreate(SignedSettings::KEY, 'web'));
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    /**
     * ⓘ পর্দা যা পাঠায় হুবহু তা — প্রতিটা ঘর তার চলতি মানে, শুধু চাওয়া ঘরগুলো বদলানো (null = টিক তোলা)।
     * ⚠️ কেবল একটা চাবি পাঠালে বাকি চালু সুইচগুলো "টিক নেই" পড়ে বন্ধের দিকে যেত — আর জরুরিগুলো (বাকির সীমা, অনুমোদন)
     *   অপেক্ষায় উঠত; দাবিটা তখন ভুল জিনিস মাপত (Mac, ৭ নভেম্বর ২০২৬)। ২৩ ডিসেম্বর ২০২৬: এক চাবির PUT হিসাবের
     *   "পূর্ণ পদ্ধতি" (accounts.full_process) বন্ধ করে দিত, আর মালিকের রিপোর্ট ৪০৪ (nrdbg3) — তাই সব PUT এই পথে।
     *
     * @param  array<string, string|null>  $changes
     * @return array<string, string>
     */
    private function asTheScreenSends(array $changes): array
    {
        $payload = [];
        foreach (app(SettingsService::class)->definitions() as $each => $definition) {
            // ⓘ নিজের পর্দার সেটিং (`owned_by`) এই পর্দা আঁকে না, আর পাঠালে পুরো অনুরোধ ফেরে ([[OwnedSettings]])
            if (($definition['menu'] ?? false) || isset($definition['owned_by']) || ($definition['group'] ?? '') === 'screens') {
                continue;
            }
            $value = app(SettingsService::class)->get($each);
            if ($definition['type'] === 'boolean') {
                if ($value) {
                    $payload[$each] = '1';
                }

                continue;
            }
            // ⓘ খালি ঘর — পাঠানো না পাঠানো এক ("যা ছিল তাই থাক"), তাই "null" লেখা নয়
            if ($value !== null) {
                $payload[$each] = is_scalar($value) ? (string) $value : (string) json_encode($value);
            }
        }

        foreach ($changes as $key => $value) {
            unset($payload[$key]);
            if ($value !== null) {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }
}
