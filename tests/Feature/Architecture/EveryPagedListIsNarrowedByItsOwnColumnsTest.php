<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\EveryCreate;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * ⭐ মালিক, ৩১ ডিসেম্বর ২০২৬: *"ইন্টারন্যাশনাল স্ট্যান্ডার্ড অনুযায়ী আমার তালিকাতে কি ফিল্টার করা যায় এগুলো দেখে প্রত্যেকটা
 *   তালিকার ফিল্টারগুলো এইভাবে সাজাও"*।
 *
 * ⓘ প্রতিটা পাতায়-ভাগ তালিকা সত্যিই খুলে দেখা: কোন মডেল পাতা হলো (`paginate()`-এর নিজের কোয়েরি), তার টেবিলে কোন কলাম আছে, আর
 *   প্যানেলে তার ঘর আছে কি না — তারিখ আর কে করেছেন। ⛔ কোড পড়ে আন্দাজ নয়। ⓘ সাধারণ ঘর এক লাইনে বসে ([[\App\Core\ListFilter\Standard]])।
 */
final class EveryPagedListIsNarrowedByItsOwnColumnsTest extends TestCase
{
    use RefreshDatabase;

    /** ⓘ প্যানেলের যে ঘরগুলো সময় ধরে ছাঁকে — পাতার নিজের নাম */
    private const WHEN = ['date', 'day', 'month', 'year', 'from', 'period', 'week', 'as_of', 'created', 'added', 'when', 'days', 'on', 'due', 'ending', 'day_from'];

    /** ⓘ খোলা আছে এমন সব মডিউলের সুইচ */
    private const SWITCHES = ['restaurant.enabled', 'service.enabled', 'beauty.enabled', 'commerce.enabled', 'production.enabled', 'pos.enabled', 'sales.screen_pos'];

    public function test_every_paged_list_offers_a_date_filter_and_no_panel_is_empty(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $company->forceFill(['business_kinds' => ['full']])->save();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        foreach (self::SWITCHES as $key) {
            app(SettingsService::class)->set($key, true);
        }
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $paged = null;
        DB::listen(function () use (&$paged): void {
            foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 40) as $frame) {
                if (($frame['function'] ?? '') === 'paginate' && isset($frame['object'])) {
                    $query = $frame['object'] instanceof Relation ? $frame['object']->getQuery() : $frame['object'];
                    $paged = $query instanceof Builder && ($query->getQuery()->groups ?? []) === [] ? $query->getModel()->getTable() : $paged;

                    return;
                }
            }
        });

        $creates = EveryCreate::pages();
        $noCreate = [];
        $dated = [];
        $empty = [];
        $undated = [];
        $broken = [];
        $seen = 0;

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if ($name === '' || ! in_array('GET', $route->methods(), true) || $route->parameterNames() !== [] || str_starts_with($route->uri(), 'api')
                || preg_match('/logout|export|download|pdf|\.csv|print|callback|webhook|sso|oauth|saml|\.stream|mfa|two|sanctum|storage|\.create$|\.reports?\./i', $name.' '.$route->uri()) === 1
                || $name === 'health') { // ⓘ যন্ত্রের খবর — পরীক্ষার যন্ত্রে সারি থেমে থাকলে ৫০৩-ই তার ঠিক উত্তর
                continue;
            }
            $paged = null;
            $response = $this->get(route($name));
            if ($response->baseResponse instanceof StreamedResponse) {
                continue;
            }
            if ($response->getStatusCode() >= 500) {
                $broken[] = $name;

                continue;
            }
            $html = (string) $response->getContent();
            // ⭐ "প্লাস বাটন ক্রিয়েটগুলো প্লাস বাটনে" (৩০–৩১ ডিসেম্বর ২০২৬) — তালিকার নিজের মাথায়ও "＋ নতুন"
            $create = preg_replace('/\.index$/', '.create', $name);
            if ($create !== $name && isset($creates[$create]) && $response->isOk() && ! str_contains($html, 'href="'.e(route($create)))) {
                $noCreate[] = $name;
            }
            if ($paged === null || ! str_contains($html, 'data-filter-layout')) {
                continue;
            }
            $seen++;
            preg_match_all('/data-filter-section="([^"]+)"/', $html, $found);
            $keys = array_values(array_unique($found[1]));
            if ($keys === []) {
                $empty[] = $name;
            }
            $dated[$paged] ??= Schema::hasColumn($paged, 'created_at');
            if ($dated[$paged] && array_intersect($keys, self::WHEN) === [] && ! isset(self::NOT_BY_DATE[$name])) {
                $undated[] = $name.' ['.implode(',', $keys).'] '.$paged;
            }
        }

        $this->assertGreaterThan(200, $seen, '⛔ তালিকাই প্রায় পাওয়া যায়নি — খোঁজটা অন্ধ।');
        $this->assertSame([], $broken, '⛔ এই পাতাগুলো খোলে না।');
        $this->assertSame([], $noCreate, '⛔ তৈরির পাতা আছে, অথচ তালিকার মাথায় "＋ নতুন" নেই।');
        $this->assertSame([], $empty, '⛔ এই তালিকার ছাঁকনির প্যানেল ফাঁকা।');
        $this->assertSame([], $undated, '⛔ টেবিলে তারিখ আছে, অথচ তালিকা তারিখে ছাঁকা যায় না — ->tap(Standard::on(dates: …))।');
    }

    /**
     * তারিখে ছাঁকার কথা নয় — সারি কাগজ নয়, হিসাব বা অবস্থা।
     *
     * @var array<string, string>
     */
    private const NOT_BY_DATE = [
    ];
}
