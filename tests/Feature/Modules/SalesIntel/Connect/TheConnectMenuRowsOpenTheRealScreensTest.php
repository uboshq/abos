<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\SalesIntel\Connect;

use Tests\TestCase;

/**
 * মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই আসছে" মেনুগুলো শেষ করো — API চাবি, ABOS সংযোগ আর আমদানি
 * এখন আসল পর্দায় যায়, "শীঘ্রই" পাতায় নয়।
 */
final class TheConnectMenuRowsOpenTheRealScreensTest extends TestCase
{
    public function test_the_three_connect_rows_point_at_their_real_routes(): void
    {
        $module = require base_path('app/Modules/SalesIntel/module.php');
        $routes = [];
        $soonPages = [];
        array_walk_recursive($module, function ($value, $key) use (&$routes, &$soonPages): void {
            if ($key === 'route' && is_string($value)) {
                $routes[] = $value;
            }
            if ($key === 'page' && in_array($value, ['api', 'abos-link', 'import'], true)) {
                $soonPages[] = $value;
            }
        });

        foreach (['sales_intel.connect.keys', 'sales_intel.connect.link', 'sales_intel.connect.import'] as $route) {
            $this->assertContains($route, $routes, $route.' is not in the menu');
        }
        $this->assertSame([], $soonPages, 'a connect row still opens the soon page');
    }
}
