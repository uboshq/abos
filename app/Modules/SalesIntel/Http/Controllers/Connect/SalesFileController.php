<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Services\Connect\SalesFile;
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
 * ⭐ বিক্রয়ের ফাইল তোলা — পরিকল্পনার গ-৬ (মালিক, ৭ ডিসেম্বর ২০২৬); চেহারা আমদানির পাতার (নমুনা v4-এর পর্দা ২১) হুবহু।
 *
 * ⓘ ধাপ: কোন সংযোগ (কার ফাইল) আর কী ধরন → ফাইল → কলাম মেলানো (ডিপোর নিজের Excel হলে, একবারই — চাবিতে মনে থাকে) → দেখে নিন → আনুন।
 * ⓘ "দেখে নিন"-এর ফাইলটাই "আনুন"-এ বসে — ফাইল ব্যক্তিগত ডিস্কে, নাম অনুমান-অযোগ্য, টোকেন session-এ (আমদানির একই নিয়ম)।
 * ⛔ সংযোগ বাছা বাধ্যতামূলক — কোড মেলানো, ডিপোর সম্মতি আর সীমা চাবির সাথে বাঁধা; সম্মতি না থাকলে ফাইলও নয়।
 */
final class SalesFileController implements HasMiddleware
{
    private const DIR = 'si-sales-file';

    public function __construct(
        private readonly SalesFile $files,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.entry.create')];
    }

    public function create(Request $request): View
    {
        $state = $request->session()->get('si_sales_file');

        return view('sales_intel::connect.import.sales', [
            'menu' => $this->menu->forUser($request->user()),
            'keys' => self::keys(),
            'kinds' => self::kinds(),
            'state' => $state,
            'result' => $request->session()->get('si_sales_file_result'),
            'maxRows' => SalesFile::MAX_ROWS,
        ]);
    }

    public function template(): StreamedResponse
    {
        $csv = "\u{FEFF}".implode(',', array_keys(SalesFile::FIELDS))."\n"
            .now()->toDateString().",D-0217,SR-0142,OUT-1001,P-0001,12,1,0,\n";

        return response()->streamDownload(fn () => print ($csv), 'abos-si-sales.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** ফাইল নেওয়া — কলাম মেলানো থাকলে সোজা "দেখে নিন", নইলে মেলানোর ধাপ */
    public function check(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'integer', Rule::in(array_keys(self::keys()))],
            'kind' => ['required', Rule::in(array_keys(self::kinds()))],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);
        $this->forget($request);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $token = (string) Str::uuid();
        Storage::disk('local')->putFileAs(self::DIR, $file, $token.'.csv');
        $path = Storage::disk('local')->path(self::DIR.'/'.$token.'.csv');

        $key = ApiKey::query()->findOrFail((int) $data['key']);
        $headers = $this->files->headers($path);
        $state = [
            'token' => $token, 'key' => $key->id, 'kind' => $data['kind'], 'file' => $file->getClientOriginalName(),
            'hash' => hash_file('sha256', $path), 'headers' => $headers,
            'map' => $this->files->guess($headers, $key->file_columns),
        ];
        $request->session()->put('si_sales_file', $this->judged($key, $state, $path));

        return redirect()->route('sales_intel.connect.sales_file');
    }

    /** কলাম মেলানো — চাবিতে মনে রাখা হয়, পরের ফাইলে আর জিজ্ঞেস নয় */
    public function columns(Request $request): RedirectResponse
    {
        [$state, $path, $key] = $this->current($request);
        $rules = [];
        foreach (SalesFile::FIELDS as $field => $required) {
            $rules['map.'.$field] = [$required ? 'required' : 'nullable', 'string', Rule::in($state['headers'])];
        }
        $map = array_map(fn ($v) => $v === '' ? null : $v, (array) $request->validate($rules)['map']);
        $map += array_fill_keys(array_keys(SalesFile::FIELDS), null);

        $key->forceFill(['file_columns' => array_filter($map)])->save();
        $request->session()->put('si_sales_file', $this->judged($key, ['map' => $map] + $state, $path));

        return redirect()->route('sales_intel.connect.sales_file');
    }

    /** আনুন — দেখা ফাইলটাই; একটা "থামবে" থাকলেও কিছু বসে না */
    public function store(Request $request): RedirectResponse
    {
        [$state, $path, $key] = $this->current($request);
        abort_unless(hash_equals((string) $state['token'], PhoneInput::posted($request, 'token')), 409);
        abort_if(SalesFile::unmapped($state['map']) !== [] || $state['counts']['stop'] > 0, 409);

        $grouped = $this->files->group($path, $state['map'], $state['kind']);
        try {
            $done = $this->files->bring($key, $grouped['groups'], (string) $state['hash'], $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('sales_intel.connect.sales_file')->withErrors($e->errors());
        }
        $this->forget($request);

        return redirect()->route('sales_intel.connect.sales_file')
            ->with('si_sales_file_result', $done)
            ->with('saved', __('sales_intel::import.sales.done', $done));
    }

    public function reset(Request $request): RedirectResponse
    {
        $this->forget($request);

        return redirect()->route('sales_intel.connect.sales_file');
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function judged(ApiKey $key, array $state, string $path): array
    {
        $state['missing'] = SalesFile::unmapped($state['map']);
        $state['counts'] = ['ready' => 0, 'waiting' => 0, 'stop' => 0];
        $state['rows'] = 0;
        $state['entries'] = [];
        if ($state['missing'] !== []) {
            return $state;
        }
        $grouped = $this->files->group($path, $state['map'], $state['kind']);
        $state['rows'] = $grouped['rows'];
        foreach ($this->files->check($key, $grouped['groups']) as $e) {
            $state['counts'][$e['will']]++;
            if (count($state['entries']) < 300) {
                $state['entries'][] = [
                    'lines' => $e['lines'], 'will' => $e['will'], 'why' => $e['why'],
                    'date' => $e['in']['entry_date'] ?? '—', 'distributor' => $e['in']['distributor'] ?? '—',
                    'sr' => $e['in']['sr'] ?? '—', 'outlet' => $e['in']['outlet'] ?? '—', 'items' => count($e['in']['lines']),
                ];
            }
        }
        // ⓘ থামবে আগে, তারপর অপেক্ষায় — মানুষের চোখ যেখানে লাগবে
        usort($state['entries'], fn ($a, $b) => [['stop' => 0, 'waiting' => 1, 'ready' => 2][$a['will']], $a['lines'][0]]
            <=> [['stop' => 0, 'waiting' => 1, 'ready' => 2][$b['will']], $b['lines'][0]]);

        return $state;
    }

    /** @return array{0: array<string, mixed>, 1: string, 2: ApiKey} */
    private function current(Request $request): array
    {
        $state = $request->session()->get('si_sales_file');
        $path = is_array($state) ? self::DIR.'/'.$state['token'].'.csv' : null;
        if ($path === null || ! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages(['file' => __('sales_intel::import.check_again')]);
        }
        $key = ApiKey::query()->whereKey((int) $state['key'])->whereIn('id', array_keys(self::keys()))->first()
            ?? throw ValidationException::withMessages(['key' => __('sales_intel::import.check_again')]);

        return [$state, Storage::disk('local')->path($path), $key];
    }

    private function forget(Request $request): void
    {
        $old = $request->session()->pull('si_sales_file');
        if (is_array($old) && preg_match('/^[0-9a-f-]{36}$/', (string) ($old['token'] ?? '')) === 1) {
            Storage::disk('local')->delete(self::DIR.'/'.$old['token'].'.csv');
        }
    }

    /** @return array<int, string> চালু সংযোগ — বাতিল নয়, সম্মতি আছে (বা লাগে না) */
    public static function keys(): array
    {
        return ApiKey::query()->whereNull('revoked_at')->whereIn('consent', ['none', 'granted'])->orderBy('name')->get()
            ->mapWithKeys(fn (ApiKey $k) => [(int) $k->id => $k->name.' · ••••'.$k->last_four])->all();
    }

    /** @return array<string, string> */
    public static function kinds(): array
    {
        return collect(Entry::KINDS)->reject(fn ($k) => $k === 'collection')
            ->mapWithKeys(fn ($k) => [$k => __('sales_intel::message.entry_kind.'.$k)])->all();
    }
}
