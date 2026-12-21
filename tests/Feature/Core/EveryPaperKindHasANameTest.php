<?php

namespace Tests\Feature\Core;

use App\Core\Support\SourceName;
use Tests\TestCase;

/**
 * ⭐ পর্দায় কাগজের ধরনের নাম, চাবি নয় — পুরো-সফটওয়্যার অডিট, ২১ ডিসেম্বর ২০২৬
 * (পণ্যের পাতা আর খতিয়ানে `core.source.stock_adjustment` বসত; খাতার ১৬টা জোড়া ধরন নামহীন ছিল)।
 */
class EveryPaperKindHasANameTest extends TestCase
{
    public function test_a_plain_kind_takes_its_name(): void
    {
        app()->setLocale('en');
        $this->assertSame('Stock adjustment', SourceName::of('stock_adjustment'));
        $this->assertSame('Opening stock', SourceName::of('opening_stock'));
    }

    public function test_a_joined_kind_is_its_base_name_and_its_tail(): void
    {
        app()->setLocale('en');
        $this->assertSame('Sales Invoice (reversal)', SourceName::of('sales_invoice:reversal'));
        $this->assertSame('Purchase Bill (free goods, cancelled)', SourceName::of('purchase_bill:free:cancel'));

        app()->setLocale('bn');
        $this->assertStringContainsString('উল্টানো', SourceName::of('sales_invoice:reversal'));
    }

    public function test_an_unknown_kind_reads_as_words_never_as_a_key(): void
    {
        foreach (['en', 'bn'] as $locale) {
            app()->setLocale($locale);
            $name = SourceName::of('some_new_kind:odd_tail');
            $this->assertStringNotContainsString('core.', $name);
            $this->assertStringNotContainsString('_', $name);
        }
        $this->assertSame('', SourceName::of(null));
    }
}
