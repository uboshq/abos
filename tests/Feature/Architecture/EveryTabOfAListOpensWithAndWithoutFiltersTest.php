<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * ⛔ তালিকার প্রথম ট্যাব খুললেই তালিকা ঠিক নয় — দ্বিতীয় ট্যাবের সারি অন্য টেবিলের হতে পারে।
 *
 * ⓘ ৩১ ডিসেম্বর ২০২৬: প্রণোদনার "হিসাব" ট্যাব ছাঁকনির ভুল কলামে ৫০০ দিত, অথচ "সব পাতা খোলে" পরীক্ষা সবুজ ছিল — ওটা কেবল প্রথম
 *   ট্যাব খুলত। এখানে প্রতিটা তালিকার নিজের পাতার ট্যাব-লিংকগুলো (একই ঠিকানা, এক চাবি) খোলা হয়, ছাঁকনি ছাড়া আর ছাঁকনিসহ।
 */
final class EveryTabOfAListOpensWithAndWithoutFiltersTest extends TestCase
{
    use RefreshDatabase;

    private const FILTERS = ['from' => '2026-01-01', 'to' => '2026-12-31', 'is_on' => 'yes', 'entered_by' => '1', 'q' => 'a', 'money_min' => '1', 'money_max' => '5,000', 'sort' => 'std_newest'];

    /** ⓘ ট্যাব নয় — সাজানো, পাতা, ভাষা, নামানো */
    private const NOT_A_TAB = '/^(sort|page|per_page|from|to|q|locale|lang|export|format|print|_.*)$/';

    public function test_no_tab_of_any_list_breaks(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $company->forceFill(['business_kinds' => ['full']])->save();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        foreach (['restaurant.enabled', 'service.enabled', 'beauty.enabled', 'commerce.enabled', 'production.enabled', 'pos.enabled', 'sales.screen_pos'] as $key) {
            app(SettingsService::class)->set($key, true);
        }
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $broken = [];
        $opened = 0;

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if ($name === '' || ! in_array('GET', $route->methods(), true) || $route->parameterNames() !== [] || str_starts_with($route->uri(), 'api')
                || preg_match('/logout|export|download|pdf|\.csv|print|callback|webhook|sso|oauth|saml|\.stream|sanctum|storage|^health/i', $name.' '.$route->uri()) === 1) {
                continue;
            }
            $response = $this->get(route($name));
            if ($response->baseResponse instanceof StreamedResponse || ! $response->isOk()) {
                continue;
            }
            $html = (string) $response->getContent();
            if (! str_contains($html, 'data-filter-layout')) {
                continue;
            }

            // ⓘ প্রথমটা ট্যাব ছাড়া পাতা — তাতেও ছাঁকনি, খোঁজা আর সাজানো বসে
            foreach ([[], ...$this->tabs($html, route($name))] as $tab) {
                foreach ([$tab, $tab + self::FILTERS, $tab + ['sort' => 'std_high']] as $query) {
                    $status = $this->get(route($name, $query))->getStatusCode();
                    $opened++;
                    if ($status >= 500) {
                        $broken[] = $name.' ?'.http_build_query($query).' → '.$status;
                    }
                }
            }
        }

        $this->assertGreaterThan(150, $opened, '⛔ ট্যাবই প্রায় পাওয়া যায়নি — খোঁজটা অন্ধ।');
        $this->assertSame([], $broken, '⛔ এই ট্যাবগুলো খোলে না।');
    }

    /**
     * পাতার নিজের ঠিকানায় ফেরা লিংক, যার ঠিক একটা চাবি বদলায়।
     *
     * @return list<array<string, string>>
     */
    private function tabs(string $html, string $here): array
    {
        $path = parse_url($here, PHP_URL_PATH);
        preg_match_all('/href="([^"#]*\?[^"#]*)"/', $html, $links);
        $tabs = [];

        foreach (array_unique($links[1]) as $link) {
            $link = html_entity_decode($link, ENT_QUOTES);
            parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
            $key = (string) array_key_first($query);

            if (parse_url($link, PHP_URL_PATH) === $path && count($query) === 1 && is_string($query[$key]) && $query[$key] !== '' && preg_match(self::NOT_A_TAB, $key) !== 1) {
                $tabs[$key.'='.$query[$key]] = [$key => $query[$key]];
            }
        }

        // ⓘ চাবি প্রতি বড়জোর আটটা — মাস বা শাখার লম্বা সারি একই কোয়েরি
        return array_values(collect($tabs)->groupBy(fn (array $t) => (string) array_key_first($t))->flatMap(fn ($g) => $g->take(8))->all());
    }
}
