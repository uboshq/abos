<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use Tests\TestCase;

/**
 * ⭐ মালিকের নিয়ম: হেডারের শাখা সবকিছু ফিল্টার করে (abos-64-র পড়া, b5dd4cd9c)।
 *    কমার্সের প্রতিটা তালিকা শাখা মানে — দোকান ধরে (Storefront::viewedIds / inViewedBranch) বা অর্ডার ধরে (OnlineOrder::viewedIds)।
 * ⓘ কোড পড়ে — নতুন তালিকা এলে এখানে তার নাম না থাকলে লাল; কোম্পানি-জোড়া সেটিং (কুরিয়ার, গেটওয়ে) বাদ।
 */
final class EveryCommerceListFollowsTheHeaderBranchTest extends TestCase
{
    private const LISTS = [
        'OrderController' => 'inViewedBranch()',
        'ShopController' => 'inViewedBranch()',
        'ReviewController' => 'Storefront::viewedIds()',
        'PaymentController' => 'OnlineOrder::viewedIds()',
        'ShipmentController' => 'OnlineOrder::viewedIds()',
        'ReferralController' => 'Storefront::viewedIds()',
        'ReturnController' => 'OnlineOrder::viewedIds()',
        'SubscriptionController' => 'Storefront::viewedIds()',
        'FlashSaleController' => 'Storefront::viewedIds()',
        'ListingController' => 'inViewedBranch()',
        'BundleController' => 'Storefront::viewedIds()',
        'QuestionController' => 'Storefront::viewedIds()',
        'ContentPageController' => 'Storefront::viewedIds()',
        'MarketplaceController' => 'Storefront::viewedIds()',
        'FlowController' => 'OnlineOrder::viewedIds()',
        'ExperimentController' => 'inViewedBranch()',
        'QuickController' => 'inViewedBranch()',
        'QuoteController' => 'inViewedBranch()',
        'ReportController' => 'shopIds(',
        'TradeMemberController' => 'inViewedBranch()',
        'TradeCatalogController' => 'inViewedBranch()',
        'SearchWordController' => 'inViewedBranch()',
        'PickListController' => 'inViewedBranch()',
        'OrderExportController' => 'inViewedBranch()',
        'ShopPauseController' => 'inViewedBranch()',
        'CodBlockController' => 'inViewedBranch()',
        'ShopNoticeController' => 'inViewedBranch()',
        'OrderNoteController' => 'inViewedBranch()',
        'OrderBulkController' => 'inViewedBranch()',
        'OrderHoldController' => 'inViewedBranch()',
        'OrderEditController' => 'inViewedBranch()',
        // ⓘ পরে আসা দুই তালিকা — দুটোই দোকান ধরে শাখা মানে (rt22b-তে কোড পড়ে দেখা)
        'AbandonedCartController' => 'Storefront::viewedIds()',
        'FreeDeliveryController' => 'Storefront::viewedIds()',
    ];

    /** ⓘ শাখা নয়, কোম্পানির সেটিং; পণ্যের ছবি পণ্যের নিজের — পণ্য কোম্পানি-জোড়া, শাখার নয় (ListingPhotoController, rt22b) */
    private const COMPANY_WIDE = ['CourierController', 'GatewayController', 'ListingPhotoController'];

    public function test_every_commerce_list_asks_for_the_viewed_branch(): void
    {
        foreach (self::LISTS as $controller => $needle) {
            $code = (string) file_get_contents(app_path('Modules/Commerce/Http/Controllers/'.$controller.'.php'));
            $this->assertStringContainsString($needle, $code, "⛔ {$controller}-এর তালিকা হেডারের শাখা মানে না");
        }

        // ⓘ ShipmentController-এর তিন জায়গা: তালিকা, বকেয়া COD-এর সারাংশ, লেবেল ছাপা (৩১ ডিসেম্বর ২০২৬)
        $ship = (string) file_get_contents(app_path('Modules/Commerce/Http/Controllers/ShipmentController.php'));
        $this->assertSame(3, substr_count($ship, 'OnlineOrder::viewedIds()'), '⛔ কুরিয়ারের তালিকা, বকেয়া COD-এর সারাংশ বা লেবেল শাখা মানে না');
    }

    public function test_no_index_screen_is_left_out(): void
    {
        foreach (glob(app_path('Modules/Commerce/Http/Controllers/*Controller.php')) ?: [] as $file) {
            $name = basename($file, '.php');
            $code = (string) file_get_contents($file);

            if (! str_contains($code, 'public function index(') || in_array($name, self::COMPANY_WIDE, true)) {
                continue;
            }

            $this->assertArrayHasKey($name, self::LISTS, "⛔ {$name}-এর তালিকা এই দাবিতে নেই — শাখা মানে কিনা দেখে যোগ করুন");
        }
    }
}
