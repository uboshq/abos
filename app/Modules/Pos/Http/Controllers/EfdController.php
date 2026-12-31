<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\Branch;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Pos\Models\EfdDevice;
use App\Modules\Pos\Models\EfdSend;
use App\Modules\Pos\Services\EfdLink;
use App\Modules\Pos\Support\EfdDrivers;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ রিটেইল › EFD / SDC সংযোগ (NBR) — যন্ত্র সাজানো আর পাঠানোর লগ (মালিক, ১৭ ডিসেম্বর ২০২৬; [[EfdLink]])।
 * ⛔ দেখা `pos.view`; যন্ত্র যোগ/চালু-বন্ধ, আবার চেষ্টা আর হাতে নম্বর বসানো `pos.efd.manage`।
 */
final class EfdController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly EfdLink $efd) {}

    public static function middleware(): array
    {
        return [new Middleware('can:pos.efd.manage', except: ['index'])];
    }

    public function index(Request $request): View
    {
        $statuses = [EfdSend::AWAITING, EfdSend::FAILED, EfdSend::PENDING, EfdSend::SENT];
        $q = trim(PhoneInput::text($request, 'q', ''));

        // ⭐ ২০ ডিসেম্বর ২০২৬ (CO): পাঠানোর লগ নিয়মের ছাঁচে — অবস্থার ছাঁকনি (চাবি `status` আগের মতোই), খোঁজা (বিল, EFD নম্বর, যন্ত্র),
        //   সাজানো, ⋮ (বিল, আবার পাঠানো, ইতিহাস), সর্বমোট বিলের টাকা
        $list = fn () => EfdSend::query()->with(['device', 'invoice'])
            ->when($q !== '', function (Builder $w) use ($q): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $w->where(fn (Builder $any) => $any->where('efd_no', 'like', $like)
                    ->orWhereHas('invoice', fn (Builder $i) => $i->where('document_no', 'like', $like))
                    ->orWhereHas('device', fn (Builder $d) => $d->where('device_no', 'like', $like)));
            });
        $tones = [EfdSend::AWAITING => 'warning', EfdSend::FAILED => 'danger', EfdSend::PENDING => 'info', EfdSend::SENT => 'success'];
        $options = [];
        foreach ($statuses as $one) {
            $options[$one] = ['label' => __('pos::efd.status_'.$one), 'tone' => $tones[$one], 'apply' => fn (Builder $w) => $w->where('status', $one)];
        }
        $filters = Columns::set([(new ChoiceFacet('status', __('pos::efd.status'), $options))->look('teal', '●')]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id'));
        $filters->apply($query, $request);
        ListSort::apply($query, $request, [
            'newest' => ['id', 'desc'],
            'oldest' => ['id', 'asc'],
        ]);
        $grand = ['amount' => (string) SalesInvoice::acrossBranches()->whereIn('id', (clone $query)->reorder()->select('sales_invoice_id'))->sum('total')];

        return view('pos::efd', [
            'menu' => $this->menu->forUser($request->user()),
            'devices' => EfdDevice::query()->with(['branch', 'till'])->orderBy('branch_id')->orderBy('id')->get(),
            'branches' => Branch::query()->where('company_id', CompanyContext::id())->orderBy('id')->get(),
            'tills' => CashTill::query()->orderBy('code')->get(),
            'drivers' => app(EfdDrivers::class)->keys(),
            'filters' => Panel::of($filters, $list, $request),
            'grand' => $grand,
            'sends' => $query->paginate(PerPage::of())->withQueryString(),
            'canManage' => (bool) $request->user()?->can('pos.efd.manage'),
        ]);
    }

    public function storeDevice(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'cash_till_id' => ['nullable', 'integer', Rule::exists('cash_tills', 'id')->where('company_id', $companyId)],
            'device_no' => ['required', 'string', 'max:40', Rule::unique('pos_efd_devices', 'device_no')->where('company_id', $companyId)],
            'name' => ['nullable', 'string', 'max:80'],
            'driver' => ['required', Rule::in(app(EfdDrivers::class)->keys())],
        ]);

        EfdDevice::query()->create([
            'company_id' => $companyId, 'branch_id' => (int) $data['branch_id'],
            'cash_till_id' => isset($data['cash_till_id']) ? (int) $data['cash_till_id'] : null,
            'device_no' => trim((string) $data['device_no']), 'name' => $data['name'] ?? null,
            'driver' => (string) $data['driver'], 'is_active' => true, 'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('pos.efd_link')->with('status', __('pos::efd.saved'));
    }

    public function toggle(int $device): RedirectResponse
    {
        $row = EfdDevice::query()->findOrFail($device);
        $row->update(['is_active' => ! $row->is_active]);

        return redirect()->route('pos.efd_link')->with('status', __('pos::efd.toggled'));
    }

    public function retry(int $send): RedirectResponse
    {
        $this->efd->attempt(EfdSend::query()->with(['device', 'invoice'])->findOrFail($send));

        return back()->with('status', __('pos::efd.retried'));
    }

    public function record(Request $request, int $send): RedirectResponse
    {
        $data = $request->validate([
            'efd_no' => ['required', 'string', 'max:60'],
            'qr' => ['nullable', 'string', 'max:500'],
        ]);

        $this->efd->recordManual(EfdSend::query()->findOrFail($send), (string) $data['efd_no'], $data['qr'] ?? null, $request->user());

        return back()->with('status', __('pos::efd.recorded'));
    }
}
