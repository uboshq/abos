<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Services\FieldGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** ⭐ CRM চতুর্থ ফাঁক ২৬ — ঘর-স্তরের অনুমতির পাহারা চালু/বন্ধ (crm.fields.manage; [[FieldGuard]]) */
class FieldAccessController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly FieldGuard $guard,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:'.FieldGuard::MANAGE)];
    }

    public function index(Request $request): View
    {
        return view('crm::fields.index', [
            'menu' => $this->menu->forUser($request->user()),
            'on' => $this->guard->on(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate(['on' => ['required', 'boolean']]);
        $this->guard->turn($request->boolean('on'));

        return redirect()->route('crm.fields.index')->with('status', __($request->boolean('on') ? 'crm::fields.now_on' : 'crm::fields.now_off'));
    }
}
