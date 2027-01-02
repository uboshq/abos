<?php

declare(strict_types=1);

namespace Tests\Feature\ListAudit;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/** Measuring only: prints one LISTAUDIT line for each page that draws a table or a filter bar. */
abstract class ListAuditWalk extends TestCase
{
    use RefreshDatabase;

    abstract protected function shard(): int;

    /** @return list<array{0: string, 1: string}> demo business kind and its company code */
    abstract protected function kinds(): array;

    /** @var array<string, bool> */
    private array $filled = [];

    public function test_measure_with_demo_data(): void
    {
        $this->seed(DemoSeeder::class);
        config(['abos.demo_site' => true]);
        foreach ($this->kinds() as [$kind, $code]) {
            try {
                $exit = \Illuminate\Support\Facades\Artisan::call('demo:business', ['kind' => $kind, '--demo' => true]);
            } catch (\Throwable $e) {
                $exit = mb_substr($e->getMessage(), 0, 300);
            }
            fwrite(STDOUT, "\nDEMOFILL {$kind} {$exit}\n");
            $company = Company::query()->where('code', $code)->first();
            if ($company === null) {
                continue;
            }
            $company->forceFill(['business_kinds' => ['full']])->save();
            CompanyContext::set($company->id, $company->defaultBranch()?->id);
            foreach (['restaurant.enabled', 'service.enabled', 'beauty.enabled', 'commerce.enabled', 'production.enabled', 'pos.enabled', 'sales.screen_pos'] as $key) {
                app(SettingsService::class)->set($key, true);
            }
            $ids = \Illuminate\Support\Facades\DB::table('company_user')->where('company_id', $company->id)->orderBy('id')->pluck('user_id');
            $user = User::query()->whereKey($ids)->get()->first(fn (User $u): bool => $u->hasRole(\App\Core\Services\PermissionSyncer::SUPER_ADMIN_ROLE)) ?? User::query()->whereKey($ids)->firstOrFail();
            $user->forceFill(['current_company_id' => $company->id])->save();
            $this->actingAs($user);
            $this->walk($kind);
        }
        $this->assertNotSame([], $this->filled);
    }

    public function test_measure(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $company->forceFill(['business_kinds' => ['full']])->save();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        foreach (['restaurant.enabled', 'service.enabled', 'beauty.enabled', 'commerce.enabled', 'production.enabled', 'pos.enabled', 'sales.screen_pos'] as $key) {
            app(SettingsService::class)->set($key, true);
        }
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->assertGreaterThan(50, $this->walk(''));
    }

    private function walk(string $kind): int
    {
        $seen = 0;
        $i = 0;

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if ($name === '' || ! in_array('GET', $route->methods(), true) || $route->parameterNames() !== [] || str_starts_with($route->uri(), 'api')
                || preg_match('/logout|export|download|pdf|\.csv|print|callback|webhook|sso|oauth|saml|\.stream|sanctum|storage|^health/i', $name.' '.$route->uri()) === 1) {
                continue;
            }
            if (($kind === '' && $i++ % 3 !== $this->shard()) || isset($this->filled[$name])) {
                continue;
            }
            $response = $this->get(route($name));
            if ($response->baseResponse instanceof StreamedResponse || ! $response->isOk()) {
                if ($response->getStatusCode() >= 500) {
                    fwrite(STDOUT, "\nLISTAUDIT ".json_encode(['r' => $name, 'broken' => $response->getStatusCode()])."\n");
                }

                continue;
            }
            $original = $response->baseResponse->original ?? null;
            $view = $original instanceof View ? $original->name() : '';
            $html = (string) $response->getContent();
            $plain = preg_replace('/<(script|style|template)\b.*?<\/\1>/su', ' ', $html);
            if (preg_match_all('/.{0,60}(?:শীঘ্রই|শীঘ্র|আসছে|coming soon|Coming soon|পরের ধাপ|not built|এখনো তৈরি হয়নি|এখনো বাকি).{0,60}/u', strip_tags((string) $plain), $soon) > 0) {
                fwrite(STDOUT, "\nSOONAUDIT ".json_encode(['r' => $name, 'n' => count($soon[0]), 'text' => array_slice(array_map('trim', $soon[0]), 0, 40)], JSON_UNESCAPED_UNICODE)."\n");
            }
            if (! str_contains($html, '<table') && ! str_contains($html, 'data-filter-layout')) {
                continue;
            }
            $x = $this->dom($html);
            $seen++;
            $rows = $x->query('(//table)[1]/tbody/tr')->length;
            if ($kind !== '') {
                if ($rows === 0) {
                    continue;
                }
                if ($rows >= 4) {
                    $this->filled[$name] = true;
                }
            }
            $sorts = [];
            foreach ($x->query('//select[@name="sort"]/option') as $o) {
                $sorts[] = $o instanceof DOMElement ? $o->getAttribute('value') : '';
            }
            $orders = [];
            foreach (array_slice($sorts, 0, 0) as $s) {
                if ($s === '') {
                    continue;
                }
                $r = $this->get(route($name, ['sort' => $s]));
                $orders[$s] = $r->isOk() ? $this->order($this->dom((string) $r->getContent())) : 'HTTP'.$r->getStatusCode();
            }
            $heads = [];
            foreach ($x->query('(//main//table | //table)[1]//thead//th') as $th) {
                $heads[] = trim((string) preg_replace('/\s+/u', ' ', $th->textContent));
            }
            $sections = [];
            foreach ($x->query('//*[@data-filter-section]') as $s) {
                $sections[] = $s instanceof DOMElement ? $s->getAttribute('data-filter-section') : '';
            }
            fwrite(STDOUT, "\nLISTAUDIT ".json_encode([
                'r' => $name, 'title' => trim((string) $x->query('//title')->item(0)?->textContent), 'h1' => trim((string) preg_replace('/\s+/u', ' ', (string) $x->query('//h1')->item(0)?->textContent)), 'k' => $kind, 'v' => $view, 'bar' => str_contains($html, 'data-filter-layout'), 'sec' => array_values(array_unique($sections)),
                'sort' => $sorts, 'orders' => $orders, 'heads' => $heads, 'tables' => $x->query('//table')->length,
                'rows' => $x->query('(//table)[1]/tbody/tr')->length, 'menu' => $x->query('//*[@data-row-menu]')->length > 0,
                'rowbtn' => $x->query('//table/tbody/tr//button | //table/tbody/tr//form')->length, 'rowlink' => $x->query('//table/tbody/tr//a')->length,
                'pager' => str_contains($html, 'name="per_page"') || str_contains($html, 'rel="next"'), 'search' => $x->query('//input[@name="q"]')->length > 0,
            ], JSON_UNESCAPED_UNICODE)."\n");
        }

        return $seen;
    }

    private function dom(string $html): DOMXPath
    {
        $d = new DOMDocument;
        @$d->loadHTML('<?xml encoding="utf-8">'.$html);

        return new DOMXPath($d);
    }

    private function order(DOMXPath $x): string
    {
        $t = '';
        foreach ($x->query('(//table)[1]/tbody/tr') as $tr) {
            $t .= mb_substr(trim((string) preg_replace('/\s+/u', ' ', $tr->textContent)), 0, 60).'|';
        }

        return substr(md5($t), 0, 6);
    }
}
