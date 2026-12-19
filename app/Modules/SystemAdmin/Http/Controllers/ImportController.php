<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Contracts\WarnsOnPartialImport;
use App\Core\Services\ImportRunner;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * পুরনো খাতা থেকে আনা।
 *
 * প্রতিটা নতুন গ্রাহক আসে Tally, Excel বা হাতের খাতা নিয়ে। প্রথম দিনে
 * তিনশো গ্রাহক হাতে তুলতে বললে go-live ছয় মাস পিছিয়ে যায় — আর সেটা
 * ফিচারের অভাব নয়, ঠিক এই পর্দাটার অভাব।
 *
 * দুই ধাপ, ইচ্ছাকৃতভাবে: আগে দেখা, তারপর বসানো। একধাপে করলে তিনশো
 * সারির মধ্যে দুইটা ভুল থাকলে ব্যবহারকারী জানতেন না কোন দুইটা, আর
 * ফাইলটা চোখে খুঁজতে হত।
 *
 * কোন কোন জিনিস আনা যায় তা এখানে লেখা নেই — মডিউলগুলো নিজেরা ঘোষণা
 * করে (সেকশন ১৯.৭)।
 */
class ImportController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly ImportRunner $imports,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        // ইমপোর্ট মানে অনেক সারি একসাথে বসানো — রোজকার কাজের অনুমতি নয়
        return [new Middleware('can:system_admin.import.manage')];
    }

    public function index(Request $request): View
    {
        $kinds = $this->kinds();
        // ⓘ পণ্য বা শুরুর মজুদের পাতা থেকে এলে সেই ধরনটাই আগে বাছা (MRG, ২১ ডিসেম্বর ২০২৬) — কেবল তালিকার কোনো চাবি হলে
        $asked = $request->query('kind');
        $preselect = is_string($asked) && isset($kinds[$asked]) ? $asked : null;

        return view('system_admin::import.index', [
            'menu' => $this->menu->forUser($request->user()),
            'kinds' => $kinds,
            'preselect' => $preselect,
            // ⭐ আগে থেকে ভরা নমুনার ছাঁকনি, ধরন ধরে — পণ্যের তালিকা থেকে এলে তার ছাঁকনিও বাছা ([[PrefillsItsTemplate]])
            'prefills' => $this->prefills(),
            'prefillChosen' => array_map(fn ($v): string => is_scalar($v) ? (string) $v : '', (array) $request->query()),
            'result' => session('import_result'),
            'checked' => session('import_checked'),
            'maxRows' => ImportRunner::MAX_ROWS,
        ]);
    }

    /**
     * নমুনা ফাইল।
     *
     * ব্যবহারকারীকে কলামের নাম মুখস্থ করতে বলা যায় না; নমুনাটা নামিয়ে
     * ভরে ফেরত দেওয়াই সবচেয়ে কম ভুলের পথ।
     */
    public function template(Request $request, string $kind): StreamedResponse
    {
        abort_unless(isset($this->imports->available()[$kind]), 404);

        // ⓘ ছাঁকনি query থেকে — কোনগুলো চলে, ইমপোর্টার নিজে বলে ([[PrefillsItsTemplate]])
        // ⭐ সোজা php://output-এ, সারি ধরে — হাজারো পণ্যের নমুনা মেমরিতে জমে না (MRG, ২১ ডিসেম্বর ২০২৬)
        $filters = (array) $request->query();
        $this->imports->importerFor($kind);

        return response()->streamDownload(
            function () use ($kind, $filters): void {
                $out = fopen('php://output', 'w');
                if ($out === false) {
                    return;
                }
                $this->imports->templateTo($kind, $filters, $out);
                fclose($out);
            },
            "abos-{$kind}-template.csv",
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /** আগে দেখা — কিছু সেভ না করে। */
    public function check(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $result = $this->imports->check($data['kind'], $request->file('file'));
        $bad = [];
        foreach ($result['rows'] as $row) {
            if ($row['errors'] !== []) {
                $bad[$row['line']] = implode(' · ', $row['errors']);
            }
        }
        $this->keepErrorRows($request, $data['kind'], $bad);

        return back()->with('import_checked', [
            'kind' => $data['kind'],
            ...$result,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $result = $this->imports->run($data['kind'], $request->file('file'));
        $this->keepErrorRows($request, $data['kind'], collect($result['failed'])->filter(fn ($f) => $f['line'] > 0)
            ->mapWithKeys(fn ($f) => [(int) $f['line'] => (string) $f['error']])->all());

        if ($result['imported'] === 0 && $result['failed'] === []) {
            return back()->withErrors(['file' => __('core.import.nothing_to_import')]);
        }

        /*
         * কিছু সারি ব্যর্থ হলে জোরালো সতর্কবার্তা।
         *
         * "৮ সফল, ২ ব্যর্থ" একটা পরিসংখ্যান, সতর্কবার্তা নয় — পণ্যের
         * তালিকায় ঠিক আছে, কিন্তু কিছু ইমপোর্ট একটা দলিল (খোলার জের),
         * আর অর্ধেক দলিল মানে নীরব ভুল। সাধারণ বার্তা সব ইমপোর্টে; যে
         * ইমপোর্টার নিজেকে দলিল বলে (WarnsOnPartialImport) তার নিজের কড়া
         * বার্তা তাকে ছাপিয়ে যায়।
         */
        $warning = null;

        if ($result['failed'] !== []) {
            $warning = __('core.import.partial_warning');

            $importer = app($this->imports->importerFor($data['kind']));

            if ($importer instanceof WarnsOnPartialImport
                && ($specific = $importer->partialWarning()) !== null) {
                $warning = $specific;
            }

            /*
             * ⚠️ যে ইমপোর্টার আংশিক বসতেই দেয় না, তার বার্তা সবার উপরে।
             *
             * উপরের দুইটা বার্তাই ধরে নেয় কিছু সারি বসে গেছে — "৮ সফল, ২
             * ব্যর্থ"। এখানে **একটাও বসেনি**, আর সেটা না বললে ব্যবহারকারী
             * উল্টো ভয় পেতেন: ভাবতেন অর্ধেক ঢুকে গেছে, আর কোনগুলো ঢুকল
             * তা খুঁজতে বসতেন — যা এই নিয়মটার ঠিক উল্টো ফল।
             * [[ImportRunner::runAllOrNothing()]] বার্তাটা নিজেই দেয়।
             */
            if (isset($result['refused'])) {
                $warning = $result['refused'];
            }
        }

        return back()->with('import_result', [
            'kind' => $data['kind'],
            'warning' => $warning,
            ...$result,
        ]);
    }

    /**
     * @return array{kind: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', array_keys($this->imports->available()))],
            /*
             * mimes-এ csv ও txt দুটোই।
             *
             * উইন্ডোজে Excel থেকে "CSV" সেভ করলে ফাইলটার MIME অনেক সময়
             * text/plain হয়ে আসে, আর শুধু csv লিখলে ব্যবহারকারীর নিজের
             * তৈরি ফাইলটাই প্রত্যাখ্যাত হত।
             */
            // ⭐ xlsx-ও (MRG, ২১ ডিসেম্বর ২০২৬) — প্রথম শিট পড়া হয় ([[ImportRunner::read()]]); ⓘ কিছু xlsx-কে সার্ভার কেবল zip
            //   চেনে, তাই zip-ও — ভেতরটা Excel না হলে পাঠকই ফেরায় (core.import.xlsx_unreadable)
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,zip', 'max:5120'],
        ]);
    }

    /**
     * আগে থেকে ভরা নমুনার ধরনগুলো আর তাদের ছাঁকনি।
     *
     * @return array<string, array<string, array{label: string, options: array<string, string>}>>
     */
    private function prefills(): array
    {
        $out = [];

        foreach ($this->imports->available() as $key => $class) {
            $importer = app($class);
            if ($importer instanceof \App\Core\Contracts\PrefillsItsTemplate) {
                $out[$key] = $importer->templateFilters();
            }
        }

        return $out;
    }

    /**
     * @return array<string, string>
     */
    private function kinds(): array
    {
        $kinds = [];

        foreach ($this->imports->available() as $key => $class) {
            $kinds[$key] = __($class::label());
        }

        return $kinds;
    }

    /**
     * ⭐ CRM ষষ্ঠ তালিকা ৫০ — ভুল সারির ফাইল নামানো। ⛔ কেবল যিনি ফাইলটা পাঠিয়েছেন (তাঁর সেশনের চাবি); একবার নামালে মোছে।
     */
    public function errors(Request $request, string $token): StreamedResponse
    {
        $owned = (array) $request->session()->get('import_error_files', []);
        abort_unless(isset($owned[$token]) && Storage::disk('local')->exists('import-errors/'.$token.'.csv'), 404);
        $csv = (string) Storage::disk('local')->get('import-errors/'.$token.'.csv');
        Storage::disk('local')->delete('import-errors/'.$token.'.csv');
        $kind = preg_replace('/[^a-z0-9_]/', '', (string) $owned[$token]) ?: 'import';
        unset($owned[$token]);
        $request->session()->put('import_error_files', $owned);

        return response()->streamDownload(fn () => print ($csv), "abos-{$kind}-errors.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param  array<int, string>  $bad */
    private function keepErrorRows(Request $request, string $kind, array $bad): void
    {
        $csv = $this->imports->errorRows($kind, $request->file('file'), $bad);
        if ($csv === null) {
            return;
        }
        $token = \Illuminate\Support\Str::random(40);
        Storage::disk('local')->put('import-errors/'.$token.'.csv', $csv);
        $owned = (array) $request->session()->get('import_error_files', []);
        $owned[$token] = $kind;
        $request->session()->put('import_error_files', $owned);
        $request->session()->flash('import_error_file', $token);
    }
}
