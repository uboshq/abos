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
            new Middleware('can:service.job.view', only: ['index', 'export', 'tag', 'show', 'site', 'historyPdf', 'routeSheet', 'servicesCsv', 'downtimesCsv']),
            new Middleware('can:service.field.manage', only: ['store', 'update', 'areaMany', 'areaTechnician', 'serviced', 'servicedMany', 'toggle', 'import', 'reading', 'retire', 'move', 'down', 'up']),
        ];
    }

    public function index(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));
        $due = $request->boolean('due');
        $days = max(0, (int) app(\App\Core\Services\SettingsService::class)->get('service.equipment.due_days', 14));
        $area = trim((string) $request->query('area', ''));

        return view('service::equipment.index', [
            'area' => $area,
            'warranty' => $request->boolean('warranty'), // ⭐ ফাঁক ২৯৭
            'retired' => $request->boolean('retired'), // ⭐ ফাঁক ৩১৮
            'down' => $request->boolean('down'), // ⭐ ফাঁক ৩৪০
            'critical' => $request->boolean('critical'), // ⭐ ফাঁক ৩৫১
            'tech' => (int) $request->query('tech', 0), // ⭐ ফাঁক ৩৬০
            'areas' => $this->areas(),
            'byArea' => $this->byArea($days), // ⭐ ফাঁক ২৮৯
            // ⭐ ফাঁক ৩১১ — এলাকার টেকনিশিয়ান আর বাছার তালিকা
            'areaTechs' => \App\Modules\Service\Models\AreaTechnician::query()->pluck('technician_id', 'area')->map(fn ($id) => (int) $id)->all(),
            'technicians' => \App\Modules\Service\Models\Technician::query()->with('user')->where('is_active', true)->get()->mapWithKeys(fn ($t) => [(int) $t->id => $t->name()])->all(),
            'menu' => $this->menu->forUser($request->user()),
            'defaultInterval' => (int) app(\App\Core\Services\SettingsService::class)->get('service.equipment.default_interval_months', 0), // ⭐ ফাঁক ৩১৫
            'q' => $term,
            'due' => $due,
            'days' => $days,
            'contracts' => $this->contracts(),
            'equipment' => $this->filtered($term, $due, $days, $area, $request->boolean('warranty'), $request->boolean('retired'), $request->boolean('down'), $request->boolean('critical'), (int) $request->query('tech', 0))->with(['contract', 'openDowntime'])->withCount('jobs')->withMax('jobs', 'received_at')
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
            // ⭐ ফাঁক ২৭৬ — একই ক্রমিক নম্বরের যন্ত্র দুবার খাতায় নয় (CSV আমদানি আগেই বাদ দিত, হাতে যোগে এখন আটকায়)
            'serial_no' => ['nullable', 'string', 'max:80', function (string $attr, mixed $v, \Closure $fail): void {
                if (is_string($v) && trim($v) !== '' && Equipment::query()->where('serial_no', trim($v))->exists()) {
                    $fail(__('service::validation.equipment_serial_taken'));
                }
            }],
            'location' => ['nullable', 'string', 'max:300'],
            'area' => ['nullable', 'string', 'max:80'], // ⭐ ফাঁক ২৭৭
            'installed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'warranty_until' => ['nullable', 'date'], // ⭐ ফাঁক ২৫০
            'interval_reading' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/'], // ⭐ ফাঁক ২৬৩
            'contract_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(array_keys($this->contracts()))], // ⭐ ফাঁক ২৫১
            'note' => ['nullable', 'string', 'max:300'],
            'manual_url' => ['nullable', 'url:http,https', 'max:300'], // ⭐ ফাঁক ২৯৩
            'access_note' => ['nullable', 'string', 'max:300'], // ⭐ ফাঁক ৩২৭
            'criticality' => ['nullable', 'string', \Illuminate\Validation\Rule::in(Equipment::CRITICALITY)], // ⭐ ফাঁক ৩৫১
        ]);
        $data['criticality'] = $data['criticality'] ?? 'normal';
        $installed = isset($data['installed_on']) ? Carbon::parse($data['installed_on']) : null;
        // ⭐ ফাঁক ৩১৫ — ব্যবধান না দিলে কোম্পানির ডিফল্ট (`service.equipment.default_interval_months`, ০ = নেই)
        $default = (int) app(\App\Core\Services\SettingsService::class)->get('service.equipment.default_interval_months', 0);
        $months = isset($data['interval_months']) ? (int) $data['interval_months'] : ($default >= 1 && $default <= 120 ? $default : null);
        Equipment::query()->create([...$data, 'interval_months' => $months, 'next_service_on' => Equipment::nextFrom($installed ?? Carbon::today(), $months),
            'is_active' => true, 'created_by' => $request->user()?->id]);

        return redirect()->route('service.equipment.index')->with('saved', __('service::message.equipment_saved'));
    }

    public function serviced(Request $request, Equipment $equipment): RedirectResponse
    {
        abort_unless($equipment->is_active, 422);
        // ⭐ ফাঁক ২৬২ — কী করা হলো আর তখনকার রিডিং (ঐচ্ছিক); প্রতিটা সার্ভিস খাতায়, কবে বাকি ছিল তাসহ
        $data = $request->validate(['service_note' => ['nullable', 'string', 'max:300'], 'service_reading' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/']]);
        $this->markServiced((int) $equipment->id, $data['service_note'] ?? null, ($data['service_reading'] ?? '') === '' ? null : (string) $data['service_reading'], $request->user()?->id);

        return back()->with('saved', __('service::message.equipment_serviced'));
    }

    /**
     * ⭐ ফাঁক ২৮৪ — সাইটে একবারে অনেক যন্ত্রের সার্ভিস (Zoho FSM-এর "bulk complete"): সাইটের রিপোর্টে টিক দেওয়া চালু যন্ত্রগুলো
     *   আজ সার্ভিস হলো, একটাই টীকা; প্রতিটা আলাদা করে সার্ভিসের খাতায় (ফাঁক ২৬২)। বন্ধ যন্ত্র বাদ।
     */
    public function servicedMany(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'], 'service_note' => ['nullable', 'string', 'max:300']]);
        $ids = Equipment::query()->whereIn('id', array_map('intval', $data['ids']))->where('is_active', true)->pluck('id');
        $ids->each(fn ($id) => $this->markServiced((int) $id, $data['service_note'] ?? null, null, $request->user()?->id));

        return back()->with('saved', __('service::message.equipment_serviced_many', ['n' => $ids->count()]));
    }

    /** ⓘ একটা যন্ত্রের সার্ভিস লেখা: খাতায় সারি (কবে বাকি ছিল তাসহ) আর পরের দিন */
    private function markServiced(int $id, ?string $note, ?string $reading, ?int $by): void
    {
        $today = Carbon::today();
        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $note, $reading, $by, $today): void {
            $locked = Equipment::query()->lockForUpdate()->findOrFail($id);
            \App\Modules\Service\Models\EquipmentService::query()->create(['equipment_id' => $locked->id, 'done_on' => $today, 'was_due_on' => $locked->next_service_on,
                'reading' => $reading, 'note' => $note, 'done_by' => $by]);
            $locked->forceFill(['last_service_on' => $today, 'next_service_on' => Equipment::nextFrom($today, $locked->interval_months)])->save();
        });
    }

    public function toggle(Equipment $equipment): RedirectResponse
    {
        // ⓘ ফাঁক ২৬৪ — আবার চালু করলে বাতিলের দিন আর কারণ মোছে
        $equipment->forceFill(['is_active' => ! $equipment->is_active] + ($equipment->is_active ? [] : ['retired_on' => null, 'retire_reason' => null]))->save();

        return redirect()->route('service.equipment.index')->with('saved', __('service::message.equipment_saved'));
    }

    /** @return array<int, string> ⭐ ফাঁক ২৫১ — চালু সেবা চুক্তি, বাছার জন্য */
    private function contracts(): array
    {
        return \App\Modules\Service\Models\Contract::query()->where('status', \App\Modules\Service\Models\Contract::ACTIVE)->orderByDesc('id')->limit(500)
            ->get(['id', 'document_no', 'title'])->mapWithKeys(fn ($c) => [(int) $c->id => trim($c->document_no.' · '.$c->title)])->all();
    }

    /** ⓘ তালিকা আর CSV-র একই ছাঁকনি আর ক্রম */
    private function filtered(string $term, bool $due, int $days, string $area = '', bool $warranty = false, bool $retired = false, bool $down = false, bool $critical = false, int $tech = 0): \Illuminate\Database\Eloquent\Builder
    {
        // ⭐ ফাঁক ২৫৪ — স্টিকারের নম্বর স্ক্যান করলে ঠিক সেই যন্ত্র
        if (preg_match('/^EQ-(\d+)$/i', $term, $m) === 1) {
            return Equipment::query()->whereKey((int) $m[1]);
        }

        return Equipment::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('customer_name', 'like', '%'.$term.'%')->orWhere('customer_phone', 'like', '%'.$term.'%')
                ->orWhere('serial_no', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')->orWhere('model', 'like', '%'.$term.'%')))
            ->when($area !== '', fn ($q) => $q->where('area', $area)) // ⭐ ফাঁক ২৭৭
            // ⭐ ফাঁক ৩১৮ — বাতিল করা যন্ত্র (কবে, কেন) — বছরশেষের হিসাব আর বদলানোর প্রস্তাবের জন্য
            ->when($retired, fn ($q) => $q->whereNotNull('retired_on'))
            // ⭐ ফাঁক ৩৪০ — এখন বন্ধ যন্ত্র (ফাঁক ৩৩৯) — কোনগুলো আগে চালু করতে হবে
            ->when($down, fn ($q) => $q->whereHas('downtimes', fn ($d) => $d->whereNull('up_at')))
            ->when($critical, fn ($q) => $q->where('criticality', 'critical')) // ⭐ ফাঁক ৩৫১
            ->when($tech > 0, fn ($q) => $q->where('preferred_technician_id', $tech)) // ⭐ ফাঁক ৩৬০ — এক টেকনিশিয়ানের পছন্দের যন্ত্রগুলো
            // ⭐ ফাঁক ২৯৭ — ৩০ দিনের মধ্যে ওয়ারেন্টি শেষ: গ্রাহককে চুক্তির প্রস্তাব দেওয়ার তালিকা
            ->when($warranty, fn ($q) => $q->where('is_active', true)->whereBetween('warranty_until', [Carbon::today()->toDateString(), Carbon::today()->addDays(30)->toDateString()]))
            ->when($due, fn ($q) => $q->where('is_active', true)->whereNotNull('next_service_on')->whereDate('next_service_on', '<=', Carbon::today()->addDays($days)))
            ->orderByDesc('is_active')->orderByRaw('next_service_on is null')->orderBy('next_service_on')->orderBy('id');
    }

    /**
     * ⭐ ফাঁক ২৫২ — যন্ত্রের খাতা CSV-তে (তালিকার একই খোঁজ আর "বাকি" ছাঁকনি); Excel-এর বাংলার জন্য BOM, সূত্র-ঢোকানো আটকাতে ' আগে।
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $days = max(0, (int) app(\App\Core\Services\SettingsService::class)->get('service.equipment.due_days', 14));
        $query = $this->filtered(trim((string) $request->query('q', '')), $request->boolean('due'), $days, trim((string) $request->query('area', '')), $request->boolean('warranty'), $request->boolean('retired'), $request->boolean('down'), $request->boolean('critical'), (int) $request->query('tech', 0))->with('contract');
        app(\App\Core\Services\ExportJournal::class)->wrote((clone $query)->count());
        $safe = fn (?string $v): string => preg_match('/^[=+\-@\t\r]/', ltrim((string) $v, ' ')) === 1 ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($query, $safe): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::field.equipment_csv.'.$k), self::CSV));
            foreach ($query->lazy(500) as $e) {
                fputcsv($out, array_map($safe, [$e->customer_name, $e->customer_phone, $e->name, $e->brand, $e->model, $e->serial_no, $e->location,
                    $e->installed_on?->toDateString(), $e->interval_months === null ? '' : (string) $e->interval_months, $e->last_service_on?->toDateString(),
                    $e->next_service_on?->toDateString(), $e->warranty_until?->toDateString(), $e->contract?->document_no, $e->is_active ? '1' : '0', $e->note, $e->area]));
            }
            fclose($out);
        }, 'service-equipment-'.now()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** ⓘ CSV-র কলাম (রপ্তানি; আমদানিও একই ক্রমের প্রথম ১২টা পড়ে) */
    public const CSV = ['customer_name', 'customer_phone', 'name', 'brand', 'model', 'serial_no', 'location', 'installed_on', 'interval_months',
        'last_service_on', 'next_service_on', 'warranty_until', 'contract', 'is_active', 'note', 'area']; // ⭐ ফাঁক ২৯৬ — এলাকা শেষে

    /** ⓘ ফাঁক ২৫৩ — আমদানির কলাম, এই ক্রমে (প্রথম সারি মাথা, বাদ) */
    public const IMPORT = ['customer_name', 'customer_phone', 'name', 'brand', 'model', 'serial_no', 'location', 'installed_on', 'interval_months', 'warranty_until', 'area']; // ⭐ ফাঁক ২৯৬ — এলাকা ঐচ্ছিক, শেষে (পুরোনো ফাইল চলে)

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
                throw \Illuminate\Validation\ValidationException::withMessages(['file' => __('service::validation.equipment_import_too_many', ['n' => self::IMPORT_MAX])]);
            }
            $cells = array_map(fn ($c) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c)), array_pad(array_slice($cells, 0, count(self::IMPORT)), count(self::IMPORT), ''));
            $rows[$line] = array_map(fn (string $v) => $v === '' ? null : $v, array_combine(self::IMPORT, $cells));
        }
        fclose($fh);
        $errors = [];
        foreach ($rows as $no => $row) {
            $v = \Illuminate\Support\Facades\Validator::make($row, [
                'customer_name' => ['required', 'string', 'max:150'], 'customer_phone' => ['nullable', 'string', 'max:30'],
                'name' => ['required', 'string', 'max:120'], 'brand' => ['nullable', 'string', 'max:60'], 'model' => ['nullable', 'string', 'max:80'],
                'serial_no' => ['nullable', 'string', 'max:80'], 'location' => ['nullable', 'string', 'max:300'],
                'installed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
                'warranty_until' => ['nullable', 'date_format:Y-m-d'], 'area' => ['nullable', 'string', 'max:80'],
            ]);
            if ($v->fails()) {
                $errors[] = __('service::validation.equipment_import_line', ['line' => $no, 'error' => $v->errors()->first()]);
            }
        }
        if ($rows === [] || $errors !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages(['file' => $rows === [] ? [__('service::validation.equipment_import_empty')] : array_slice($errors, 0, 20)]);
        }
        [$added, $skipped] = \Illuminate\Support\Facades\DB::transaction(function () use ($rows, $request): array {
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
    public function tag(Request $request, Equipment $equipment, \App\Core\Engines\Print\PrintEngine $print): \Illuminate\Http\Response
    {
        $paper = \App\Core\Engines\Print\PaperSize::chosen(\App\Core\Engines\Print\PaperSize::fromQuery($request),
            (string) app(\App\Core\Services\SettingsService::class)->get('service.tag.paper', 'label-50x30'));
        $pdf = $print->render(template: 'service::print.equipment-tag', data: ['title' => $equipment->tagNo(), 'equipment' => $equipment], paper: $paper);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$equipment->tagNo().'.pdf"']);
    }

    /** ⭐ ফাঁক ২৫৯ — একটা যন্ত্রের পাতা: খুঁটিনাটি আর সার্ভিসের ইতিহাস (তার সব কাজ, নতুন আগে) */
    public function show(Request $request, Equipment $equipment): View
    {
        return view('service::equipment.show', [
            'menu' => $this->menu->forUser($request->user()),
            'equipment' => $equipment->load('contract'),
            'readings' => $equipment->readings()->limit(30)->get(), // ⭐ ফাঁক ২৬১
            'services' => $equipment->services()->with('doer')->limit(50)->get(), // ⭐ ফাঁক ২৬২
            'moves' => $equipment->moves()->limit(50)->get(), // ⭐ ফাঁক ২৬৫
            'contracts' => $this->contracts(), // ⭐ ফাঁক ২৮৬
            'reliability' => $equipment->reliability(), // ⭐ ফাঁক ২৯১
            'parentChoices' => $equipment->parentChoices(), // ⭐ ফাঁক ৩৩০
            'technicians' => \App\Modules\Service\Models\Technician::query()->with('user')->where('is_active', true)->get()->mapWithKeys(fn ($t) => [(int) $t->id => $t->name()])->all(), // ⭐ ফাঁক ৩৫৯
            'downtimes' => $equipment->downtimes()->limit(50)->get(), // ⭐ ফাঁক ৩৩৯
            // ⭐ ফাঁক ৩৬২ — এই যন্ত্রের জন্য টেকনিশিয়ানদের পরামর্শ, খোলাগুলো আগে
            'recommendations' => \App\Modules\Service\Models\VisitRecommendation::query()->where('equipment_id', $equipment->id)->with('technician.user')
                ->orderByRaw("state = 'open' desc")->orderByDesc('id')->limit(50)->get(),
            'children' => $equipment->children()->orderBy('name')->limit(100)->get(),
            // ⭐ ফাঁক ২৯৫ — এই যন্ত্রে বসানো যন্ত্রাংশ, সব কাজ জুড়ে (নতুন আগে)
            'parts' => \App\Modules\Service\Models\QuoteLine::query()->where('kind', \App\Modules\Service\Models\QuoteLine::PART)->where('used_qty', '>', 0)
                ->whereIn('job_card_id', $equipment->jobs()->select('svc_job_cards.id'))->with('jobCard:id,document_no,received_at')->orderByDesc('id')->limit(100)->get(),
            'jobs' => $equipment->jobs()->latest('received_at')->paginate(20, ['id', 'document_no', 'received_at', 'status', 'problem', 'delivered_at']),
        ]);
    }

    /** ⭐ ফাঁক ২৬১ — মিটারের রিডিং লেখা: আগের শেষ রিডিংয়ের চেয়ে কম নয় (bccomp), ভবিষ্যতের দিন নয়; একক প্রথমবার বসে */
    public function reading(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate([
            'reading' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'read_on' => ['required', 'date', 'before_or_equal:today'],
            'meter_unit' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($equipment, $data, $request): void {
            $locked = Equipment::query()->lockForUpdate()->findOrFail($equipment->id);
            $last = \App\Modules\Service\Models\EquipmentReading::query()->where('equipment_id', $locked->id)->orderByDesc('reading')->value('reading');
            if ($last !== null && bccomp((string) $data['reading'], (string) $last, 2) < 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['reading' => __('service::validation.reading_went_down', ['last' => (string) $last])]);
            }
            \App\Modules\Service\Models\EquipmentReading::query()->create(['equipment_id' => $locked->id, 'reading' => (string) $data['reading'],
                'read_on' => $data['read_on'], 'note' => $data['note'] ?? null, 'created_by' => $request->user()?->id]);
            if (($data['meter_unit'] ?? '') !== '' && ($locked->meter_unit ?? '') === '') {
                $locked->forceFill(['meter_unit' => $data['meter_unit']])->save();
            }
        });

        return redirect()->route('service.equipment.show', ['equipment' => $equipment->id])->with('saved', __('service::message.reading_saved'));
    }

    /** ⭐ ফাঁক ২৬৪ — বাতিল: দিন আর কারণ বাধ্যতামূলক; বন্ধ হয়, পরের সার্ভিসের দিন মোছে (খবর আর আসে না) */
    public function retire(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate(['retired_on' => ['required', 'date', 'before_or_equal:today'], 'retire_reason' => ['required', 'string', 'min:3', 'max:200']]);
        abort_unless($equipment->is_active, 422);
        $equipment->forceFill(['is_active' => false, 'retired_on' => $data['retired_on'], 'retire_reason' => $data['retire_reason'], 'next_service_on' => null])->save();

        return redirect()->route('service.equipment.show', ['equipment' => $equipment->id])->with('saved', __('service::message.equipment_retired'));
    }

    /** ⭐ ফাঁক ২৬৫ — সরানো বা হাতবদল: আগের গ্রাহক/জায়গা ইতিহাসে, যন্ত্রে নতুনটা; এক লেনদেনে, তালাসহ */
    public function move(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate([
            'moved_on' => ['required', 'date', 'before_or_equal:today'],
            'to_customer' => ['required', 'string', 'max:150'],
            'to_phone' => ['nullable', 'string', 'max:30'],
            'to_location' => ['nullable', 'string', 'max:300'],
            'move_note' => ['nullable', 'string', 'max:200'],
        ]);
        abort_unless($equipment->is_active, 422);
        \Illuminate\Support\Facades\DB::transaction(function () use ($equipment, $data, $request): void {
            $locked = Equipment::query()->lockForUpdate()->findOrFail($equipment->id);
            \App\Modules\Service\Models\EquipmentMove::query()->create(['equipment_id' => $locked->id, 'moved_on' => $data['moved_on'],
                'from_customer' => $locked->customer_name, 'from_phone' => $locked->customer_phone, 'from_location' => $locked->location,
                'to_customer' => $data['to_customer'], 'to_phone' => $data['to_phone'] ?? null, 'to_location' => $data['to_location'] ?? null,
                'note' => $data['move_note'] ?? null, 'created_by' => $request->user()?->id]);
            $locked->forceFill(['customer_name' => $data['to_customer'], 'customer_phone' => $data['to_phone'] ?? null, 'location' => $data['to_location'] ?? null,
                'customer_id' => $data['to_customer'] === $locked->customer_name ? $locked->customer_id : null])->save();
        });

        return redirect()->route('service.equipment.show', ['equipment' => $equipment->id])->with('saved', __('service::message.equipment_moved'));
    }

    /**
     * ⭐ ফাঁক ২৭১ — গ্রাহকের সাইটের রিপোর্ট (ServiceTitan-এর "customer equipment summary"): এক গ্রাহকের (মোবাইল ধরে, না থাকলে নাম) সব
     *   চালু যন্ত্র — শেষ ও পরের সার্ভিস, ওয়ারেন্টি, চুক্তি; ছাপার মতো, গ্রাহককে দেওয়ার জন্য।
     */
    public function site(Request $request): View
    {
        $data = $request->validate(['phone' => ['nullable', 'string', 'max:30'], 'name' => ['nullable', 'string', 'max:150']]);
        $phone = trim((string) ($data['phone'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));
        $items = $phone === '' && $name === '' ? collect() : Equipment::query()->with('contract')->where('is_active', true)
            ->when($phone !== '', fn ($q) => $q->where('customer_phone', $phone), fn ($q) => $q->where('customer_name', $name))
            ->orderBy('location')->orderBy('name')->limit(500)->get();

        return view('service::equipment.site', ['menu' => $this->menu->forUser($request->user()), 'phone' => $phone, 'name' => $name, 'items' => $items]);
    }

    /**
     * ⭐ ফাঁক ২৭৫ — যন্ত্রের সার্ভিসের ইতিহাসের কাগজ (PDF, A4): খুঁটিনাটি, সার্ভিসের খাতা, মিটার, কাজ — গ্রাহক বা অডিটরকে দেওয়ার জন্য।
     */
    public function historyPdf(Request $request, Equipment $equipment, \App\Core\Engines\Print\PrintEngine $print): \Illuminate\Http\Response
    {
        $pdf = $print->render(template: 'service::print.equipment-history', data: ['title' => $equipment->tagNo(), 'equipment' => $equipment->load('contract'),
            'services' => $equipment->services()->with('doer')->limit(200)->get(), 'readings' => $equipment->readings()->limit(50)->get(),
            'jobs' => $equipment->jobs()->latest('received_at')->limit(100)->get(['id', 'document_no', 'received_at', 'status', 'problem'])],
            paper: \App\Core\Engines\Print\PaperSize::chosen(\App\Core\Engines\Print\PaperSize::fromQuery($request), 'a4'));

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$equipment->tagNo().'-history.pdf"']);
    }

    /** @return array<string, string> ⭐ ফাঁক ২৭৭ — খাতায় যত এলাকা আছে, ছাঁকনির জন্য */
    private function areas(): array
    {
        return Equipment::query()->whereNotNull('area')->where('area', '!=', '')->distinct()->orderBy('area')->limit(300)->pluck('area')
            ->mapWithKeys(fn ($a) => [(string) $a => (string) $a])->all();
    }

    /**
     * ⭐ ফাঁক ২৮৬ — যন্ত্রের খুঁটিনাটি ঠিক করা: নাম, ব্র্যান্ড, মডেল, ক্রমিক নম্বর (অন্য যন্ত্রের সাথে মিলবে না), এলাকা, সার্ভিসের ব্যবধান,
     *   ওয়ারেন্টি, চুক্তি, টীকা। ⓘ ঠিকানা আর মালিক বদলায় "সরানো" দিয়ে (ফাঁক ২৬৫), যাতে খাতায় থাকে। ব্যবধান বদলালে পরের দিন নতুন করে।
     */
    public function update(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'brand' => ['nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:80'],
            'serial_no' => ['nullable', 'string', 'max:80', function (string $attr, mixed $v, \Closure $fail) use ($equipment): void {
                if (is_string($v) && trim($v) !== '' && Equipment::query()->where('serial_no', trim($v))->whereKeyNot($equipment->id)->exists()) {
                    $fail(__('service::validation.equipment_serial_taken'));
                }
            }],
            'area' => ['nullable', 'string', 'max:80'],
            'interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'interval_reading' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'warranty_until' => ['nullable', 'date'],
            'contract_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(array_keys($this->contracts()))],
            'note' => ['nullable', 'string', 'max:300'],
            'manual_url' => ['nullable', 'url:http,https', 'max:300'], // ⭐ ফাঁক ২৯৩
            'access_note' => ['nullable', 'string', 'max:300'], // ⭐ ফাঁক ৩২৭
            'criticality' => ['required', 'string', \Illuminate\Validation\Rule::in(Equipment::CRITICALITY)], // ⭐ ফাঁক ৩৫১
            'preferred_technician_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('svc_technicians', 'id')->where('company_id', \App\Core\Support\CompanyContext::id())->where('is_active', true)], // ⭐ ফাঁক ৩৫৯
            'checklist' => ['nullable', 'string', 'max:2000'], // ⭐ ফাঁক ৩১০
            // ⭐ ফাঁক ৩৩০ — এক ধাপ: যার নিচে অন্য যন্ত্র আছে, সে নিজে কারো নিচে নয়
            'parent_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(array_keys($equipment->parentChoices())), function (string $attr, mixed $v, \Closure $fail) use ($equipment): void {
                if ($v !== null && $equipment->children()->exists()) {
                    $fail(__('service::validation.equipment_parent_has_children'));
                }
            }],
        ]);
        $months = isset($data['interval_months']) ? (int) $data['interval_months'] : null;
        $fill = [...$data, 'interval_months' => $months, 'interval_reading' => ($data['interval_reading'] ?? '') === '' ? null : (string) $data['interval_reading']];
        if ($months !== $equipment->interval_months) {
            $fill['next_service_on'] = Equipment::nextFrom($equipment->last_service_on ?? $equipment->installed_on ?? Carbon::today(), $months);
        }
        $equipment->forceFill($fill)->save();

        return redirect()->route('service.equipment.show', ['equipment' => $equipment->id])->with('saved', __('service::message.equipment_saved'));
    }

    /**
     * @return \Illuminate\Support\Collection<int, object{area: ?string, active: int, due: int, overdue: int}> ⭐ ফাঁক ২৮৯ — এলাকা ধরে চালু যন্ত্র,
     *   শিগগির বাকি (`service.equipment.due_days`-এর মধ্যে) আর দিন পেরোনো — কোন এলাকায় আগে লোক পাঠাতে হবে; দিন পেরোনো বেশি আগে।
     */
    private function byArea(int $days): \Illuminate\Support\Collection
    {
        $today = Carbon::today()->toDateString();
        $soon = Carbon::today()->addDays($days)->toDateString();

        return Equipment::query()->where('is_active', true)->groupBy('area')
            ->selectRaw('area, count(*) as active, sum(case when next_service_on is not null and next_service_on <= ? then 1 else 0 end) as due, '
                .'sum(case when next_service_on is not null and next_service_on < ? then 1 else 0 end) as overdue', [$soon, $today])
            ->toBase()->get()->map(fn ($r) => (object) ['area' => $r->area, 'active' => (int) $r->active, 'due' => (int) $r->due, 'overdue' => (int) $r->overdue])
            ->sortByDesc(fn ($r) => [$r->overdue, $r->due])->values();
    }

    /** ⭐ ফাঁক ৩০১ — টিক দেওয়া যন্ত্রগুলোকে একসাথে একটা এলাকায় (রুট সাজানোর জন্য); ফাঁকা দিলে এলাকা মোছে */
    public function areaMany(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'], 'set_area' => ['nullable', 'string', 'max:80']]);
        $area = trim((string) ($data['set_area'] ?? ''));
        $items = Equipment::query()->whereIn('id', array_map('intval', $data['ids']))->get();
        $items->each(fn (Equipment $e) => $e->forceFill(['area' => $area === '' ? null : $area])->save());

        return back()->with('saved', __('service::message.equipment_area_set', ['n' => $items->count()]));
    }

    /**
     * ⭐ ফাঁক ৩০২ — এলাকার রুট-কাগজ (PDF, A4): `service.equipment.due_days`-এর মধ্যে সার্ভিস বাকি চালু যন্ত্র, এলাকা দিলে সেই এলাকার —
     *   এলাকা, ঠিকানা ধরে সাজানো, গ্রাহক আর ফোনসহ; টেকনিশিয়ান হাতে নিয়ে বের হয়, পাশে টিক আর সইয়ের ঘর।
     */
    public function routeSheet(Request $request, \App\Core\Engines\Print\PrintEngine $print): \Illuminate\Http\Response
    {
        $days = max(0, (int) app(\App\Core\Services\SettingsService::class)->get('service.equipment.due_days', 14));
        $area = trim((string) $request->query('area', ''));
        $items = $this->filtered('', true, $days, $area)->reorder()->orderBy('area')->orderBy('location')->orderBy('next_service_on')->limit(300)->get();
        $pdf = $print->render(template: 'service::print.equipment-route', data: ['title' => __('service::field.route_sheet'), 'items' => $items, 'area' => $area, 'days' => $days],
            paper: \App\Core\Engines\Print\PaperSize::chosen(\App\Core\Engines\Print\PaperSize::fromQuery($request), 'a4'));

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="route-sheet.pdf"']);
    }

    /** ⭐ ফাঁক ৩১১ — এলাকার টেকনিশিয়ান বসানো বা মোছা (ফাঁকা দিলে মোছে) */
    public function areaTechnician(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'area' => ['required', 'string', 'max:80'],
            'technician_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::in(\App\Modules\Service\Models\Technician::query()->where('is_active', true)->pluck('id')->all())],
        ]);
        $area = trim($data['area']);
        $row = \App\Modules\Service\Models\AreaTechnician::query()->where('area', $area)->first();
        if (($data['technician_id'] ?? null) === null) {
            $row?->delete();
        } elseif ($row === null) {
            \App\Modules\Service\Models\AreaTechnician::query()->create(['area' => $area, 'technician_id' => (int) $data['technician_id'], 'created_by' => $request->user()?->id]);
        } else {
            $row->forceFill(['technician_id' => (int) $data['technician_id']])->save();
        }

        return back()->with('saved', __('service::message.equipment_saved'));
    }

    /**
     * ⭐ ফাঁক ৩২০ — সার্ভিসের খাতা CSV-তে (অডিট, চুক্তির প্রমাণ): সময়ের মধ্যে করা প্রতিটা যন্ত্র-সার্ভিস — দিন, যন্ত্র, গ্রাহক, এলাকা,
     *   কবে বাকি ছিল, সময়মতো কি না, রিডিং, টীকা, কে করল। Excel-এর বাংলার জন্য BOM, সূত্র-ঢোকানো আটকাতে ' আগে।
     */
    public function servicesCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$from, $to] = \App\Modules\Service\Http\Controllers\KpiController::span($request);
        $query = \App\Modules\Service\Models\EquipmentService::query()->with(['equipment', 'doer'])
            ->whereBetween('done_on', [$from->toDateString(), $to->toDateString()])->orderBy('done_on')->orderBy('id');
        app(\App\Core\Services\ExportJournal::class)->wrote((clone $query)->count());
        $safe = fn (mixed $v): string => preg_match('/^[=+\-@\t\r]/', ltrim((string) $v, ' ')) === 1 ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($query, $safe): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::field.service_log_csv.'.$k), ['done_on', 'tag', 'equipment', 'customer', 'area', 'was_due_on', 'on_time', 'reading', 'note', 'done_by']));
            foreach ($query->lazy(500) as $sv) {
                $e = $sv->equipment;
                $on = $sv->onTime();
                fputcsv($out, array_map($safe, [$sv->done_on?->format('Y-m-d'), $e?->tagNo(), trim(($e->name ?? '').' '.($e->brand ?? '').' '.($e->model ?? '')), $e?->customer_name,
                    $e?->area, $sv->was_due_on?->format('Y-m-d'), $on === null ? '' : ($on ? '1' : '0'), $sv->reading, $sv->note, $sv->doer?->name]));
            }
            fclose($out);
        }, 'equipment-services-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** ⭐ ফাঁক ৩৩৯ — যন্ত্র বন্ধ হলো (কারণ লাগে); আগেই বন্ধ থাকলে আবার নয় */
    public function down(Request $request, Equipment $equipment): RedirectResponse
    {
        abort_unless($equipment->is_active, 422);
        $data = $request->validate(['down_note' => ['required', 'string', 'max:200']]);
        \Illuminate\Support\Facades\DB::transaction(function () use ($equipment, $data, $request): void {
            Equipment::query()->lockForUpdate()->findOrFail($equipment->id);
            if (\App\Modules\Service\Models\EquipmentDowntime::query()->where('equipment_id', $equipment->id)->whereNull('up_at')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['down_note' => __('service::validation.equipment_already_down')]);
            }
            \App\Modules\Service\Models\EquipmentDowntime::query()->create(['equipment_id' => $equipment->id, 'down_at' => now(), 'note' => $data['down_note'], 'down_by' => $request->user()?->id]);
        });
        $this->tellDown($equipment, $data['down_note']);

        return redirect()->route('service.equipment.show', ['equipment' => $equipment->id])->with('saved', __('service::message.equipment_down'));
    }

    /** ⭐ ফাঁক ৩৩৯ — যন্ত্র আবার চালু */
    public function up(Request $request, Equipment $equipment): RedirectResponse
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($equipment, $request): void {
            $open = \App\Modules\Service\Models\EquipmentDowntime::query()->where('equipment_id', $equipment->id)->whereNull('up_at')->lockForUpdate()->first();
            if ($open === null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['down_note' => __('service::validation.equipment_not_down')]);
            }
            $open->forceFill(['up_at' => now(), 'up_by' => $request->user()?->id])->save();
        });

        return redirect()->route('service.equipment.show', ['equipment' => $equipment->id])->with('saved', __('service::message.equipment_up'));
    }

    /**
     * ⭐ ফাঁক ৩৪২ — যন্ত্র বন্ধ হলে মাঠের ব্যবস্থাপকদের সাথে সাথে খবর (সেটিং `service.equipment.down_notice`, ডিফল্ট বন্ধ);
     *   চালু চুক্তির যন্ত্র হলে জরুরি (SLA-র ঘড়ি চলছে)। ⓘ খবর না গেলেও বন্ধ লেখা থাকে।
     */
    private function tellDown(Equipment $equipment, string $note): void
    {
        if (! (bool) app(\App\Core\Services\SettingsService::class)->get('service.equipment.down_notice', false)) {
            return;
        }
        $contract = $equipment->contract_id !== null && $equipment->contract?->status === \App\Modules\Service\Models\Contract::ACTIVE;
        // ⭐ ফাঁক ৩৫২ — খুব জরুরি যন্ত্র (ফাঁক ৩৫১) বন্ধ হলেও উঁচু অগ্রাধিকার
        $notify = app(\App\Core\Services\NotificationService::class);
        $title = (string) __('service::notify.equipment_down_title', ['tag' => $equipment->tagNo(), 'name' => $equipment->name, 'customer' => (string) $equipment->customer_name]);
        \App\Models\User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey(\App\Core\Support\CompanyContext::id()))->get()
            ->filter(fn (\App\Models\User $u): bool => $u->can('service.field.manage'))
            ->each(function (\App\Models\User $u) use ($notify, $title, $note, $equipment, $contract): void {
                try {
                    $notify->send($u, 'service.equipment_down', $title, $note, route('service.equipment.show', ['equipment' => $equipment->id]),
                        priority: $contract || $equipment->criticality === 'critical' ? 'high' : null, key: 'svc-down:'.$equipment->id.':'.now()->format('YmdHi'));
                } catch (\Throwable $e) {
                    report($e);
                }
            });
    }

    /**
     * ⭐ ফাঁক ৩৪৬ — বন্ধ থাকার খাতা CSV (ServiceTitan/Zoho FSM-এর "asset downtime log", চুক্তির SLA হিসাবের জন্য):
     *   সময়ের সঙ্গে মেলে এমন প্রতিটা বন্ধ — ট্যাগ, যন্ত্র, গ্রাহক, কবে বন্ধ, কবে চালু, সময়ের ভেতরের ঘণ্টা, কারণ, কে লিখলেন।
     */
    public function downtimesCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$from, $to] = \App\Modules\Service\Http\Controllers\KpiController::span($request);
        $query = \App\Modules\Service\Models\EquipmentDowntime::query()->with(['equipment', 'downUser', 'upUser'])
            ->where('down_at', '<=', $to)->where(fn ($q) => $q->whereNull('up_at')->orWhere('up_at', '>=', $from))
            ->orderBy('down_at')->orderBy('id');
        app(\App\Core\Services\ExportJournal::class)->wrote((clone $query)->count());
        $safe = fn (mixed $v): string => preg_match('/^[=+\-@\t\r]/', ltrim((string) $v, ' ')) === 1 ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($query, $safe, $from, $to): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::field.downtime_csv.'.$k), ['tag', 'equipment', 'customer', 'down_at', 'up_at', 'hours', 'note', 'down_by', 'up_by']));
            foreach ($query->lazy(500) as $d) {
                $e = $d->equipment;
                fputcsv($out, array_map($safe, [$e?->tagNo(), trim(($e->name ?? '').' '.($e->brand ?? '').' '.($e->model ?? '')), $e?->customer_name,
                    $d->down_at->format('Y-m-d H:i'), $d->up_at?->format('Y-m-d H:i'), $d->hours($from, $to), $d->note, $d->downUser?->name, $d->upUser?->name]));
            }
            fclose($out);
        }, 'downtimes-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
