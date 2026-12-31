<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\Standard;
use App\Core\Services\ExportJournal;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\SpreadsheetCell;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\Equipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            new Middleware('can:service.job.view', only: ['index', 'export', 'tag', 'show']),
            new Middleware('can:service.field.manage', only: ['store', 'serviced', 'toggle', 'import']),
        ];
    }

    public function index(Request $request): View
    {
        $term = trim(PhoneInput::text($request, 'q', ''));
        $due = $request->boolean('due');
        $days = max(0, (int) app(SettingsService::class)->get('service.equipment.due_days', 14));

        return view('service::equipment.index', [
            'menu' => $this->menu->forUser($request->user()),
            'q' => $term,
            'due' => $due,
            'days' => $days,
            'contracts' => $this->contracts(),
            // ⓘ আগে তালিকা, পরে প্যানেল — সাধারণ ঘরগুলো তালিকার কোয়েরি থেকেই আসে ([[Standard]])
            'equipment' => $this->filtered($term, $due, $days)->with('contract')->withCount('jobs')->withMax('jobs', 'received_at')
                ->tap(Standard::on(dates: 'created_at', active: 'is_active', by: 'created_by'))
                ->paginate(PerPage::of())->withQueryString(),
            'filters' => Facets::panel([Facets::flag('due', (string) __('service::field.equipment_due_only', ['d' => $days]))], $request),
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
            'contract_id' => ['nullable', 'integer', Rule::in(array_keys($this->contracts()))], // ⭐ ফাঁক ২৫১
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
        return Contract::query()->where('status', Contract::ACTIVE)->orderByDesc('id')->limit(500)
            ->get(['id', 'document_no', 'title'])->mapWithKeys(fn ($c) => [(int) $c->id => trim($c->document_no.' · '.$c->title)])->all();
    }

    /** ⓘ তালিকা আর CSV-র একই ছাঁকনি আর ক্রম */
    private function filtered(string $term, bool $due, int $days): Builder
    {
        // ⭐ ফাঁক ২৫৪ — স্টিকারের নম্বর স্ক্যান করলে ঠিক সেই যন্ত্র
        if (preg_match('/^EQ-(\d+)$/i', $term, $m) === 1) {
            return Equipment::query()->whereKey((int) $m[1]);
        }

        return Equipment::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('customer_name', 'like', '%'.$term.'%')->orWhere('customer_phone', 'like', '%'.$term.'%')
                ->orWhere('serial_no', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')->orWhere('model', 'like', '%'.$term.'%')))
            ->when($due, fn ($q) => $q->where('is_active', true)->whereNotNull('next_service_on')->whereDate('next_service_on', '<=', Carbon::today()->addDays($days)))
            ->orderByDesc('is_active')->orderByRaw('next_service_on is null')->orderBy('next_service_on')->orderBy('id');
    }

    /**
     * ⭐ ফাঁক ২৫২ — যন্ত্রের খাতা CSV-তে (তালিকার একই খোঁজ আর "বাকি" ছাঁকনি); Excel-এর বাংলার জন্য BOM, সূত্র-ঢোকানো আটকাতে ' আগে।
     */
    public function export(Request $request): StreamedResponse
    {
        $days = max(0, (int) app(SettingsService::class)->get('service.equipment.due_days', 14));
        $query = $this->filtered(trim(PhoneInput::text($request, 'q', '')), $request->boolean('due'), $days)->with('contract');
        app(ExportJournal::class)->wrote((clone $query)->count());
        $safe = fn (?string $v): string => SpreadsheetCell::text($v);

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

    /** ⓘ ফাঁক ২৫৩ — আমদানির কলাম, এই ক্রমে (প্রথম সারি মাথা, বাদ) */
    public const IMPORT = ['customer_name', 'customer_phone', 'name', 'brand', 'model', 'serial_no', 'location', 'installed_on', 'interval_months', 'warranty_until'];

    public const IMPORT_MAX = 1000;

    /**
     * ⭐ ফাঁক ২৫৩ — CSV থেকে অনেক যন্ত্র একসাথে (ServiceTitan-এর "equipment import"): প্রতিটা সারি হাতের ফর্মের একই নিয়মে যাচাই;
     *   একটা সারিও ভুল হলে কিছুই ঢোকে না (সারি নম্বরসহ ভুল দেখায়); খাতায় আগে থাকা সিরিয়াল বাদ পড়ে। পরের সার্ভিস = বসানো + ব্যবধান।
     */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $fh = fopen($request->file('file')->getRealPath(), 'r');
        $rows = [];
        $line = 0;
        while (($cells = fgetcsv($fh)) !== false) {
            $line++;
            if ($line === 1 || $cells === [null]) {
                continue;
            }
            if (count($rows) >= self::IMPORT_MAX) {
                fclose($fh);
                throw ValidationException::withMessages(['file' => __('service::validation.equipment_import_too_many', ['n' => self::IMPORT_MAX])]);
            }
            $cells = array_map(fn ($c) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c)), array_pad(array_slice($cells, 0, count(self::IMPORT)), count(self::IMPORT), ''));
            $rows[$line] = array_map(fn (string $v) => $v === '' ? null : $v, array_combine(self::IMPORT, $cells));
        }
        fclose($fh);
        $errors = [];
        foreach ($rows as $no => $row) {
            $v = Validator::make($row, [
                'customer_name' => ['required', 'string', 'max:150'], 'customer_phone' => ['nullable', 'string', 'max:30'],
                'name' => ['required', 'string', 'max:120'], 'brand' => ['nullable', 'string', 'max:60'], 'model' => ['nullable', 'string', 'max:80'],
                'serial_no' => ['nullable', 'string', 'max:80'], 'location' => ['nullable', 'string', 'max:300'],
                'installed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
                'warranty_until' => ['nullable', 'date_format:Y-m-d'],
            ]);
            if ($v->fails()) {
                $errors[] = __('service::validation.equipment_import_line', ['line' => $no, 'error' => $v->errors()->first()]);
            }
        }
        if ($rows === [] || $errors !== []) {
            throw ValidationException::withMessages(['file' => $rows === [] ? [__('service::validation.equipment_import_empty')] : array_slice($errors, 0, 20)]);
        }
        [$added, $skipped] = DB::transaction(function () use ($rows, $request): array {
            $added = 0;
            $skipped = 0;
            foreach ($rows as $row) {
                if ($row['serial_no'] !== null && Equipment::query()->where('serial_no', $row['serial_no'])->exists()) {
                    $skipped++;

                    continue;
                }
                $months = $row['interval_months'] === null ? null : (int) $row['interval_months'];
                $installed = $row['installed_on'] === null ? null : Carbon::parse($row['installed_on']);
                Equipment::query()->create([...$row, 'interval_months' => $months, 'next_service_on' => Equipment::nextFrom($installed ?? Carbon::today(), $months),
                    'is_active' => true, 'created_by' => $request->user()?->id]);
                $added++;
            }

            return [$added, $skipped];
        });

        return redirect()->route('service.equipment.index')->with('saved', __('service::message.equipment_imported', ['added' => $added, 'skipped' => $skipped]));
    }

    /**
     * ⭐ ফাঁক ২৫৪ — যন্ত্রের গায়ের স্টিকার (ServiceTitan-এর "equipment tag"): লেবেল প্রিন্টারে EQ-নম্বরের বারকোড, যন্ত্র, সিরিয়াল,
     *   গ্রাহক আর ফোন — পরের বার টেকনিশিয়ান স্ক্যান করে খাতায় যন্ত্রটা পান। কাগজ কাজের ট্যাগের সেটিংয়েই (`service.tag.paper`)।
     */
    public function tag(Request $request, Equipment $equipment, PrintEngine $print): Response
    {
        $paper = PaperSize::chosen(PaperSize::fromQuery($request),
            (string) app(SettingsService::class)->get('service.tag.paper', 'label-50x30'));
        $pdf = $print->render(template: 'service::print.equipment-tag', data: ['title' => $equipment->tagNo(), 'equipment' => $equipment], paper: $paper);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$equipment->tagNo().'.pdf"']);
    }

    /** ⭐ ফাঁক ২৫৯ — একটা যন্ত্রের পাতা: খুঁটিনাটি আর সার্ভিসের ইতিহাস (তার সব কাজ, নতুন আগে) */
    public function show(Request $request, Equipment $equipment): View
    {
        return view('service::equipment.show', [
            'menu' => $this->menu->forUser($request->user()),
            'equipment' => $equipment->load('contract'),
            'jobs' => $equipment->jobs()->latest('received_at')->paginate(20, ['id', 'document_no', 'received_at', 'status', 'problem', 'delivered_at']),
        ]);
    }
}
