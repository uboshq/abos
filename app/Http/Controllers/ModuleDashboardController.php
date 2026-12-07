<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Engines\Dashboard\DashboardEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\FioriLaunchpad;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * যেকোনো মডিউলের ড্যাশবোর্ড — একটাই কন্ট্রোলার।
 *
 * ── কেন কোরে, প্রতিটা মডিউলে নয় ──────────────────────────────────────
 * বারোটা মডিউলে বারোটা কন্ট্রোলার মানে বারো জায়গায় একই কাজ: মেনু
 * তোলা, অনুমতি দেখা, ভিউ ডাকা। একটায় বদল আনলে বাকি এগারোটা পিছিয়ে
 * থাকত, আর কেউ সেটা খেয়াল করত না যতক্ষণ না দুইটা পর্দা পাশাপাশি দেখা হয়।
 *
 * ── কোর তবু কোনো মডিউলের নাম জানে না ─────────────────────────────────
 * `{module}` ঠিকানা থেকে আসে আর [[ModuleRegistry]]-তে মেলানো হয়। কোরে
 * `['inventory', 'sales', …]` বলে কোনো তালিকা নেই — নতুন মডিউল কেবল
 * `module.php`-তে ঘোষণা করলেই তার ড্যাশবোর্ড কাজ করে (§১৯.৭)।
 */
class ModuleDashboardController extends Controller
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly DashboardEngine $engine,
    ) {}

    public function show(Request $request, string $module): View
    {
        /*
         * ⭐ SAP রূপে স্পেসের পাতা — মডিউলের ড্যাশবোর্ড না থাকলে (বা তার চাবি না থাকলে) কেবল টালির ভাগগুলো, যাতে উপরের পটির
         *   প্রতিটা স্পেস একটা পাতা খোলে (মালিক, ২০ নভেম্বর ২০২৬; [[FioriLaunchpad]])।
         * ⓘ টালি মেনুর ডাটা থেকে, তাই যা মেনুতে নেই তা এখানেও নেই; মেনুতে মডিউলটাই না থাকলে নিচের আগের দরজাগুলো (৪০৪/৪০৩)
         *   আগের মতোই উত্তর দেয়। ⛔ অন্য সব রূপে এই শাখা ছোঁয়াই হয় না — আচরণ হুবহু আগের।
         */
        if (FioriLaunchpad::on() && ! $this->opensBoard($request, $module)) {
            $menu = $this->menu->forUser($request->user());
            $space = FioriLaunchpad::space($menu, $module);

            if ($space !== null) {
                return view('dashboard.fiori-space', [
                    'menu' => $menu,
                    'module' => $module,
                    'space' => $space,
                ]);
            }
        }

        /*
         * ── কেন ৪০৪, ৫০০ নয় ─────────────────────────────────────────
         * `{module}` ঠিকানার অংশ, তাই যেকোনো লেখা আসতে পারে — পুরনো
         * বুকমার্ক, হাতে টাইপ, বা মুছে ফেলা মডিউল। ইঞ্জিন ব্যতিক্রম
         * ছোড়ে, আর সেটা এখানে না ধরলে ব্যবহারকারী একটা ভাঙা পাতা
         * দেখতেন — অথচ ঘটনাটা স্বাভাবিক: **এমন কোনো পাতা নেই।**
         */
        if (! $this->engine->has($module)) {
            throw new NotFoundHttpException;
        }

        $user = $request->user();

        /*
         * ── দরজাটাও বন্ধ, কেবল সংখ্যাগুলো নয় ─────────────────────────
         * ইঞ্জিন চাবিহীন সংখ্যা ঢাকে আর চাবিহীন টাইল বাদ দেয়। কিন্তু
         * **পাতাটা নিজে** ৩১ আগস্ট পর্যন্ত যেকোনো লগইন-করা মানুষের
         * জন্য খোলা ছিল: মেনুতে সারিটা না দেখলেও ঠিকানা টাইপ করলেই
         * শিরোনাম, উপশিরোনাম আর কাঠামোটা দেখা যেত।
         *
         * `EveryRouteIsGuardedTest` সেটা ধরেছে (২ সেপ্টেম্বর ২০২৬)।
         * চাবিটা মডিউলের নিজের মেনু-সারি থেকে আসে, তাই কোর এখানেও
         * কোনো মডিউলের নাম জানে না (§১৯.৭)।
         */
        $permission = $this->engine->permissionFor($module);

        abort_if($permission === null, 403);

        $this->authorize($permission);

        $dashboard = $this->engine->for($module, $user);

        /*
         * ⭐ নতুন রূপ সুইচের পেছনে — মালিক: "সব ড্যাশবোর্ড শেষ করে একসাথে সুইচ" (২ অক্টোবর ২০২৬)।
         * ⓘ সংজ্ঞা একটাই, কেবল সাজানো আলাদা; বন্ধ থাকলে পুরনো পর্দা হুবহু ([[config abos.dashboards_v2]])।
         */
        return view(config('abos.dashboards_v2') ? 'dashboard.module-v2' : 'dashboard.module', [
            'menu' => $this->menu->forUser($user),
            'module' => $module,
            // ⓘ নিজের সারিতে আঁকা বোর্ড পাতায় কেবল সারিগুলো দেখায় ([[DashboardDefinition::forPage()]]); হোম ও ফোন পুরো সংজ্ঞা পড়ে
            // ⭐ নিজের রূপে প্রথম পর্দায় বারোটা চার্ট — বাকি সূচক আর চার্ট বোর্ডে (মালিক, ৭ ডিসেম্বর ২০২৬); নকল রূপে আগের পাতা
            'dashboard' => $dashboard->forPage(\App\Core\Support\Ui::viewerWearsOwnDashboard()),
        ]);
    }

    /** এই মডিউলের ড্যাশবোর্ড আছে আর এই মানুষটা তার দরজা খুলতে পারেন কি না — নিচের আগের তিন দরজার একই প্রশ্ন, ছোড়া ছাড়া */
    private function opensBoard(Request $request, string $module): bool
    {
        if (! $this->engine->has($module)) {
            return false;
        }

        $permission = $this->engine->permissionFor($module);

        return $permission !== null && (bool) $request->user()?->can($permission);
    }
}
