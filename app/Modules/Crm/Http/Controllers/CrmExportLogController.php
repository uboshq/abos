<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\ExportLog;
use App\Modules\Crm\Services\CrmExportRules;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ CRM চতুর্থ ফাঁক ৩০ — CRM থেকে কে কখন কী নামাল (crm.export.log)। খাতা একটাই — [[ExportJournal]]-এর export_log;
 * এখানে কেবল CRM-এর পাতাগুলোর সারি, দেখার শাখার। ⓘ Governance বন্ধ থাকলেও CRM-এর মালিক নিজের খাতা দেখেন।
 */
class CrmExportLogController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.export.log')];
    }

    public function index(Request $request): View
    {
        $base = ExportLog::query()->where('route', 'like', 'crm.%')
            ->when(CompanyContext::branchId() !== null,
                fn ($q) => $q->where('branch_id', CompanyContext::branchId()));

        $list = fn () => (clone $base)->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('route', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([]);
        $query = $list()->with('user');
        $filters->apply($query, $request);

        return view('crm::exports.index', [
            'menu' => $this->menu->forUser($request->user()),
            // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (পাতা), প্যানেল (গোনাসহ), সাজানো
            'filters' => Panel::of($filters, $list, $request),
            'rows' => ListSort::apply($query, $request, ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']])->paginate(PerPage::of())->withQueryString(),
            'totals' => ['files' => (clone $base)->count(), 'rows' => (int) (clone $base)->sum('row_count'),
                'capped' => (clone $base)->where('filters', 'like', '%_capped_at%')->count()],
            'max' => CrmExportRules::MAX_ROWS,
        ]);
    }
}
