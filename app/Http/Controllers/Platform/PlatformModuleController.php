<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Models\Company;
use App\Modules\SystemAdmin\Support\PlatformModules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ প্ল্যাটফর্ম › কোম্পানি › মডিউল ও মেনু — মডিউল › ভাগ › পর্দা, প্রতিটায় টিক ([[PlatformModules]])।
 * ⓘ দেখা `platform.view`; বদল `platform.shape` (মালিক, সাপোর্ট)।
 */
final class PlatformModuleController extends PlatformController
{
    public function show(Company $company, PlatformModules $modules): View
    {
        $this->authorizePlatform('view');

        return $this->page('modules', ['company' => $company, 'tree' => $modules->tree($company)]);
    }

    public function update(Request $request, Company $company, PlatformModules $modules): RedirectResponse
    {
        $this->authorizePlatform('shape');

        $data = $request->validate(['on' => ['array'], 'on.*' => ['string', 'max:191']]);
        $count = $modules->save($company, array_values($data['on'] ?? []), $request->user());

        return redirect()->route('platform.company.modules', $company)->with('saved', __('platform.modules_saved', ['n' => $count]));
    }
}
