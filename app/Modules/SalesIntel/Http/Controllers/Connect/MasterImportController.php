<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\Services\ImportRunner;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Imports\MasterImporter;
use App\Modules\SalesIntel\Imports\ProductImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ⭐ Excel আমদানি — নমুনা v4-এর পর্দা ২১ (মালিক, ৫ ডিসেম্বর ২০২৬): কী আনবেন → ফাইল → দেখে নিন → আনুন।
 *
 * ⓘ পড়া, যাচাই আর বসানো কোরের [[ImportRunner]] দিয়ে — অন্য সব আমদানির একই পথ; Excel থেকে "CSV (UTF-8)" হিসেবে রাখা ফাইল।
 * ⓘ "দেখে নিন"-এর ফাইলটাই "আনুন"-এ বসে — আবার তুলতে হয় না, আর দেখা ফাইল আর বসানো ফাইল আলাদা হওয়ার পথ নেই:
 *   ফাইল ব্যক্তিগত ডিস্কে, নাম অনুমান-অযোগ্য, টোকেন session-এ (অন্যের টোকেনে কারও ফাইল বসে না)।
 * ⛔ একটা সারিতেও ভুল থাকলে "আনুন" বন্ধ, আর দরজাতেও কিছু বসে না ([[MasterImporter]] → RefusesAPartialImport)।
 */
final class MasterImportController implements HasMiddleware
{
    /** পর্দার নাম → কোরের ইমপোর্টারের চাবি (module.php `imports`) */
    public const KINDS = ['outlets' => 'si_outlets', 'distributors' => 'si_distributors', 'routes' => 'si_routes', 'team' => 'si_team', 'products' => 'si_products'];

    private const DIR = 'si-import';

    public function __construct(
        private readonly ImportRunner $imports,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.master.manage')];
    }

    /**
     * ⛔ যে ধরনগুলো এই মানুষ চালাতে পারেন — পণ্যে Inventory-র "পণ্য বানানো" চাবিও লাগে ([[ImportRunner::available()]]);
     *   চাবি নেই তো তালিকায় দেখায় না, আর হাতে লিখে পাঠালেও "ধরন ভুল" — 500 নয়।
     *
     * @return array<string, string>
     */
    private function mine(): array
    {
        $runnable = $this->imports->available();

        return array_filter(self::KINDS, fn (string $key): bool => isset($runnable[$key]));
    }

    /** ⓘ ইমপোর্টের ফর্ম (ফাইল বাছা → যাচাই → বসানো) — তালিকা নয়, কোনো সারি আনে না */
    public function create(Request $request): View
    {
        $checked = $request->session()->get('si_import');
        $mine = $this->mine();
        $kind = $checked['kind'] ?? (isset($mine[$request->query('kind')]) ? PhoneInput::text($request, 'kind') : 'outlets');

        return view('sales_intel::connect.import.index', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'kindKeys' => array_keys($mine),
            'checked' => $checked,
            'result' => $request->session()->get('si_import_result'),
            'maxRows' => ImportRunner::MAX_ROWS,
        ]);
    }

    public function template(string $kind): StreamedResponse
    {
        abort_unless(isset($this->mine()[$kind]), 404);

        $csv = $this->imports->template(self::KINDS[$kind]);

        return response()->streamDownload(fn () => print ($csv), "abos-si-{$kind}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** দেখে নিন — কিছু বসে না; প্রতিটা সারি: নতুন, বদল, নয়তো থামবে (কারণসহ) */
    public function check(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys($this->mine()))],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);
        $this->forget($request);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $token = (string) Str::uuid();
        Storage::disk('local')->putFileAs(self::DIR, $file, $token.'.csv');

        $key = self::KINDS[$data['kind']];
        /** @var class-string<MasterImporter|ProductImporter> $class */
        $class = $this->imports->importerFor($key);
        $checked = $this->imports->check($key, $file);

        $rows = [];
        $counts = ['new' => 0, 'update' => 0, 'stop' => 0];
        foreach ($checked['rows'] as $r) {
            $will = $r['errors'] !== [] ? 'stop' : ($class::exists(trim((string) ($r['data']['code'] ?? ''))) ? 'update' : 'new');
            $counts[$will]++;
            if ($will !== 'new' && count($rows) < 300) {
                $rows[] = ['line' => $r['line'], 'data' => $r['data'], 'will' => $will, 'errors' => $r['errors']];
            }
        }
        usort($rows, fn ($a, $b) => [$a['will'] !== 'stop', $a['line']] <=> [$b['will'] !== 'stop', $b['line']]);

        $request->session()->put('si_import', [
            'kind' => $data['kind'], 'token' => $token, 'file' => $file->getClientOriginalName(),
            'counts' => $counts, 'total' => count($checked['rows']), 'truncated' => $checked['truncated'], 'rows' => $rows,
            'columns' => array_keys($class::columns()),
        ]);

        return redirect()->route('sales_intel.connect.import', ['kind' => $data['kind']]);
    }

    /** আনুন — দেখা ফাইলটাই; একটা ভুলেও কিছু বসে না */
    public function store(Request $request): RedirectResponse
    {
        $checked = $request->session()->get('si_import');
        $token = PhoneInput::posted($request, 'token');
        $path = self::DIR.'/'.$token.'.csv';

        if ($checked === null || ! hash_equals((string) $checked['token'], $token) || ! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages(['file' => __('sales_intel::import.check_again')]);
        }

        $file = new UploadedFile(Storage::disk('local')->path($path), (string) $checked['file'], 'text/csv', null, true);
        $result = $this->imports->run(self::KINDS[$checked['kind']], $file);
        $this->forget($request);

        if (isset($result['refused']) || $result['failed'] !== []) {
            return redirect()->route('sales_intel.connect.import', ['kind' => $checked['kind']])
                ->withErrors(['file' => $result['refused'] ?? __('sales_intel::import.refused')])
                ->with('si_import_result', ['failed' => $result['failed'], 'imported' => 0, 'kind' => $checked['kind']]);
        }

        return redirect()->route('sales_intel.connect.import', ['kind' => $checked['kind']])
            ->with('si_import_result', ['imported' => $result['imported'], 'failed' => [], 'kind' => $checked['kind']])
            ->with('saved', __('sales_intel::import.done', ['n' => $result['imported']]));
    }

    /** নতুন ফাইল দিন — আগের দেখা ফাইল মুছে শুরু থেকে */
    public function reset(Request $request): RedirectResponse
    {
        $kind = $request->session()->get('si_import')['kind'] ?? 'outlets';
        $this->forget($request);

        return redirect()->route('sales_intel.connect.import', ['kind' => $kind]);
    }

    private function forget(Request $request): void
    {
        $old = $request->session()->pull('si_import');
        if (is_array($old) && preg_match('/^[0-9a-f-]{36}$/', (string) ($old['token'] ?? '')) === 1) {
            Storage::disk('local')->delete(self::DIR.'/'.$old['token'].'.csv');
        }
    }
}
