<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Service;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\MasterData\Models\Tax;
use App\Modules\Service\Services\ServiceProducts;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ১৯ ডিসেম্বর ২০২৬ — সার্ভিসের ফাঁক ২৪: মজুরি/ফি/আনা-নেওয়ার সেবা পণ্যে ভ্যাট ([[ServiceProducts::withTax()]])।
 *
 * ⓘ যা ধরে: সেটিং ফাঁকা হলে কর নেই; কোড দিলে সেবা পণ্যে সেই কর বসে; হাতে বেছে রাখা কর বদলায় না।
 */
final class TheLabourCarriesItsVatTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_service_tax_code_lands_on_the_service_products(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $settings = app(SettingsService::class);
        $settings->set('service.enabled', true);

        $tax = Tax::query()->where('is_active', true)->first();
        $this->assertNotNull($tax, 'ⓘ সাজানো ভুল: বীজে কোনো চালু কর নেই।');
        $products = app(ServiceProducts::class);

        $this->assertNull($products->for('service.labour_code')->tax_id, 'সেটিং ফাঁকা — কর নয়।');

        $settings->set('service.tax_code', (string) $tax->code);
        $this->assertSame((int) $tax->id, (int) $products->for('service.labour_code')->fresh()->tax_id, '⛔ মজুরির সেবা পণ্যে ভ্যাট বসেনি।');
        $this->assertSame((int) $tax->id, (int) $products->for('service.diagnosis_code')->fresh()->tax_id);

        $other = Tax::query()->where('is_active', true)->whereKeyNot($tax->id)->first();
        if ($other !== null) {
            $labour = $products->for('service.labour_code');
            $labour->forceFill(['tax_id' => $other->id])->save();
            $this->assertSame((int) $other->id, (int) $products->for('service.labour_code')->fresh()->tax_id, '⛔ হাতে বাছা কর বদলে গেছে।');
        }
    }
}
