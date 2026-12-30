<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * যে তালিকার সারির নিজের পাতা আছে, তার সারিতে "অ্যাকশন ▾" আছে (অডিট C-02, ৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ গাড়ির চালান, স্থায়ী সম্পদ, কর্মী আর ভাউচারের তালিকায় পাতাটা খোলা যেত কেবল নম্বর চেপে — মেনু, প্রিভিউ আর ইতিহাস ছিল না।
 */
final class EveryPaperRowOffersItsMenuTest extends TestCase
{
    private const LISTS = [
        'Sales/Resources/views/shipment/index' => 'sales.shipment.show',
        'Sales/Resources/views/quotation/index' => 'sales.quotation.show',
        'Sales/Resources/views/delivery_order/index' => 'sales.delivery_order.show',
        'Sales/Resources/views/gate_pass/index' => 'sales.gate_pass.show',
        'Purchase/Resources/views/requisition/index' => 'purchase.requisition.show',
        'Purchase/Resources/views/rfq/index' => 'purchase.rfq.show',
        'Accounts/Resources/views/asset/index' => 'accounts.asset.show',
        'Accounts/Resources/views/voucher/list' => 'accounts.voucher.show',
        'Hr/Resources/views/employee/index' => 'hr.employee.show',
    ];

    public function test_every_list_whose_rows_have_a_page_opens_it_from_the_row_menu(): void
    {
        foreach (self::LISTS as $view => $route) {
            $this->assertTrue(Route::has($route), "{$route} ঠিকানাটাই নেই।");

            $text = File::get(app_path("Modules/{$view}.blade.php"));

            $this->assertMatchesRegularExpression(
                '/:(view-url|row-menu)="[^"]*'.preg_quote($route, '/').'/',
                $text,
                "{$view} — সারিতে মেনু নেই।",
            );
        }
    }
}
