<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Core\Module\ModuleRegistry;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Models\User;
use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\Route;

/**
 * ⭐ "+"-এর পুরো তালিকা — প্রতিটা মডিউলের প্রতিটা তৈরির পাতা (মালিক, ৩১ ডিসেম্বর ২০২৬: "এগুলো সবগুলো 100% শেষ করো")।
 *
 * ⛔ আগে "+"-এ ছিল কেবল [[config/create_menu.php]]-এর বাছাই করা সারি: ১৭৩টা তৈরির পাতার ২৮টা। বাছাইটা উপরে আগের মতোই থাকে
 *   ([[CreateMenu]]); এটা তার নিচে বাকি সব, যে মডিউলে মানুষটা আছেন সেটা আগে।
 * ⓘ হাতে লেখা তালিকা নয়: নিবন্ধিত রুট থেকে পড়া, তাই নতুন মডিউলের তৈরির পাতা নিজেই আসে। নাম তার তালিকার মেনু-সারির, তালিকা
 *   মেনুতে না থাকলে `create_menu.labels`। ⓘ ইচ্ছা করে বন্ধ দরজা `create_menu.closed`-এ, কারণসহ।
 * ⛔ দরজার সব চাবি আর পর্দার সুইচ এখানেই মাপা — যা চাপলে ৪০৩ বা ৪০৪, তার সারি নেই।
 */
final class EveryCreate
{
    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly RefuseSwitchedOffScreens $switches,
    ) {}

    /**
     * @param  list<string>  $except  যে ঠিকানাগুলো উপরের বাছাই করা সারিতেই আছে
     * @return list<array{code: string, label: string, rows: list<array{label: string, url: string}>}>
     */
    public function forUser(User $user, string $here = '', array $except = []): array
    {
        $modules = [];

        foreach (self::pages() as $name => $route) {
            $code = strstr($name, '.', true) ?: $name;
            $module = $this->registry->get($code);
            $entries = $this->entries($name);

            if ($module === null || $entries === [] || ! $this->opensFor($user, $route) || $this->switches->refuses($name)) {
                continue;
            }

            foreach ($entries as [$label, $params]) {
                $url = route($name, $params);
                if (in_array($url, $except, true)) {
                    continue;
                }

                $modules[$code] ??= ['code' => $code, 'label' => $module->label(), 'rows' => []];
                $modules[$code]['rows'][] = ['label' => (string) __($label), 'url' => $url];
            }
        }

        $order = array_flip(array_map(fn ($m): string => $m->code, array_values($this->registry->all())));
        uasort($modules, fn (array $a, array $b): int => [$b['code'] === $here, $order[$a['code']] ?? 999] <=> [$a['code'] === $here, $order[$b['code']] ?? 999]);

        return array_values($modules);
    }

    /**
     * প্রতিটা তৈরির পাতা যার ঠিকানায় আর কিছু লাগে না, বন্ধ দরজাগুলো বাদে।
     *
     * @return array<string, RouteObject>
     */
    public static function pages(): array
    {
        $closed = (array) config('create_menu.closed', []);
        $out = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = (string) $route->getName();

            if (str_ends_with($name, '.create') && in_array('GET', $route->methods(), true) && $route->parameterNames() === []
                && ! str_starts_with($route->uri(), 'api') && ! isset($closed[$name])) {
                $out[$name] = $route;
            }
        }

        return $out;
    }

    /**
     * পাতার সারিগুলো — সাধারণত একটা; এক পাতার কয়েকটা রূপ (পাঁচ ভাউচার, চার এন্ট্রি) থাকলে বাছাই করা সারির মতোই প্রতিটা আলাদা।
     *
     * @return list<array{0: string, 1: array<string, mixed>}> অনুবাদের চাবি আর ঠিকানার অংশ
     */
    public function entries(string $name): array
    {
        $chosen = array_values(array_filter((array) config('create_menu.rows', []), fn (array $row): bool => $row['route'] === $name));

        if ($chosen !== []) {
            return array_map(fn (array $row): array => [(string) $row['label'], (array) ($row['params'] ?? [])], $chosen);
        }

        $label = $this->label($name);

        return $label === null ? [] : [[$label, []]];
    }

    /** অনুবাদের চাবি — নিজের ঘোষিত নাম, নইলে তালিকার মেনু-সারির; দুটোর কোনোটাই না থাকলে `null` */
    private function label(string $name): ?string
    {
        $own = config('create_menu.labels', [])[$name] ?? null;
        if (is_string($own)) {
            return $own;
        }

        $base = substr($name, 0, -strlen('.create'));

        foreach ([$base.'.index', $base] as $list) {
            foreach ($this->registry->all() as $module) {
                foreach ($module->menu as $rows) {
                    foreach ($rows as $row) {
                        if (data_get($row, 'route') === $list) {
                            return (string) $row['label'];
                        }
                    }
                }
            }
        }

        return null;
    }

    /** ⛔ রুটের **সব** `can:` — অনুমতির নাম বা শ্রেণি-ধরা পলিসি; কোনো চাবি না থাকলে, বা অচেনা রূপে, বন্ধ */
    private function opensFor(User $user, RouteObject $route): bool
    {
        $asked = false;

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'can:')) {
                continue;
            }

            $asked = true;
            [$ability, $subject] = explode(',', substr($middleware, 4), 2) + [1 => null];

            if ($subject === null ? ! $user->can($ability) : (! class_exists($subject) || ! $user->can($ability, $subject))) {
                return false;
            }
        }

        return $asked;
    }
}
