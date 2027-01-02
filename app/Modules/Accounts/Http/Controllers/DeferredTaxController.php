<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Services\DeferredTaxService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ বিলম্বিত কর (IAS 12) — এক পাতা: প্রতিটা পার্থক্য, খাতায় যা আছে, আর তফাতের খসড়া জাবেদা ([[DeferredTaxService]])।
 */
final class DeferredTaxController extends Controller implements HasMiddleware
{
    private const LOSSES = ['nullable', 'numeric', 'regex:/^\d{1,13}(\.\d{1,2})?$/'];

    public function __construct(private readonly MenuBuilder $menu, private readonly DeferredTaxService $tax) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:accounts.report'),
            new Middleware('can:accounts.voucher.create', only: ['draft']),
        ];
    }

    public function show(Request $request): View
    {
        $data = $request->validate(['as_of' => ['nullable', 'date_format:Y-m-d'], 'tax_losses' => self::LOSSES]);

        return view('accounts::asset.deferred-tax', [
            'menu' => $this->menu->forUser($request->user()),
            'losses' => (string) ($data['tax_losses'] ?? '0'),
            'position' => $this->tax->position($data['as_of'] ?? $this->tax->lastYearEnd(), (string) ($data['tax_losses'] ?? '0')),
            'rate' => $this->tax->plain($this->tax->rate()),
        ]);
    }

    public function draft(Request $request): RedirectResponse
    {
        $data = $request->validate(['as_of' => ['required', 'date_format:Y-m-d'], 'tax_losses' => self::LOSSES]);
        $voucher = $this->tax->draft($data['as_of'], (string) ($data['tax_losses'] ?? '0'));

        return redirect()->route('accounts.voucher.show', $voucher)->with('warning', __('accounts::deferred_tax.drafted'));
    }
}
