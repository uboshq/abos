<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\PriceItem;
use App\Modules\Service\Services\PriceImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩১ — দামের তালিকা ফাইল থেকে ([[PriceImport]]): তোলা → দেখা → বসানো; আর একই কলামে নামানো।
 *   ⓘ দেখা সারিগুলো সেশনে, কোম্পানি ধরে — অন্য কোম্পানিতে গিয়ে "বসান" চাপলে কিছুই হয় না।
 */
final class PriceImportController extends Controller implements HasMiddleware
{
    private const SESSION = 'svc_price_import';

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:viewAny,'.PriceItem::class, only: ['export']),
            new Middleware('can:create,'.PriceItem::class, only: ['show', 'preview', 'run']),
            new Middleware('can:service.price.manage', only: ['preview', 'run']), // ⓘ রিভিউ: মিলে যাওয়া পুরনো দামও বদলায়
        ];
    }

    public function show(Request $request): View
    {
        $held = $request->session()->get(self::SESSION);
        $rows = is_array($held) && ($held['company'] ?? null) === \App\Core\Support\CompanyContext::id() ? $held['rows'] : [];

        return view('service::price.import', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows]);
    }

    public function preview(Request $request, PriceImport $import): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:4096', 'mimes:csv,txt,xlsx']]);
        $file = $request->file('file');
        $rows = $import->read((string) $file->getRealPath(), (string) $file->getClientOriginalExtension());
        $request->session()->put(self::SESSION, ['company' => \App\Core\Support\CompanyContext::id(), 'rows' => $rows]);

        return redirect()->route('service.price.import');
    }

    public function run(Request $request, PriceImport $import): RedirectResponse
    {
        $held = $request->session()->get(self::SESSION);
        $rows = is_array($held) && ($held['company'] ?? null) === \App\Core\Support\CompanyContext::id() ? $held['rows'] : [];
        $done = $import->apply($rows);
        $request->session()->forget(self::SESSION);

        return redirect()->route('service.price.index')->with('saved', __('service::message.import_done', $done));
    }

    public function export(): StreamedResponse
    {
        $items = PriceItem::query()->with('part')->orderBy('brand')->orderBy('model')->orderBy('name')->limit(PriceImport::MAX_ROWS)->get();
        app(\App\Core\Services\ExportJournal::class)->wrote($items->count());

        return response()->streamDownload(function () use ($items): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, PriceImport::COLUMNS);
            $safe = fn (?string $v): string => $v !== null && preg_match('/^[=+\-@\t\r]/', ltrim($v, ' ')) === 1 ? "'".$v : (string) $v;
            foreach ($items as $i) {
                fputcsv($out, [$i->device_type, $safe($i->brand), $safe($i->model), $safe($i->name), $safe($i->fault), bcadd((string) $i->labour_price, '0', 2),
                    $safe($i->part?->code), $i->minutes, $i->warranty_days, $i->commission === null ? '' : bcadd((string) $i->commission, '0', 2)]);
            }
            fclose($out);
        }, 'service-prices.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
