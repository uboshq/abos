<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⓘ ডেমোতে /beauty/classes 500 দিত (abos-64, 19 ডিসেম্বর 2026): বসা অতিথিদের নাম `customers.name` থেকে পড়া হত, অথচ কলামটা নেই
 *   (name_en/name_bn)। ক্লাস বা আসন না থাকলেও প্রশ্নটা চলত, তাই খালি পাতাতেই ভাঙত।
 */
final class TheClassPageOpensWithItsSeatedGuestsNamedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_class_page_opens(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, (int) $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(SettingsService::class)->set('beauty.enabled', true);

        $this->get('/beauty/classes')->assertOk();
    }
}
