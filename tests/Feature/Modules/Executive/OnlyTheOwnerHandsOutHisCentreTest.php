<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Executive;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Executive\Notifications\MorningSummary;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ মালিকের উত্তর, ১০ অক্টোবর ২০২৬ — মালিকের কেন্দ্র:
 *   ৪. "যাবে alaminsuv@gmail.com এ" — প্রতিদিন সকালে আগের দিনের সারাংশ।
 *   ৬. "অনলি আমি দেখব আর আমার একটা সেকেন্ড রোলেও যাতে দেখতে পারি অনুমতি দিয়ে"।
 *   ১. "সম্পূর্ণ আলাদা হবে" — সিস্টেম প্রশাসনের ঠিক নিচে।
 */
final class OnlyTheOwnerHandsOutHisCentreTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->company = Company::query()->findOrFail($this->owner->current_company_id);
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
    }

    /** ⭐ মালিক নিজে দ্বিতীয় রোলে চাবিটা দিতে পারেন। */
    public function test_the_owner_gives_his_second_role_the_centre(): void
    {
        $this->actingAs($this->owner);

        $this->post(route('system_admin.role.store'), [
            'name' => 'মালিকের সহকারী',
            'permissions' => ['executive.view'],
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Role::query()->where('name', 'মালিকের সহকারী')->firstOrFail()->hasPermissionTo('executive.view'));
    }

    /**
     * ⛔ চাবি হাতে থাকা রোল-রক্ষকও সেটা আরেক রোলে ছড়াতে পারেন না — একই মানুষ, অন্য চাবিতে পারেন।
     */
    public function test_a_role_keeper_holding_the_key_cannot_pass_it_on(): void
    {
        $this->actingAs($this->keeperWith(['system_admin.role.manage', 'executive.view', 'sales.invoice.view']));

        $this->post(route('system_admin.role.store'), [
            'name' => 'ছড়ানো চাবি',
            'permissions' => ['executive.view'],
        ])->assertSessionHasErrors('permissions');

        $this->assertNull(Role::query()->where('name', 'ছড়ানো চাবি')->first(), '⛔ মালিকের কেন্দ্রের চাবি মালিক ছাড়া আরেকজন ছড়াল।');

        $this->post(route('system_admin.role.store'), [
            'name' => 'সাধারণ চাবি',
            'permissions' => ['sales.invoice.view'],
        ])->assertSessionHasNoErrors();
    }

    /**
     * ⛔ চাবি-ধরা রোলটা মানুষকে দেওয়াও কেবল মালিকের — ec, Executive লাইন-নিরীক্ষা, ১৪ অক্টোবর ২০২৬।
     *
     * ⓘ আগে কেবল রোলে চাবি বসানো বন্ধ ছিল: চাবি আর মানুষ সামলানোর চাবি যাঁর, তিনি নিজের রোলটাই যে কাউকে দিতে পারতেন,
     * আর সে মানুষ তখন সব কোম্পানির টাকা দেখতেন।
     */
    public function test_a_keeper_holding_the_key_cannot_hand_his_role_to_someone_else(): void
    {
        $director = $this->keeperWith(['system_admin.user.manage', 'executive.view']);
        $role = CompanyContext::forCompany($this->company->id, fn () => Role::query()->with('permissions')->where('name', 'role-keeper')->firstOrFail());

        $clerk = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $clerk->companies()->attach($this->company->id, ['is_active' => true]);

        $this->assertFalse($director->can('grantRole', [$clerk, $role]), '⛔ মালিক ছাড়া আরেকজন মালিকের কেন্দ্রের রোল দিতে পারছেন।');
        $this->assertTrue($this->owner->can('grantRole', [$clerk, $role]), 'মালিকের নিজের হাতও বাঁধা পড়েছে।');

        $this->actingAs($director)
            ->put(route('system_admin.user.update', $clerk), [
                'name' => $clerk->name,
                'email' => $clerk->email,
                'locale' => 'bn',
                'is_active' => '1',
                'roles' => ['role-keeper'],
                'companies' => [$this->company->id],
                'default_branch' => [$this->company->id => $this->company->defaultBranch()?->id],
            ])
            ->assertSessionHasErrors('roles');

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        CompanyContext::forCompany($this->company->id, function () use ($clerk): void {
            $this->assertFalse($clerk->fresh()->hasRole('role-keeper'), '⛔ কেরানি মালিকের কেন্দ্রের চাবিসহ রোল পেয়ে গেলেন।');
        });
    }

    /** ⭐ সকালের মেইল — গতকালের রাতের হিসাব, বাংলায়, `.env`-এর ঠিকানায়। */
    public function test_the_morning_mail_carries_yesterdays_figures_to_the_owners_address(): void
    {
        Notification::fake();
        config(['abos.executive.mail_to' => 'alaminsuv@gmail.com']);

        Carbon::setTestNow(Carbon::yesterday()->setTime(23, 55));
        $this->artisan('abos:owner-snapshot')->assertSuccessful();
        Carbon::setTestNow();

        $this->artisan('abos:owner-morning-mail')->assertSuccessful();

        Notification::assertSentTo(
            new AnonymousNotifiable,
            MorningSummary::class,
            function (MorningSummary $mail, array $channels, AnonymousNotifiable $to): bool {
                $message = $mail->toMail($to);
                $text = implode("\n", $message->introLines);

                return ($to->routes['mail'] ?? null) === 'alaminsuv@gmail.com'
                    && str_contains($message->subject, Carbon::yesterday()->toDateString())
                    && str_contains($text, 'বিক্রি')
                    && ! str_contains($text, 'রাতের হিসাব পাওয়া যায়নি');
            },
        );
    }

    /**
     * ⭐ কোম্পানির "প্রতিদিনের মেইল" বন্ধ থাকলে সকালের মেইলেও সে নেই — মালিক, ৯ নভেম্বর ২০২৬: "sudu adi Corporation er theke mail
     * dibe baki duto companyr mail off rakbe pore calu korbo"। আর সবগুলো বন্ধ হলে মেইলই নয়।
     */
    public function test_a_company_with_its_daily_mail_off_is_left_out_of_the_morning_mail(): void
    {
        Notification::fake();
        config(['abos.executive.mail_to' => 'alaminsuv@gmail.com']);

        $companies = $this->owner->companies()->where('companies.is_active', true)->orderBy('companies.id')->get();
        $this->assertGreaterThanOrEqual(2, $companies->count(), 'প্রস্তুতিটাই ভুল — মালিকের দুই কোম্পানি লাগে।');
        $kept = $companies->firstWhere('id', $this->company->id);
        $off = $companies->reject(fn ($c) => $c->id === $this->company->id);

        foreach ($off as $company) {
            CompanyContext::forCompany($company->id, fn () => app(\App\Core\Services\SettingsService::class)->set('executive.daily_mail_enabled', false));
        }

        Carbon::setTestNow(Carbon::yesterday()->setTime(23, 55));
        $this->artisan('abos:owner-snapshot')->assertSuccessful();
        Carbon::setTestNow();

        $this->artisan('abos:owner-morning-mail')->assertSuccessful();

        Notification::assertSentTo(new AnonymousNotifiable, MorningSummary::class,
            function (MorningSummary $mail, array $channels, AnonymousNotifiable $to) use ($kept, $off): bool {
                $html = (string) $mail->toMail($to)->render();
                // ⓘ কোম্পানির নাম `name()` — `name` কলাম নেই, `name_en`/`name_bn` আছে (Mac, ১০ নভেম্বর ২০২৬: "Company::name must return a relationship")
                $this->assertStringContainsString(e($kept->name()), $html, '⛔ চালু কোম্পানিটাই সকালের মেইলে নেই।');
                foreach ($off as $company) {
                    foreach (array_filter([$company->name_en, $company->name_bn]) as $name) {
                        $this->assertStringNotContainsString(e($name), $html, "⛔ মেইল বন্ধ, তবু '{$name}' সকালের মেইলে।");
                    }
                }

                return true;
            });

        // ⓘ শেষটাও বন্ধ — তখন কিছুই যায় না
        Notification::fake();
        CompanyContext::forCompany($kept->id, fn () => app(\App\Core\Services\SettingsService::class)->set('executive.daily_mail_enabled', false));
        $this->artisan('abos:owner-morning-mail')->assertSuccessful();
        Notification::assertNothingSent();
    }

    /** ⓘ ঠিকানা বসানো না থাকলে কিছুই যায় না, ভুলও হয় না — ABOS অনেক ব্যবসায় বিক্রি হয়। */
    public function test_with_no_address_nothing_is_sent(): void
    {
        Notification::fake();
        config(['abos.executive.mail_to' => '']);

        $this->artisan('abos:owner-morning-mail')->assertSuccessful();

        Notification::assertNothingSent();
    }

    /**
     * ⭐ সম্পূর্ণ আলাদা ভাঁজ, সিস্টেমের ভাগে সবার আগে।
     *
     * ⓘ ১০ অক্টোবর ২০২৬-এ ছিল "সিস্টেম প্রশাসনের ঠিক নিচে"; মালিক ১৬ ডিসেম্বর ২০২৬ আন্তর্জাতিক ক্রম দিলেন (b570c646f) —
     *   মালিকের কেন্দ্র সিস্টেমের ভাগের মাথায় (১), প্রশাসন শেষে (৮০)। দাবি এখন সেই ক্রম ধরে: একই ভাগ, আর ভাগের অন্য
     *   প্রতিটা মডিউলের আগে (সমান ক্রমও নয়)।
     */
    public function test_the_centre_sits_right_below_system_administration(): void
    {
        $executive = require base_path('app/Modules/Executive/module.php');
        $system = require base_path('app/Modules/SystemAdmin/module.php');

        $this->assertSame($system['nav']['section'], $executive['nav']['section']);
        $this->assertLessThan($system['nav']['order'], $executive['nav']['order'], 'the centre stands above administration');

        foreach (app(\App\Core\Module\ModuleRegistry::class)->all() as $module) {
            if ($module->code === 'executive' || ($module->nav['section'] ?? null) !== $executive['nav']['section']) {
                continue;
            }
            $this->assertGreaterThan($executive['nav']['order'], (int) ($module->nav['order'] ?? 0),
                "⛔ {$module->code} মালিকের কেন্দ্রের আগে বা সমান ক্রমে — কেন্দ্র সিস্টেমের ভাগের মাথায় (মালিক, ১৬ ডিসেম্বর ২০২৬)");
        }
    }

    /** @param  list<string>  $keys */
    private function keeperWith(array $keys): User
    {
        $user = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $user->companies()->attach($this->company->id, ['is_active' => true]);

        CompanyContext::forCompany($this->company->id, function () use ($user, $keys): void {
            $role = Role::create(['name' => 'role-keeper', 'guard_name' => 'web']);
            $role->givePermissionTo(array_map(fn (string $k) => Permission::findOrCreate($k, 'web'), $keys));
            $user->assignRole($role);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }
}
