<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Platform\ViewAs;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Jobs\BuildExportFile;
use App\Models\ExportFile;
use App\Models\User;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\Response as PlainResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ বড় তালিকার ফাইল পেছনে তৈরি — চাওয়া মাত্র পর্দা ফেরে, ফাইল হলে বিজ্ঞপ্তি (৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে ফাইলটা ব্রাউজারের অনুরোধের ভিতরেই তৈরি হত: মাসের বড় তালিকায় মানুষ মিনিট ধরে ঘোরা চাকা দেখতেন, আর ২০০ পাতার পরে কাটা।
 *
 * ── কীভাবে ──────────────────────────────────────────────────────────
 * [[ExportListing]] দেখে তালিকাটা কত পাতার। [[self::LONG]]-এর বেশি হলে একটা সারি বসে ([[ExportFile]]), আর কাজটা কিউয়ে যায়। কিউ
 * **একই ঠিকানা** একই মানুষের হয়ে আবার খোলে — অ্যাপের আসল দরজা দিয়ে, তাই চাবি, শাখার দেয়াল, বন্ধ পর্দা, মডিউলের সীমা সব
 * আগের মতোই খাটে; মাঝপথে কারও চাবি গেলে ফাইলও থামে। পর্দার টেবিলই উৎস, দ্বিতীয় কোনো তালিকা লেখা হয় না।
 *
 * ⓘ সারি একটা অস্থায়ী ফাইলে জমে (এক লাইনে এক সারি), মেমরিতে নয়; প্রতি টুকরো [[self::SLICE_SECONDS]] সেকেন্ড, তারপর জায়গা লিখে থামে।
 * ⚠️ তৈরি চলার সময় তালিকায় নতুন সারি বসলে পাতা সরে যায় (একটা সারি দুবার, বা একটাও না)। মোট সংখ্যা বদলালে তাই গোড়া থেকে আবার;
 *   দুবারের পরেও না থামলে ফাইলের শেষে কথাটা লেখা থাকে — চুপচাপ ভুল ফাইল নয়।
 */
final class ExportDesk
{
    /** এর বেশি পাতা হলে পেছনে — ৫০ সারির পাতায় দুই হাজার সারি */
    public const LONG = 40;

    /** পেছনের কাজেও শেষ আছে — ২০০ সারির পাতায় দুই লাখ সারি */
    public const MAX_PAGES = 1000;

    private const SLICE_SECONDS = 20;

    private const RESTARTS = 2;

    private const DIR = 'exports';

    private ?ExportFile $file = null;

    /** @var 'more'|'gathered'|'empty'|null এই টুকরো কোথায় থামল; null = দরজাই খোলেনি */
    private ?string $outcome = null;

    private float $deadline = 0.0;

    public function __construct(private readonly NotificationService $notices) {}

    /** এই অনুরোধটা কি কিউয়ের টুকরো */
    public function working(): bool
    {
        return $this->file !== null;
    }

    /**
     * পেছনে যাবে কি না।
     *
     * ⓘ কেবল ব্রাউজারের CSV/Excel — ছাপা আর PDF সঙ্গে সঙ্গে দেখার, আর ফোনের অ্যাপ উত্তরেই ফাইল চায়। ⓘ `sync` কিউ মানে পেছনে চালানোর কেউ
     * নেই — তখন আগের পথ। ⛔ অন্যের চোখে দেখা ([[ViewAs]]) চলার সময় নয় — ফাইলটা কার নামে থাকবে তার উত্তর নেই।
     */
    public function wants(Request $request, ListExport $export, ?int $maxRows): bool
    {
        if (! in_array($export->format(), ['csv', 'xlsx'], true) || ! $request->isMethod('GET') || $request->expectsJson()
            || ! $request->hasSession() || ViewAs::active($request) || $request->session()->get(WebInsideApp::SESSION) === true
            || ! $request->user() instanceof User || CompanyContext::id() === null
            || config('queue.default') === 'sync' || $export->picked() !== null || $export->captured() === null) {
            return false;
        }

        $pages = $export->lastPage();

        if ($maxRows !== null && $export->rowCount() > 0) {
            $pages = min($pages, intdiv($maxRows, $export->rowCount()) + 1);
        }

        return $pages > self::LONG;
    }

    /** চাওয়াটা খাতায়, কাজটা কিউয়ে — একই তালিকা আগে থেকেই তৈরি হতে থাকলে দ্বিতীয়টা নয় */
    public function order(Request $request, ListExport $export, ?string $permission): ExportFile
    {
        /** @var User $user */
        $user = $request->user();
        $query = $request->query->all();
        unset($query[$export->pageName()], $query['per_page']);
        $url = $request->getSchemeAndHttpHost().$request->getPathInfo().'?'.http_build_query($query);
        $sees = ['seen_branch_id' => CompanyContext::branchId(), 'all_branches' => (bool) ($user->view_all_branches ?? true)];

        $same = ExportFile::query()->where('user_id', $user->getKey())->whereIn('status', ExportFile::OPEN)
            ->where('url', $url)->where($sees)->first();

        if ($same !== null) {
            return $same;
        }

        $route = (string) ($request->route()?->getName() ?? $request->path());
        $title = $export->meta()['title'] ?? null;

        $file = ExportFile::query()->create($sees + [
            'company_id' => CompanyContext::id(),
            'user_id' => $user->getKey(),
            'url' => $url,
            'route' => mb_substr($route, 0, 191),
            'title' => mb_substr(is_string($title) && $title !== '' ? $title : $route, 0, 191),
            'format' => (string) $export->format(),
            'permission' => $permission,
            'status' => ExportFile::WAITING,
            'pages_total' => $export->lastPage(),
            'state' => ['page_name' => $export->pageName()],
            'file_name' => $export->filename(),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
        ]);

        BuildExportFile::dispatch((int) $file->getKey());

        return $file;
    }

    /**
     * কিউয়ের এক টুকরো — ফেরে আরও বাকি আছে কি না।
     */
    public function work(int $id): bool
    {
        $file = ExportFile::acrossAllCompanies()->find($id);

        if ($file === null || ! in_array($file->status, ExportFile::OPEN, true)) {
            return false;
        }

        return CompanyContext::forCompany((int) $file->company_id, function () use ($file): bool {
            $user = User::query()->withoutGlobalScope('company')->find($file->user_id);

            if ($user === null || ! $user->is_active || ! $user->canAccessCompany((int) $file->company_id)) {
                $this->fail($file, 'closed');

                return false;
            }

            if ($file->status === ExportFile::WAITING) {
                $file->update(['status' => ExportFile::RUNNING]);
            }

            $outcome = $this->openThePage($file, $user);

            if ($outcome === 'more') {
                return true;
            }

            if ($outcome !== 'gathered') {
                $this->fail($file, $outcome === 'empty' ? 'empty' : 'closed');

                return false;
            }

            $this->finish($file, $user);

            return false;
        });
    }

    /**
     * একই ঠিকানা, একই মানুষ, চাওয়ার মুহূর্তের কোম্পানি আর শাখা — অ্যাপের পুরো দরজা দিয়ে।
     *
     * ⛔ মানুষটার সারিতে কিছু লেখা হয় না: কোম্পানি আর শাখা কেবল এই অনুরোধের স্মৃতিতে, আর `syncOriginal()` বলে দেয় এগুলো বদল নয়।
     */
    private function openThePage(ExportFile $file, User $user): ?string
    {
        $user->forceFill([
            'current_company_id' => $file->company_id,
            'current_branch_id' => $file->seen_branch_id,
            'view_all_branches' => $file->all_branches,
        ])->syncOriginal();

        $state = (array) $file->state;
        $request = Request::create((string) $file->url, 'GET', [(string) ($state['page_name'] ?? 'page') => (string) ($file->pages_done + 1)], [], [], array_filter([
            'REMOTE_ADDR' => $file->ip_address,
            'HTTP_USER_AGENT' => $file->user_agent,
            'HTTP_ACCEPT' => 'text/html',
            // ⓘ মানুষের ক্লিক নয় — বসে থাকার ঘড়ি আর "শেষ দেখা" এতে নড়ে না ([[IdleClock::isHuman()]])
            'HTTP_SEC_FETCH_MODE' => 'cors',
        ]));

        $before = ['request' => app('request'), 'locale' => app()->getLocale(), 'session' => config('session.driver')];
        $guard = Auth::guard('web');
        $was = $guard->user();

        config(['session.driver' => 'array']);
        $guard->setUser($user);

        $this->file = $file;
        $this->outcome = null;
        $this->deadline = microtime(true) + self::SLICE_SECONDS;

        try {
            app(Kernel::class)->handle($request);

            return $this->said();
        } finally {
            $this->file = null;
            if ($was instanceof User) {
                $guard->setUser($was);
            } elseif ($guard instanceof SessionGuard) {
                $guard->forgetUser();
            }
            config(['session.driver' => $before['session']]);
            app()->setLocale($before['locale']);
            app()->instance('request', $before['request']);
            Facade::clearResolvedInstance('request');
        }
    }

    /** ভেতরের অনুরোধ যা বলে গেল — `handle()`-এর ভেতর থেকে বসে ([[gather()]]) */
    private function said(): ?string
    {
        return $this->outcome;
    }

    /** টুকরোর শুরু — আগে যতদূর হয়েছে সেখান থেকে ([[ExportListing]] পাতা আঁকার আগে ডাকে) */
    public function resume(Request $request, ListExport $export): void
    {
        $state = (array) $this->current()->state;

        // ⓘ বড় পাতায় কম বার আঁকা — যে তালিকা পাতার মাপ মানে ([[PerPage]])
        $request->session()->put(PerPage::SESSION_KEY, max(PerPage::CHOICES));

        if (isset($state['columns'])) {
            $export->resume($state['columns'], (int) ($state['counted'] ?? 0));
        }
    }

    /**
     * এক টুকরোর পাতাগুলো — প্রথমটা আঁকা হয়েই আছে।
     *
     * @param  Closure(Request): Response  $next
     */
    public function gather(Request $request, Closure $next, ListExport $export, ?int $maxRows): Response
    {
        $file = $this->current();
        $state = (array) $file->state;

        if ($export->captured() === null) {
            $this->outcome = 'empty';

            return new PlainResponse('', 204);
        }

        $page = $file->pages_done + 1;
        $rows = $file->row_count;
        $parts = $this->openParts($file, (int) ($state['part_bytes'] ?? 0));
        $done = false;
        $cut = false;

        try {
            while (true) {
                $total = $export->listTotal();

                if (isset($state['total']) && $total !== null && $total !== $state['total']) {
                    if (($state['restarts'] ?? 0) < self::RESTARTS) {
                        // ⚠️ তালিকা মাঝপথে বদলেছে — পাতা সরে গেছে, গোড়া থেকে
                        $this->save($file, 0, $export->lastPage(), 0, [
                            'page_name' => $state['page_name'] ?? 'page', 'restarts' => ($state['restarts'] ?? 0) + 1,
                        ]);
                        $this->outcome = 'more';

                        return new PlainResponse('', 204);
                    }
                    $state['moved'] = true;
                }
                $state['total'] = $total;

                foreach ($export->drain() as $row) {
                    if ($maxRows !== null && $rows >= $maxRows) {
                        $cut = true;
                        break;
                    }
                    fwrite($parts, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n");
                    $rows++;
                }

                $last = $export->lastPage();

                if ($cut || $page >= $last) {
                    $done = true;
                    break;
                }

                if ($page >= self::MAX_PAGES) {
                    $done = $cut = true;
                    break;
                }

                if (microtime(true) >= $this->deadline) {
                    break;
                }

                $request->query->set($export->pageName(), (string) ($page + 1));
                $export->nextPage();
                $again = $next($request);

                if ($again->getStatusCode() !== 200) {
                    $done = $cut = true;
                    break;
                }

                $again->getContent();
                $page++;
            }

            fflush($parts);
            $bytes = (int) ftell($parts);
        } finally {
            fclose($parts);
        }

        $state = array_merge($state, $export->frame(), ['part_bytes' => $bytes, 'cut' => $cut ? $rows : null, 'page_name' => $export->pageName()]);
        $this->save($file, $page, min($export->lastPage(), self::MAX_PAGES), $rows, $state);

        if ($done) {
            // ⓘ খাতায় এখানেই — অনুরোধ, মানুষ আর ছাঁকনি সব হাতে ([[ExportJournal]])
            app(ExportJournal::class)->wrote($rows, $cut ? $rows : null);
        }

        $this->outcome = $done ? 'gathered' : 'more';

        return new PlainResponse('', 204);
    }

    /** জমা সারি থেকে আসল ফাইল, তারপর বিজ্ঞপ্তি */
    private function finish(ExportFile $file, User $user): void
    {
        $disk = Storage::disk('local');
        $state = (array) $file->state;
        $path = self::DIR.'/'.$file->company_id.'/'.$file->public_id.'.'.$file->format;
        $disk->makeDirectory(dirname($path));

        app()->setLocale($user->locale ?? config('app.locale'));

        (new ListExport)->writeFile(
            $disk->path($path),
            (string) $file->format,
            $state,
            $this->rows($file),
            ($state['moved'] ?? false) ? (string) __('core.export.list_moved') : null,
        );

        $disk->delete($this->partsPath($file));

        $file->update([
            'status' => ExportFile::READY,
            'file_path' => $path,
            'bytes' => (int) $disk->size($path),
            'pages_done' => $file->pages_total,
            'state' => null,
            'finished_at' => now(),
            'expires_at' => now()->addDays(ExportFile::KEPT_DAYS),
        ]);

        $this->tell($file, $user, __('core.export.ready_title', ['list' => $file->title]),
            __('core.export.ready_body', ['rows' => number_format($file->row_count), 'days' => ExportFile::KEPT_DAYS]));
    }

    public function fail(ExportFile $file, string $reason): void
    {
        if (! in_array($file->status, ExportFile::OPEN, true)) {
            return;
        }

        Storage::disk('local')->delete($this->partsPath($file));
        $file->update(['status' => ExportFile::FAILED, 'reason' => $reason, 'state' => null, 'finished_at' => now()]);

        $user = User::query()->withoutGlobalScope('company')->find($file->user_id);

        if ($user !== null && $user->is_active) {
            CompanyContext::forCompany((int) $file->company_id, fn () => $this->tell($file, $user,
                __('core.export.failed_title', ['list' => $file->title]), __('core.export.reason.'.$reason)));
        }
    }

    /** পুরনো ফাইল আর সারি মোছা; এক দিনেও শেষ না হওয়াটা ব্যর্থ — ফেরে কয়টা মোছা হলো */
    public function prune(): int
    {
        ExportFile::acrossAllCompanies()->whereIn('status', ExportFile::OPEN)->where('updated_at', '<', now()->subDay())
            ->get()->each(fn (ExportFile $file) => $this->fail($file, 'broken'));

        $old = ExportFile::acrossAllCompanies()->whereNotIn('status', ExportFile::OPEN)
            ->where('finished_at', '<', now()->subDays(ExportFile::KEPT_DAYS))->get();

        foreach ($old as $file) {
            CompanyContext::forCompany((int) $file->company_id, function () use ($file): void {
                if ($file->file_path !== null) {
                    Storage::disk('local')->delete($file->file_path);
                }
                $file->delete();
            });
        }

        return $old->count();
    }

    private function tell(ExportFile $file, User $user, string $title, string $body): void
    {
        $this->notices->send($user, 'export.ready', $title, $body, route('me.exports'), evenToSelf: true,
            key: 'export:'.$file->getKey().':'.$file->status);
    }

    private function current(): ExportFile
    {
        return $this->file ?? throw new RuntimeException('No export file is being built.');
    }

    /** @param array<string, mixed> $state ⓘ কতদূর হলো — যন্ত্রের হিসাব, নিরীক্ষার ঘটনা নয় */
    private function save(ExportFile $file, int $page, int $pages, int $rows, array $state): void
    {
        $file->forceFill(['pages_done' => $page, 'pages_total' => $pages, 'row_count' => $rows, 'state' => $state])->saveQuietly();
    }

    private function partsPath(ExportFile $file): string
    {
        return self::DIR.'/parts/'.$file->public_id.'.jsonl';
    }

    /**
     * জমার ফাইল খোলা, আর শেষ লেখা জায়গার পরের সব ফেলা — আগের টুকরো মাঝপথে মরলে তার আধখানা সারি থেকে যায়।
     *
     * @return resource
     */
    private function openParts(ExportFile $file, int $keep)
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname($this->partsPath($file)));
        $handle = fopen($disk->path($this->partsPath($file)), 'c+b');

        if ($handle === false) {
            throw new RuntimeException('The export part file could not be opened.');
        }

        ftruncate($handle, $keep);
        fseek($handle, $keep);

        return $handle;
    }

    /** @return \Generator<int, list<string>> */
    private function rows(ExportFile $file): \Generator
    {
        $handle = fopen(Storage::disk('local')->path($this->partsPath($file)), 'rb');

        if ($handle === false) {
            throw new RuntimeException('The export part file could not be read.');
        }

        try {
            while (($line = fgets($handle)) !== false) {
                yield json_decode($line, true, 8, JSON_THROW_ON_ERROR);
            }
        } finally {
            fclose($handle);
        }
    }
}
