<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * ⓘ প্ল্যাটফর্মের প্রতিটা পাতার ভিত্তি — দরজার প্রশ্ন একটাই জায়গায় ([[\App\Core\Platform\PlatformRole::ABILITIES]])।
 */
abstract class PlatformController extends Controller
{
    protected function authorizePlatform(string $ability): void
    {
        $this->authorize('platform.'.$ability);
    }

    /** @param  array<string, mixed>  $data */
    protected function page(string $view, array $data = []): View
    {
        return view('platform.'.$view, $data + ['menu' => app(MenuBuilder::class)->forUser(request()->user())]);
    }
}
