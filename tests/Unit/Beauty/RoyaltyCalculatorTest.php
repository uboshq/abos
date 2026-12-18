<?php

declare(strict_types=1);

namespace Tests\Unit\Beauty;

use App\Core\Engines\Settlement\RoyaltyCalculator;
use App\Core\Engines\Settlement\RoyaltyTerms;
use App\Modules\Beauty\Services\Franchise\InspectionService;
use PHPUnit\Framework\TestCase;

/** ⭐ নিষ্পত্তি ইঞ্জিন — রয়্যালটির চার রকম, মার্কেটিং, ভ্যাট আর উৎসে কর, মাস্টারের ভাগ; পরিদর্শনের স্কোর (খাঁটি গণিত, ডাটাবেজ লাগে না) */
final class RoyaltyCalculatorTest extends TestCase
{
    public function test_percent_with_marketing_vat_and_withholding(): void
    {
        $r = (new RoyaltyCalculator)->compute(new RoyaltyTerms(2, 'percent', percent: '6', marketingPercent: '2'), '100000', '15', '10');
        $this->assertSame('6000.0000', $r['royalty']);
        $this->assertSame('2000.0000', $r['marketing']);
        $this->assertSame('1200.0000', $r['vat']);
        $this->assertSame('800.0000', $r['wht']);
        $this->assertSame('8400.0000', $r['total_due']);
    }

    public function test_fixed_and_minimum(): void
    {
        $calc = new RoyaltyCalculator;
        $this->assertSame('25000.0000', $calc->compute(new RoyaltyTerms(2, 'fixed', fixed: '25000'), '0', '0', '0')['royalty']);
        $low = $calc->compute(new RoyaltyTerms(2, 'percent', percent: '5', minimum: '10000'), '50000', '0', '0');
        $this->assertSame('10000.0000', $low['royalty']);
        $this->assertSame('10000.0000', $low['workings']['minimum_applied']);
    }

    public function test_tiers_are_marginal(): void
    {
        // ০–১ লাখ ৫%, ১–৩ লাখ ৬%, ৩ লাখের ওপরে ৭% — ৪ লাখ বিক্রিতে ৫০০০ + ১২০০০ + ৭০০০
        $r = (new RoyaltyCalculator)->compute(new RoyaltyTerms(2, 'tier', tiers: [
            ['from' => '300000', 'percent' => '7'], ['from' => '0', 'percent' => '5'], ['from' => '100000', 'percent' => '6'],
        ]), '400000', '0', '0');
        $this->assertSame('24000.0000', $r['royalty']);
        $this->assertCount(3, $r['workings']['tiers']);
    }

    public function test_management_fee_upstream_share_and_negative_sales(): void
    {
        $calc = new RoyaltyCalculator;
        $this->assertSame('8000.0000', $calc->compute(new RoyaltyTerms(2, 'percent', percent: '1', managementFeePercent: '8'), '100000', '0', '0')['royalty']);
        $this->assertSame('1500.0000', $calc->compute(new RoyaltyTerms(2, 'percent', percent: '6', upstreamSharePercent: '25'), '100000', '0', '0')['master_share']);
        $this->assertSame('0.0000', $calc->compute(new RoyaltyTerms(2, 'percent', percent: '6'), '-5000', '15', '10')['total_due']);
    }

    public function test_inspection_score_is_weighted(): void
    {
        $items = [['text' => 'Clean floor', 'weight' => 3], ['text' => 'Sterile tools', 'weight' => 1]];
        $this->assertSame('75.00', InspectionService::score($items, [0 => true, 1 => false]));
        $this->assertSame('100.00', InspectionService::score($items, [0 => true, 1 => true]));
        $this->assertSame('33.33', InspectionService::score(['a', 'b', 'c'], [0 => true]));
    }
}
