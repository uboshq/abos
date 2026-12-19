<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Engines\Print\PaperSize;
use App\Core\Support\Barcode;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ রসিদ আর বারকোড লেবেলের সব মাপ — ছোট থেকে বড় (মালিক, ১৩ ডিসেম্বর ২০২৬: "৪০ mm হয়, ৩৮ mm হয়, যত ছোটো হয় যত বড়
 * হয় সর্বোচ্চ সবগুলা সাইজেই রাখতে হবে")।
 *
 * ⛔ আগে রসিদে কেবল 80/58mm আর লেবেলে A4/80/58mm। এখন রসিদ রোল ৩৮–১১২mm, স্টিকার ১৫×১০–১০০×১৫০mm; প্রতিটা স্টিকার মাপে
 * এক পাতা = এক স্টিকার, আর পাতার মাপটাই স্টিকারের মাপ।
 */
final class EveryLabelAndReceiptSizeIsOfferedTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_roll_and_sticker_size_is_known_and_labelled_smallest_first(): void
    {
        $rolls = PaperSize::receiptRolls();
        $this->assertSame('38mm', $rolls[0]);
        $this->assertSame('112mm', end($rolls));
        $this->assertContains('40mm', $rolls);
        $this->assertContains('58mm', $rolls);
        $this->assertContains('80mm', $rolls);

        foreach ($rolls as $roll) {
            $size = PaperSize::of($roll);
            $this->assertTrue($size->isThermal, "{$roll} রোল থার্মাল নয়");
            $this->assertSame((float) (int) $roll, (float) $size->format[0]);
            $this->assertStringNotContainsString('core.print', $size->label(), "{$roll}-এর নাম অনুবাদ হয়নি");
        }

        // ⓘ পুরনো দুটো মাপ আগের মতোই
        $this->assertSame([58, 3000], PaperSize::of('58mm')->format);
        $this->assertSame(3, PaperSize::of('58mm')->maxColumns());
        $this->assertSame(4, PaperSize::of('80mm')->maxColumns());
        $this->assertSame(2, PaperSize::of('38mm')->maxColumns());

        $stickers = PaperSize::labelSizes();
        $this->assertSame('label-15x10', $stickers[0]);
        $this->assertSame('label-100x150', end($stickers));

        foreach ($stickers as $sticker) {
            $size = PaperSize::of($sticker);
            $this->assertTrue($size->isLabel);
            $this->assertFalse($size->isThermal, 'স্টিকারের উচ্চতা ছাঁটা যাবে না');
            $this->assertStringNotContainsString('core.print', $size->label());
        }

        $this->assertSame([40, 30], PaperSize::of('label-40x30')->format);

        // ⛔ দাগ mPDF-এর নিজের ট্যাগে — inline-block ঘর mPDF আঁকত না, লেবেলে দাগ উঠত না (১৩ ডিসেম্বর ২০২৬)
        $bars = Barcode::pdf('T-PRD-01', 13.5, 4);
        // ⓘ ছক আমাদের নিজের (সংখ্যা জোড়ায়, MRG ২০ ডিসেম্বর ২০২৬) — mPDF-কে C128RAW হয়ে ([[Barcode::symbols()]])
        $this->assertStringContainsString('<barcode code="'.implode(' ', Barcode::symbols('T-PRD-01')).'" type="C128RAW"', $bars);
        preg_match('/size="([\d.]+)"/', $bars, $m);
        $this->assertLessThanOrEqual(13.5, (array_sum(Barcode::bars('T-PRD-01')) + 8) * 0.381 * (float) $m[1],
            '১৫mm স্টিকারে দাগ স্টিকারের বাইরে যায়');

        // ⓘ বিক্রয়ের ছাপা রসিদ রোল চেনে — ৪০mm বাছলে ৪০mm-ই, A4-এ নেমে যায় না
        $this->assertSame('40mm', PaperSize::chosen('40mm', null));
        $this->assertSame('a4', PaperSize::chosen('label-40x30', null), 'স্টিকার কোনো ডকুমেন্টের কাগজ নয়');
    }

    public function test_the_label_page_offers_every_size_and_prints_one_sticker_per_page(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $page = $this->get(route('inventory.label.index'))->assertOk();
        foreach (['label-15x10', 'label-100x150', '38mm', '112mm', 'a4'] as $paper) {
            $page->assertSee('value="'.$paper.'"', false);
        }

        // ⓘ রিটেইল সেটিংয়ে মাপের নাম মানুষের ভাষায় — কাঁচা "38mm" নয় (আগে সংজ্ঞায় না-থাকা চাবি খুঁজত বলে কখনো বসেনি)
        if (Route::has('pos.settings')) {
            $this->get(route('pos.settings'))->assertOk()
                ->assertSee(PaperSize::of('38mm')->label())
                ->assertSee(PaperSize::of('label-100x150')->label());
        }

        $ids = Product::query()->orderBy('id')->limit(2)->pluck('id')->all();

        foreach (['label-15x10', 'label-40x30', 'label-100x150', '40mm'] as $paper) {
            $pdf = $this->get(route('inventory.label.print', ['products' => $ids, 'copies' => 3, 'paper' => $paper]))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();

            if (str_starts_with($paper, 'label-')) {
                // ⓘ ২ পণ্য × ৩ কপি = ৬ স্টিকার = ৬ পাতা — একটাও এক পাতায় আঁটানো নয়
                $this->assertSame(6, preg_match_all('#/Type\s*/Page[^s]#', (string) $pdf), "{$paper}: প্রতি স্টিকারে এক পাতা নয়");
            }
        }
    }
}
