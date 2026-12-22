<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\Bulletin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** ⭐ সার্ভিসের ফাঁক ২৩৪ — মডেলের সার্ভিস বুলেটিন: তালিকা, নতুন, চালু/বন্ধ (অনুমতি service.technician.manage) */
final class BulletinController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.technician.manage')];
    }

    public function index(Request $request): View
    {
        return view('service::bulletin.index', [
            'menu' => $this->menu->forUser($request->user()),
            'bulletins' => Bulletin::query()->orderByDesc('is_active')->latest('id')->paginate(\App\Core\Support\PerPage::of()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'brand' => ['nullable', 'string', 'max:60'],
            'model_match' => ['required', 'string', 'min:2', 'max:80'],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
        ]);
        Bulletin::query()->create([...$data, 'is_active' => true, 'created_by' => $request->user()?->id]);

        return redirect()->route('service.bulletin.index')->with('saved', __('service::message.bulletin_saved'));
    }

    public function toggle(Bulletin $bulletin): RedirectResponse
    {
        $bulletin->forceFill(['is_active' => ! $bulletin->is_active])->save();

        return redirect()->route('service.bulletin.index')->with('saved', __('service::message.bulletin_saved'));
    }
}
