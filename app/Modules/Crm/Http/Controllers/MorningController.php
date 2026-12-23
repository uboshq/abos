<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\MorningPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৫ — মালিকের সকালের এক পাতা ([[MorningPage]]): crm.morning.view।
 * ⓘ দিন না বললে গতকাল; আজ বা ভবিষ্যৎ নয়, এক বছরের বেশি পেছনেও নয়। এক দিনের ছবি — তালিকা নয়, তাই পাতা-ভাগ নেই।
 */
class MorningController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly MorningPage $morning,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.morning.view')];
    }

    public function index(Request $request): View
    {
        $yesterday = CarbonImmutable::yesterday();
        $day = $yesterday;
        $asked = PhoneInput::text($request, 'day', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $asked) === 1) {
            $try = CarbonImmutable::createFromFormat('!Y-m-d', $asked);
            if ($try !== false && $try <= $yesterday && $try >= $yesterday->subYear()) {
                $day = $try;
            }
        }

        return view('crm::morning.index', [
            'menu' => $this->menu->forUser($request->user()),
            'page' => $this->morning->for($request->user(), $day),
            'yesterday' => $yesterday->toDateString(),
        ]);
    }
}
