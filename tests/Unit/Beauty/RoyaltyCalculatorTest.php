<?php

declare(strict_types=1);

namespace Tests\Unit\Beauty;

use App\Modules\Beauty\Models\Franchise\FranchiseAgreement;
use App\Modules\Beauty\Services\Franchise\InspectionService;
use App\Modules\Beauty\Services\Franchise\RoyaltyCalculator;
use Tests\TestCase;

/** ⭐ বিউটি ফ্র্যাঞ্চাইজ — রয়্যালটির চার রকম, মার্কেটিং, ভ্যাট আর উৎসে কর; পরিদর্শনের স্কোর */
final class RoyaltyCalculatorTest extends TestCase
{
    private function agreement(array $attrs): FranchiseAgreement
    {
        $a = new FranchiseAgreement;
        $a->forceFill($attrs + ['type' => 'unit', 'marketing_percent' => '0']);

        return $a;
    }

    public function test_percent_with_marketing_vat_and_withholding(): void
    {
        $r = (new RoyaltyCalculator)->compute($this->agreement(['royalty' => ['mode' => 'percent', 'percent' => '6'], 'marketing_percent' => '2']), '100000', '15', '10');
        $this->assertSame('6000.0000', $r['royalty']);
        $this->assertSame('2000.0000', $r['marketing']);
        $this->assertSame('1200.0000', $r['vat']);
        $this->assertSame('800.0000', $r['wht']);
        $this->assertSame('8400.0000', $r['total_due']);
    }

    public function test_fixed_and_minimum(): void
    {
        $calc = new RoyaltyCalculator;
        $this->assertSame('25000.0000', $calc->compute($this->agreement(['royalty' => ['mode' => 'fixed', 'fixed' => '25000']]), '0', '0', '0')['royalty']);
        $low = $calc->compute($this->agreement(['royalty' => ['mode' => 'percent', 'percent' => '5', 'minimum' => '10000']]), '50000', '0', '0');
        $this->assertSame('10000.0000', $low['royalty']);
        $this->assertSame('10000.0000', $low['workings']['minimum_applied']);
    }

    public function test_tiers_are_marginal(): void
    {
        // ০–১ লাখ ৫%, ১–৩ লাখ ৬%, ৩ লাখের ওপরে ৭% — ৪ লাখ বিক্রিতে ৫০০০ + ১২০০০ + ৭০০০
        $r = (new RoyaltyCalculator)->compute($this->agreement(['royalty' => ['mode' => 'tier', 'tiers' => [
            ['from' => '300000', 'percent' => '7'], ['from' => '0', 'percent' => '5'], ['from' => '100000', 'percent' => '6'],
        ]]]), '400000', '0', '0');
        $this->assertSame('24000.0000', $r['royalty']);
        $this->assertCount(3, $r['workings']['tiers']);
    }

    public function test_management_fee_and_negative_sales(): void
    {
        $calc = new RoyaltyCalculator;
        $this->assertSame('8000.0000', $calc->compute($this->agreement(['type' => 'management', 'management_fee_percent' => '8', 'royalty' => ['mode' => 'percent', 'percent' => '1']]), '100000', '0', '0')['royalty']);
        $this->assertSame('0.0000', $calc->compute($this->agreement(['royalty' => ['mode' => 'percent', 'percent' => '6']]), '-5000', '15', '10')['total_due']);
    }

    public function test_inspection_score_is_weighted(): void
    {
        $items = [['text' => 'Clean floor', 'weight' => 3], ['text' => 'Sterile tools', 'weight' => 1]];
        $this->assertSame('75.00', InspectionService::score($items, [0 => true, 1 => false]));
        $this->assertSame('100.00', InspectionService::score($items, [0 => true, 1 => true]));
        $this->assertSame('33.33', InspectionService::score(['a', 'b', 'c'], [0 => true]));
    }
}
