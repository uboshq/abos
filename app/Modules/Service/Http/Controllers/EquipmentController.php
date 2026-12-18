<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\Equipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ২৩৬ — গ্রাহকের জায়গার যন্ত্রের খাতা: তালিকা (খোঁজা, "সার্ভিস বাকি" ছাঁকনি), নতুন যন্ত্র, "সার্ভিস হলো"
 *   (শেষ সার্ভিস আজ, পরেরটা ব্যবধান ধরে)। দেখা service.job.view, লেখা service.field.manage।
 */
final class EquipmentController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:service.job.view', only: ['index']),
            new Middleware('can:service.field.manage', only: ['store', 'serviced', 'toggle']),
        ];
    }

    public function index(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));
        $due = $request->boolean('due');
        $days = max(0, (int) app(\App\Core\Services\SettingsService::class)->get('service.equipment.due_days', 14));

        return view('service::equipment.index', [
            'menu' => $this->menu->forUser($request->user()),
            'q' => $term,
            'due' => $due,
            'days' => $days,
            'contracts' => $this->contracts(),
            'equipment' => Equipment::query()->with('contract')->withCount('jobs')->withMax('jobs', 'received_at')
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('customer_name', 'like', '%'.$term.'%')->orWhere('customer_phone', 'like', '%'.$term.'%')
                    ->orWhere('serial_no', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')->orWhere('model', 'like', '%'.$term.'%')))
                ->when($due, fn ($q) => $q->where('is_active', true)->whereNotNull('next_service_on')->whereDate('next_service_on', '<=', Carbon::today()->addDays($days)))
                ->orderByDesc('is_active')->orderByRaw('next_service_on is null')->orderBy('next_service_on')->orderBy('id')
                ->paginate(50)->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:80'],
            'serial_no' => ['nullable', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:300'],
            'installed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'warranty_until' => ['nullable', 'date'], // ⭐ ফাঁক ২৫০
            'contract_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(array_keys($this->contracts()))], // ⭐ ফাঁক ২৫১
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $installed = isset($data['installed_on']) ? Carbon::parse($data['installed_on']) : null;
        $months = isset($data['interval_months']) ? (int) $data['interval_months'] : null;
        Equipment::query()->create([...$data, 'interval_months' => $months, 'next_service_on' => Equipment::nextFrom($installed ?? Carbon::today(), $months),
            'is_active' => true, 'created_by' => $request->user()?->id]);

        return redirect()->route('service.equipment.index')->with('saved', __('service::message.equipment_saved'));
    }

    public function serviced(Equipment $equipment): RedirectResponse
    {
        abort_unless($equipment->is_active, 422);
        $today = Carbon::today();
        $equipment->forceFill(['last_service_on' => $today, 'next_service_on' => Equipment::nextFrom($today, $equipment->interval_months)])->save();

        return redirect()->route('service.equipment.index')->with('saved', __('service::message.equipment_serviced'));
    }

    public function toggle(Equipment $equipment): RedirectResponse
    {
        $equipment->forceFill(['is_active' => ! $equipment->is_active])->save();

        return redirect()->route('service.equipment.index')->with('saved', __('service::message.equipment_saved'));
    }

    /** @return array<int, string> ⭐ ফাঁক ২৫১ — চালু সেবা চুক্তি, বাছার জন্য */
    private function contracts(): array
    {
        return \App\Modules\Service\Models\Contract::query()->where('status', \App\Modules\Service\Models\Contract::ACTIVE)->orderByDesc('id')->limit(500)
            ->get(['id', 'document_no', 'title'])->mapWithKeys(fn ($c) => [(int) $c->id => trim($c->document_no.' · '.$c->title)])->all();
    }
}
