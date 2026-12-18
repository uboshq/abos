<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Models\AuditFieldChange;
use App\Modules\Service\Models\PriceItem;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৯ — দামের তালিকার দাম বদলের ইতিহাস: আগের দাম, নতুন দাম, কে, কবে।
 *   ⓘ নতুন খাতা নয় — দামের সারি আগে থেকেই অডিটে ([[PriceItem]] IsAudited); এই পাতা সেই খাতা থেকে কেবল দামের ঘরগুলো পড়ে।
 *   ফাইল থেকে বসানো দামও (ফাঁক ১৩১) একই খাতায়, তাই এখানেও।
 */
final class PriceHistoryController extends Controller implements HasMiddleware
{
    /** ⓘ যে ঘরগুলো টাকার — অন্য ঘরের বদল (নাম, সময়) এই পাতায় নয় */
    public const FIELDS = ['labour_price', 'commission'];

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:viewAny,'.PriceItem::class)];
    }

    public function index(Request $request): View
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : Carbon::now()->endOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : $to->copy()->subDays(89)->startOfDay();

        $rows = AuditFieldChange::query()->select('audit_field_changes.*')
            ->join('audit_trails', 'audit_trails.id', '=', 'audit_field_changes.audit_trail_id')
            ->where('audit_trails.auditable_type', PriceItem::class)
            ->whereIn('audit_field_changes.field', self::FIELDS)
            ->whereBetween('audit_field_changes.created_at', [$from, $to])
            ->with(['trail.user'])
            ->orderByDesc('audit_field_changes.id')
            ->paginate(\App\Core\Support\PerPage::of())->withQueryString();
        $items = PriceItem::query()->whereIn('id', $rows->getCollection()->map(fn ($c) => (int) $c->trail?->auditable_id)->unique()->all())->get()->keyBy('id');

        return view('service::price.history', ['menu' => $this->menu->forUser($request->user()), 'rows' => $rows, 'items' => $items, 'from' => $from, 'to' => $to]);
    }
}
