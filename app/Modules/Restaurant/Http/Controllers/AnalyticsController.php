<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\KitchenTicket;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট বিশ্লেষণ — রান্নাঘরের টিকিট থেকে (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই" শেষ করো)।
 * ⓘ চারটা প্রশ্নের উত্তর, যা রেস্টুরেন্টের মালিক রোজ চান: কত অর্ডার, রান্নাঘর কত দ্রুত (অর্ডার → তৈরি, তৈরি → পরিবেশন),
 *   কোন খাবার বেশি চলে, কোন ঘণ্টায় ভিড়। ⓘ টাকার বিশ্লেষণ (বিক্রি, খাদ্য-খরচ) আগের রিপোর্টে — এখানে কেবল রান্নাঘরের চোখ।
 */
class AnalyticsController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly SettingsService $settings) {}

    public static function middleware(): array
    {
        return [new Middleware('can:restaurant.report')];
    }

    public function index(Request $request): View
    {
        $days = (int) $request->query('days', $this->settings->get('restaurant.analytics.days', 30));
        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $from = CarbonImmutable::today()->subDays($days - 1);

        /** @var Collection<int, KitchenTicket> $tickets */
        $tickets = KitchenTicket::query()->where('placed_at', '>=', $from)
            ->get(['id', 'product_id', 'qty', 'state', 'placed_at', 'ready_at', 'served_at']);

        $minutes = fn (string $a, string $b) => $tickets->filter(fn ($t) => $t->{$a} !== null && $t->{$b} !== null)
            ->map(fn ($t) => max(0, $t->{$a}->diffInSeconds($t->{$b})) / 60);

        $cook = $minutes('placed_at', 'ready_at');
        $pass = $minutes('ready_at', 'served_at');

        $top = $tickets->groupBy('product_id')->map(fn (Collection $g) => \App\Core\Support\Money::sumOf($g, fn ($t) => (string) $t->qty))
            ->sort(fn (string $a, string $b) => bccomp($b, $a, 4))->take(10);
        $names = Product::query()->whereIn('id', $top->keys())->get()->mapWithKeys(fn (Product $p) => [$p->id => $p->name()]);

        $byDay = [];
        for ($d = $from; $d->lte(CarbonImmutable::today()); $d = $d->addDay()) {
            $byDay[$d->toDateString()] = 0;
        }
        foreach ($tickets as $t) {
            $key = $t->placed_at->toDateString();
            if (isset($byDay[$key])) {
                $byDay[$key]++;
            }
        }

        $byHour = array_fill(0, 24, 0);
        foreach ($tickets as $t) {
            $byHour[(int) $t->placed_at->format('G')]++;
        }

        return view('restaurant::analytics.index', [
            'menu' => $this->menu->forUser($request->user()),
            'days' => $days,
            'count' => $tickets->count(),
            'served' => $tickets->where('state', KitchenTicket::SERVED)->count(),
            'cookAvg' => $cook->isEmpty() ? null : round($cook->avg(), 1),
            'cookP90' => $this->p90($cook),
            'passAvg' => $pass->isEmpty() ? null : round($pass->avg(), 1),
            'top' => $top->map(fn ($qty, $id) => ['name' => $names[$id] ?? '#'.$id, 'qty' => $qty])->values(),
            'byDay' => $byDay,
            'byHour' => $byHour,
        ]);
    }

    /** ৯০% অর্ডার এর মধ্যে তৈরি হয় — গড় একটা ধীর দিন লুকায়, এটা লুকায় না */
    private function p90(Collection $values): ?float
    {
        if ($values->isEmpty()) {
            return null;
        }
        $sorted = $values->sort()->values();

        return round($sorted[(int) floor(0.9 * ($sorted->count() - 1))], 1);
    }
}
