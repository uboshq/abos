<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Support\CompanyContext;
use App\Core\Support\EveryCreate;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ "+" বোতামে প্রতিটা তৈরির পাতা — মালিক, ৩০ ও ৩১ ডিসেম্বর ২০২৬: "প্লাস বাটন ক্রিয়েটগুলো প্লাস বাটনে ঢুকবে … সবগুলো 100% শেষ করো"।
 */
final class ThePlusHoldsEveryCreatePageTest extends TestCase
{
    use RefreshDatabase;

    /** ⛔ নতুন তৈরির পাতা নীরবে "+"-এর বাইরে থাকে না — নাম না পেলে এখানেই লাল */
    public function test_every_create_page_has_a_name_in_both_languages(): void
    {
        $pages = EveryCreate::pages();
        $this->assertGreaterThan(140, count($pages), '⛔ তৈরির পাতাই প্রায় পাওয়া যায়নি — খোঁজটা অন্ধ।');

        $nameless = [];
        foreach (array_keys($pages) as $name) {
            $entries = app(EveryCreate::class)->entries($name);
            foreach ($entries === [] ? [['', []]] : $entries as [$label]) {
                if ($label === '' || __($label, [], 'bn') === $label || __($label, [], 'en') === $label) {
                    $nameless[] = $name.' '.$label;
                }
            }
        }

        $this->assertSame([], $nameless, "⛔ \"+\"-এ এদের নাম নেই — তালিকার মেনু-সারি, নইলে create_menu.labels:\n".implode("\n", $nameless));
    }

    public function test_every_closed_door_is_a_real_page_with_a_reason(): void
    {
        foreach (config('create_menu.closed') as $name => $why) {
            $this->assertTrue(Route::has($name), "⛔ {$name} নামে কোনো পাতা নেই — সারিটা নামান।");
            $this->assertGreaterThan(10, strlen((string) $why), "⛔ {$name}: কারণ নেই");
        }
    }

    public function test_the_owner_gets_them_by_module_with_the_open_module_first_and_every_link_opens(): void
    {
        $owner = $this->owner();
        $modules = $this->actingAs($owner)->getJson(route('search', ['create' => 1, 'here' => 'master_data']))->assertOk()->json('modules');

        $this->assertSame('master_data', $modules[0]['code'], '⛔ যে মডিউলে আছেন সেটা আগে নয়');
        $urls = collect($modules)->pluck('rows')->flatten(1)->pluck('url');
        $this->assertContains(route('system_admin.user.create'), $urls->all());
        $this->assertContains(route('master_data.bank.create'), $urls->all());
        $this->assertNotContains(route('sales.invoice.create'), $urls->all(), '⛔ খালি বিলের দরজা আবার খুলেছে');
        $this->assertGreaterThan(80, $urls->count());
        $this->assertSame($urls->unique()->count(), $urls->count(), '⛔ একই পাতা দুবার');

        $broken = [];
        foreach ($urls as $url) {
            $status = $this->get($url)->getStatusCode();
            if (in_array($status, [403, 404, 500], true)) {
                $broken[] = "{$status} {$url}";
            }
        }
        $this->assertSame([], $broken, "⛔ \"+\"-এর এই লিংক খোলে না:\n".implode("\n", $broken));
    }

    public function test_a_person_with_no_keys_gets_nothing(): void
    {
        $owner = $this->owner();
        $clerk = User::factory()->create(['is_active' => true, 'current_company_id' => $owner->current_company_id]);
        $clerk->companies()->syncWithoutDetaching([CompanyContext::id()]);

        $this->actingAs($clerk)->getJson(route('search', ['create' => 1]))->assertOk()->assertExactJson(['modules' => []]);
    }

    private function owner(): User
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        return User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }
}
