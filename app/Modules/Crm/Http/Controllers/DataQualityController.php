<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Services\DataQuality;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/** ⭐ CRM চতুর্থ ফাঁক ২৫ — ডেটার মান (crm.quality.view; [[DataQuality]]) */
class DataQualityController extends Controller implements HasMiddleware
{
    public const OBJECTS = ['leads', 'customers', 'contacts'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly DataQuality $quality,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.quality.view')];
    }

    public function index(Request $request): View
    {
        $object = in_array($request->query('object'), self::OBJECTS, true) ? PhoneInput::text($request, 'object') : 'leads';
        $people = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
        $owner = $object === 'leads' && isset($people[(int) $request->query('owner')]) ? (int) $request->query('owner') : null;
        $found = $this->quality->of($object, $request->user(), $owner);
        $found['rows']->withQueryString();
        $quiet = $object === 'leads' ? $this->quality->quietLeads($request->user(), $owner) : [];

        return view('crm::quality.index', [
            'menu' => $this->menu->forUser($request->user()),
            'object' => $object,
            'found' => $found,
            'quiet' => array_slice($quiet, 0, 25),
            'quietCount' => count($quiet),
            'people' => $people,
            'owner' => $owner,
        ]);
    }
}
