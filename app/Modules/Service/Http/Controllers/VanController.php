<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Services\VanStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ৭৯ — টেকনিশিয়ানের ভ্যানের মজুদ ([[VanStock]]): ভ্যান খোলা, ভরার মাত্রা, আবার ভরার তালিকা আর স্থানান্তরের খসড়া।
 * ⓘ দেখা: টেকনিশিয়ান নিজে, বা টেকনিশিয়ান সামলানোর চাবি; লেখা কেবল সেই চাবিতে। ⛔ দেখার শাখার বাইরের টেকনিশিয়ান নয়।
 */
class VanController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly VanStock $vans) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:service.job.view', only: ['show']),
            new Middleware('can:service.technician.manage', only: ['open', 'level', 'refill']),
            new Middleware('can:create,'.\App\Modules\Inventory\Models\StockCount::class, only: ['count']), // ⭐ ফাঁক ২০৩
        ];
    }

    public function show(Request $request, Technician $technician): View
    {
        $this->inReach($technician);
        $user = $request->user();
        abort_unless($user->can('service.technician.manage') || (int) $technician->user_id === (int) $user->id, 403);
        $technician->load(['user', 'van']);

        return view('service::technician.van', [
            'menu' => $this->menu->forUser($user), 'technician' => $technician, 'rows' => $this->vans->refillList($technician),
            'manage' => $user->can('service.technician.manage'),
            'sheet' => $user->can('create', \App\Modules\Inventory\Models\StockCount::class) ? $this->vans->countSheet($technician) : [], // ⭐ ফাঁক ২০৩
            'products' => $user->can('service.technician.manage')
                // ⓘ abos-64 (৭৯ গ) — ৫০০-র বেশি পণ্যে খোঁজার ঘর
                ? Product::query()->where('is_active', true)
                    ->when(trim(PhoneInput::text($request, 'q', '')) !== '', function ($q) use ($request): void {
                        $term = '%'.addcslashes(mb_substr(trim(PhoneInput::text($request, 'q')), 0, 80), '%_\\').'%';
                        $q->where(fn ($w) => $w->where('name_en', 'like', $term)->orWhere('name_bn', 'like', $term)->orWhere('code', 'like', $term));
                    })
                    ->orderBy('name_en')->limit(500)->get()
                    ->reject(fn (Product $p) => $p->isService())->mapWithKeys(fn (Product $p) => [$p->id => $p->name().' · '.$p->code])->all()
                : [],
        ]);
    }

    public function open(Technician $technician): RedirectResponse
    {
        $this->inReach($technician);
        $van = $this->vans->open($technician);

        return redirect()->route('service.technician.van', ['technician' => $technician->id])
            ->with('saved', __('service::message.van_opened', ['code' => $van->code]));
    }

    public function level(Request $request, Technician $technician): RedirectResponse
    {
        $this->inReach($technician);
        $data = $request->validate(['product_id' => ['required', 'integer'], 'par_qty' => ['required', 'numeric', 'min:0', 'max:99999']]);
        $this->vans->level($technician, (int) $data['product_id'], (string) $data['par_qty']);

        return redirect()->route('service.technician.van', ['technician' => $technician->id])->with('saved', __('service::message.van_level_saved'));
    }

    public function refill(Technician $technician): RedirectResponse
    {
        $this->inReach($technician);
        $transfer = $this->vans->refill($technician->load('van'));

        return redirect()->route('service.technician.van', ['technician' => $technician->id])
            ->with('saved', __('service::message.van_refill_made', ['no' => $transfer->document_no]));
    }

    /** ⭐ ফাঁক ২০৩ — ভ্যানের গোনা → মজুদের গণনার খসড়া (নিজের ভ্যান, বা টেকনিশিয়ান সামলানোর চাবি) */
    public function count(Request $request, Technician $technician): RedirectResponse
    {
        $this->inReach($technician);
        $user = $request->user();
        abort_unless($user->can('service.technician.manage') || (int) $technician->user_id === (int) $user->id, 403);
        $data = $request->validate(['counted' => ['required', 'array', 'max:200'], 'counted.*' => ['nullable', 'numeric', 'min:0', 'max:999999']]);
        $paper = $this->vans->count($technician->load('van'), (array) $data['counted']);

        return redirect()->route('service.technician.van', ['technician' => $technician->id])
            ->with('saved', __('service::message.van_counted', ['no' => $paper->document_no]));
    }

    private function inReach(Technician $technician): void
    {
        abort_unless(Technician::query()->inViewedBranch()->whereKey($technician->id)->exists(), 404);
    }
}
