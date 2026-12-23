<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Support\CompanyContext;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⛔ সইকারীর রোল কাগজের নিজের কোম্পানিতে — নিরাপত্তা নিরীক্ষা (ক্যাশ/জব, ২৩ ডিসেম্বর ২০২৬)।
 *
 * রোল কোম্পানি ধরে (spatie teams), অথচ ইঞ্জিন রোলগুলো মনে রাখত কেবল মানুষ ধরে ([[ApprovalEngine::roleIds()]])। এক অনুরোধে
 * দুই কোম্পানির কাগজ এলে (বোন-কোম্পানির আদেশ, [[TrackingNotices::orderAwaitsYou()]] — `forCompany()`-এ) দ্বিতীয় কোম্পানিতে
 * প্রথমটার রোল দিয়ে উত্তর আসত: যিনি সেখানে সইকারী তিনি "না", আর যাঁর রোল কেবল প্রথম কোম্পানিতে তিনি "হ্যাঁ"।
 *
 * দাবি: একই ইঞ্জিনে, প্রথমে কোম্পানি ক-এর কাগজ, তারপর কোম্পানি খ-এর — খ-এর কাগজে উত্তর খ-এর রোল ধরে।
 */
final class ASignersRolesAreAskedInThePapersOwnCompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_signers_roles_follow_the_papers_company_inside_one_engine(): void
    {
        $this->seed(DemoSeeder::class);
        $depot = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $mart = Company::query()->where('code', 'FMART')->firstOrFail();

        $signer = User::query()->create(['name' => 'Two-company signer', 'email' => 'two-co-signer@abos.test', 'password' => 'x', 'is_active' => true]);
        $clerk = User::query()->create(['name' => 'Two-company clerk', 'email' => 'two-co-clerk@abos.test', 'password' => 'x', 'is_active' => true]);
        foreach ([$depot, $mart] as $company) {
            $signer->companies()->attach($company->id, ['is_active' => true]);
            $clerk->companies()->attach($company->id, ['is_active' => true]);
        }

        // ⓘ ক-তে "ক-এর সইকারী", খ-তে "খ-এর সইকারী" — দুই কোম্পানিতে দুই রোল
        $roles = [];
        foreach ([$depot, $mart] as $company) {
            CompanyContext::forCompany($company->id, function () use ($company, $signer, &$roles): void {
                $roles[$company->id] = Role::query()->create(['name' => 'Signer of '.$company->code, 'guard_name' => 'web', 'company_id' => $company->id]);
                $signer->givePermissionTo(Permission::findOrCreate('approval.decide', 'web'));
                $signer->assignRole($roles[$company->id]);
                $signer->unsetRelation('roles')->unsetRelation('permissions');
            });
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $ask = function (Company $company) use ($roles, $clerk) {
            return CompanyContext::forCompany($company->id, function () use ($company, $roles, $clerk) {
                $action = 'two_co_'.strtolower($company->code);
                $flow = ApprovalFlow::query()->create(['company_id' => $company->id, 'module' => 'sales', 'action' => $action, 'is_active' => true]);
                ApprovalFlowStep::query()->create(['approval_flow_id' => $flow->id, 'level' => 1,
                    'approver_type' => ApprovalFlowStep::BY_ROLE, 'approver_id' => $roles[$company->id]->id]);

                return app(ApprovalEngine::class)->request(Branch::query()->create(['code' => 'R'.uniqid(), 'name_en' => 'Paper '.$action]),
                    'sales', $action, '5000', null, 'test', $clerk->id);
            });
        };

        $inDepot = $ask($depot);
        $inMart = $ask($mart);
        $engine = app(ApprovalEngine::class);

        $this->assertTrue(CompanyContext::forCompany($depot->id, fn () => $engine->canDecide($inDepot, $signer->fresh())),
            'দাবির ভিত্তি নেই — ক-এর সইকারী ক-এর কাগজে সই দিতে পারেন না।');
        $this->assertTrue(CompanyContext::forCompany($mart->id, fn () => $engine->canDecide($inMart, $signer->fresh())),
            '⛔ একই ইঞ্জিনে আগের কোম্পানির রোল মনে রেখে উত্তর — খ-এর সইকারী খ-এর কাগজে সই দিতে পারছেন না।');
    }
}
