<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Support\CompanyContext;
use App\Models\AuditFieldChange;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⛔ ২৪ ডিসেম্বর ২০২৬, Managio লাইভ: পাসকি দিয়ে ঢোকার সময় (কোম্পানি তখনো বসেনি) মানুষটার সারি বদলাত (শেষ ঢোকা, নিজের শাখা),
 *   অডিটের ঘর-বদল লিখতে গিয়ে কোম্পানির পাহারা "No company in context" ছুঁড়ত — ঢোকাটা 500।
 * ⭐ দাবি: কোম্পানি না বসা অনুরোধেও মানুষটার বদল খাতায় ওঠে, ঘর-বদলের সারিতে তাঁর কোম্পানি বসে, আর কিছু ছোঁড়ে না।
 */
final class ASignInWithNoCompanyYetStillKeepsItsAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_person_saved_before_any_company_is_in_context_is_audited_without_an_error(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $user = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $user->forceFill(['current_company_id' => $company->id])->save();

        CompanyContext::clear();
        $before = AuditFieldChange::query()->withoutGlobalScopes()->count();

        // ⓘ ঢোকার দরজায় যা হয়: সারির একটা ঘর বদলে save()
        // ⛔ ২৪ ডিসেম্বর ২০২৬: ওয়েবের মতো চালানো — কনসোলে পাহারা চুপ থাকে, তাই আগে এই পরীক্ষা সারানোর আগেও সবুজ হতো ([[RequestsLikeTheWeb]])
        $this->asTheWeb(fn () => $user->fresh()->forceFill(['name' => 'Rahim Bhai (signed in)'])->save());

        $rows = AuditFieldChange::query()->withoutGlobalScopes()->where('field', 'name')->get();
        $this->assertGreaterThan($before, AuditFieldChange::query()->withoutGlobalScopes()->count(), '⛔ কোম্পানি ছাড়া অনুরোধে মানুষের বদল খাতায় উঠল না');
        $this->assertSame([$company->id], $rows->pluck('company_id')->map(fn ($id) => (int) $id)->unique()->values()->all(), '⛔ ঘর-বদলের সারিতে মানুষটার কোম্পানি বসেনি');
    }
}
