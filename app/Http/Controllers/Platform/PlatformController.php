<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * ⓘ প্ল্যাটফর্মের প্রতিটা পাতার ভিত্তি — দরজার প্রশ্ন একটাই জায়গায় ([[\App\Core\Platform\PlatformRole::ABILITIES]])।
 */
abstract class PlatformController extends Controller
{
    protected function authorizePlatform(string $ability): void
    {
        $this->authorize('platform.'.$ability);
    }

    /** @param  array<string, mixed>  $data */
    protected function page(string $view, array $data = []): View
    {
        return view('platform.'.$view, $data + ['menu' => app(MenuBuilder::class)->forUser(request()->user())]);
    }

    /**
     * ⭐ সব তালিকার একই এক-লাইনের বার — খোঁজা, ছাঁকনি (প্যানেলে, সংখ্যা সহ), সাজানো, প্রিন্ট, Excel (১৬ ডিসেম্বর ২০২৬;
     *   মালিক: "ফিল্টার বার … এক লাইনে … সবগুলোতে")। ⓘ `$base` খোঁজা পর্যন্ত — ছাঁকনি এখানে বসে, সংখ্যা গোনে [[Panel]]।
     *
     * @param  \Closure(): \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $base
     * @param  list<\App\Core\ListFilter\Facet|null>  $facets
     * @param  array<string, array{0: string, 1: string}>  $sorts  প্রথমটা ডিফল্ট
     * @return array{0: \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>, 1: array<string, mixed>}
     */
    protected function listBar(\Illuminate\Http\Request $request, \Closure $base, array $facets, array $sorts): array
    {
        $set = \App\Core\ListFilter\Columns::set($facets);
        $query = $base();
        $set->apply($query, $request);
        \App\Core\ListFilter\ListSort::apply($query, $request, $sorts);

        return [$query, \App\Core\ListFilter\Panel::of($set, $base, $request)];
    }

    /**
     * ⓘ যে ছাঁকনি এক কলামের সমান নয় (যেমন "মেয়াদোত্তীর্ণ" বিল) — মান => [নাম, প্রশ্ন]।
     *
     * @param  array<string, array{0: string, 1: \Closure}>  $options
     */
    protected function choice(string $key, string $label, array $options, string $tone = 'violet'): ?\App\Core\ListFilter\ChoiceFacet
    {
        if ($options === []) {
            return null;
        }

        $choices = [];
        foreach ($options as $value => [$name, $apply]) {
            $choices[(string) $value] = ['label' => $name, 'apply' => $apply];
        }

        return (new \App\Core\ListFilter\ChoiceFacet($key, $label, $choices))->look($tone, '●');
    }

    /** ⓘ খোঁজার ঘর — `?q=`; কয়েকটা কলামে LIKE */
    protected static function term(\Illuminate\Http\Request $request): ?string
    {
        $q = $request->query('q');

        return is_string($q) && trim($q) !== '' ? trim($q) : null;
    }
}
