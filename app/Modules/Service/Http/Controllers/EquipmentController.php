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
            new Middleware('can:service.job.view', only: ['index', 'export']),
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
            'equipment' => $this->filtered($term, $due, $days)->with('contract')->withCount('jobs')->withMax('jobs', 'received_at')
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

    /** ⓘ তালিকা আর CSV-র একই ছাঁকনি আর ক্রম */
    private function filtered(string $term, bool $due, int $days): \Illuminate\Database\Eloquent\Builder
    {
        return Equipment::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('customer_name', 'like', '%'.$term.'%')->orWhere('customer_phone', 'like', '%'.$term.'%')
                ->orWhere('serial_no', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')->orWhere('model', 'like', '%'.$term.'%')))
            ->when($due, fn ($q) => $q->where('is_active', true)->whereNotNull('next_service_on')->whereDate('next_service_on', '<=', Carbon::today()->addDays($days)))
            ->orderByDesc('is_active')->orderByRaw('next_service_on is null')->orderBy('next_service_on')->orderBy('id');
    }

    /**
     * ⭐ ফাঁক ২৫২ — যন্ত্রের খাতা CSV-তে (তালিকার একই খোঁজ আর "বাকি" ছাঁকনি); Excel-এর বাংলার জন্য BOM, সূত্র-ঢোকানো আটকাতে ' আগে।
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $days = max(0, (int) app(\App\Core\Services\SettingsService::class)->get('service.equipment.due_days', 14));
        $query = $this->filtered(trim((string) $request->query('q', '')), $request->boolean('due'), $days)->with('contract');
        app(\App\Core\Services\ExportJournal::class)->wrote((clone $query)->count());
        $safe = fn (?string $v): string => preg_match('/^[=+\-@\t\r]/', ltrim((string) $v, ' ')) === 1 ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($query, $safe): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::field.equipment_csv.'.$k), self::CSV));
            foreach ($query->lazy(500) as $e) {
                fputcsv($out, array_map($safe, [$e->customer_name, $e->customer_phone, $e->name, $e->brand, $e->model, $e->serial_no, $e->location,
                    $e->installed_on?->toDateString(), $e->interval_months === null ? '' : (string) $e->interval_months, $e->last_service_on?->toDateString(),
                    $e->next_service_on?->toDateString(), $e->warranty_until?->toDateString(), $e->contract?->document_no, $e->is_active ? '1' : '0', $e->note]));
            }
            fclose($out);
        }, 'service-equipment-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** ⓘ CSV-র কলাম (রপ্তানি; আমদানিও একই ক্রমের প্রথম ১২টা পড়ে) */
    public const CSV = ['customer_name', 'customer_phone', 'name', 'brand', 'model', 'serial_no', 'location', 'installed_on', 'interval_months',
        'last_service_on', 'next_service_on', 'warranty_until', 'contract', 'is_active', 'note'];
}
