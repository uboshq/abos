<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Restaurant\Models\KitchenTicket;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Services\KitchenTicketService;
use App\Modules\Restaurant\Services\RecipeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * এখন আর কী কী বানানো যাবে — রান্নাঘরের বোর্ড।
 *
 * ── কেন এই পর্দাটা, ২৯ আগস্ট ২০২৬ ────────────────────────────────────
 * রেস্টুরেন্টের কাজের ক্রম ঠিক করা আছে: রেসিপি → **রিয়েল-টাইম** → POS
 * → কিচেন ডিসপ্লে। রেসিপি হয়ে গেছে; এটা দ্বিতীয় ধাপ।
 *
 * গুদামে কত কেজি চাল আছে সেটা কাউন্টারের প্রশ্ন নয়। কাউন্টারের একটাই
 * প্রশ্ন: **আর কয় প্লেট বেচা যাবে**। ওটা না জানলে অর্ডার নেওয়া হয়,
 * টাকা নেওয়া হয়, তারপর রান্নাঘর বলে "শেষ" — আর সামনে দাঁড়ানো মানুষকে
 * টাকা ফেরত দিতে হয়।
 *
 * ── কেন পোলিং, ওয়েবসকেট নয় ──────────────────────────────────────────
 * "রিয়েল-টাইম" শুনলেই ওয়েবসকেট মনে আসে, আর ওটা এখানে ভুল উত্তর হত:
 * একটা নতুন সার্ভার, একটা নতুন পোর্ট, নতুন করে ব্যর্থ হওয়ার একটা
 * জায়গা — একটা ডিপোর জন্য, যেখানে সংখ্যাটা মিনিটে কয়েকবার বদলায়।
 *
 * বিশ সেকেন্ডের পোলিং কাউন্টারের জন্য যথেষ্ট রিয়েল-টাইম, আর ইন্টারনেট
 * এক মিনিট গেলে পাতাটা নিজে থেকেই আবার ধরে নেয়। যেদিন সত্যিই সাব-সেকেন্ড
 * লাগবে, সেদিন এই একই হিসাবটার উপর ওয়েবসকেট বসানো যাবে — হিসাবটা
 * [[RecipeService::portionsPossible()]]-এ, পর্দায় নয়।
 */
class KitchenBoardController extends Controller implements HasMiddleware
{
    /**
     * বোর্ডটা রেসিপির অনুমতিতেই চলে — নিজের কোনো অনুমতি নেই।
     *
     * ── কেন নতুন একটা অনুমতি বানানো হয়নি ────────────────────────────
     * এই পর্দা নতুন কোনো তথ্য দেখায় না: রেসিপি আর স্টক, দুইটাই যিনি
     * দেখতে পারেন তাঁর জন্য এটা কেবল ওই দুইটার যোগফল। আলাদা অনুমতি
     * রাখলে কাউকে "বোর্ড দেখার" অনুমতি দিয়ে রেসিপি লুকানো যেত — আর
     * তাতে কিছুই লুকাত না, কারণ বোর্ডেই সব লেখা।
     *
     * @return list<Middleware>
     */
    public static function middleware(): array
    {
        return [
            /*
             * চাবিটা রেস্তোরাঁর নিজের, মজুদের নয়।
             *
             * ── কী ভাঙা ছিল ─────────────────────────────────────────
             * এই কন্ট্রোলারটা মজুদ থেকে রেস্তোরাঁয় আনা হয়েছে, আর `can:`
             * অপরিবর্তিত রয়ে গিয়েছিল। মেনু ও ড্যাশবোর্ডের টালি চাইত
             * `restaurant.kitchen.view`, রুট চাইত `inventory.recipe.view` —
             * তাই যাঁর মেনুর চাবি আছে অথচ রুটেরটা নেই, তিনি **সারিটা
             * দেখতেন আর ক্লিক করলে ৪০৩ পেতেন**, রোজ।
             *
             * ── কেন মেনু নয়, রুট বদলানো হলো ─────────────────────────
             * প্রথমে মেনুর চাবিটা রুটের সাথে মেলানোর চেষ্টা হয়েছিল
             * (কম ক্ষতির পথ ভেবে)। ⚠️ কিন্তু বুট-টাইম যাচাইকারী সেটা
             * প্রত্যাখ্যান করে: **একটা মডিউলের মেনু কেবল সেই মডিউলের
             * ঘোষিত অনুমতির নাম দিতে পারে**, নাহলে সারিটা কেউ কোনোদিন
             * দেখত না। অর্থাৎ ওই পথটা খোলাই ছিল না।
             *
             * ── আর কারও প্রবেশাধিকার যায়নি, মেপে দেখা ───────────────
             * `inventory.recipe.view` ও `restaurant.kitchen.view` — দুইটাই
             * আজ **একই রোলের** (`owner`)। তাই বদলটায় কেউ কিছু হারাচ্ছেন
             * না, আর রেস্তোরাঁ-মাত্র কোম্পানিকে আর মজুদের চাবি দিতে
             * হচ্ছে না।
             */
            new Middleware('can:restaurant.kitchen.view'),
            // Seeing the board is not moving a ticket: the step button asks the kitchen's own key (the Kitchen role
            // template holds both; restaurant.kitchen.manage had been declared and checked nowhere).
            new Middleware('can:restaurant.kitchen.manage', only: ['advance']),
        ];
    }

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly RecipeService $recipes,
        private readonly KitchenTicketService $tickets,
    ) {}

    /**
     * ⛔ পাতা ভাগ নেই, ইচ্ছাকৃত — এটা রান্নাঘরের বোর্ড, তালিকা নয়।
     *
     * বোর্ডটা দেয়ালে ঝোলে আর নিজে থেকে নতুন হয়; যিনি রাঁধছেন তাঁর হাত
     * ময়দায়, তিনি "পরের পাতা" চাপবেন না। দ্বিতীয় পাতায় চলে যাওয়া
     * একটা অর্ডার মানে **সেটা কেউ রাঁধবে না** — আর গ্রাহক টেবিলে বসে
     * থাকবেন।
     *
     * তালিকাটা নিজে থেকেই ছোট থাকে: রান্না হয়ে গেলে পদটা বোর্ড থেকে
     * নেমে যায়। লম্বা হলে সেটা জমে থাকা নয়, রান্নাঘর পিছিয়ে পড়ার সংকেত —
     * আর ঠিক তখনই পুরোটা একসাথে দেখা সবচেয়ে জরুরি।
     *
     * কারণটা `EveryListScreenPaginatesTest`-এর ছাড়ের তালিকাতেও আছে।
     */
    public function index(Request $request): View
    {
        return view('restaurant::kitchen.index', [
            'menu' => $this->menu->forUser($request->user()),
            'warehouses' => Warehouse::query()->orderBy('name_en')->get(),
            'warehouse' => $this->warehouse($request),
            'dishes' => $this->dishes($request),
        ]);
    }

    /**
     * একই হিসাব, JSON-এ — পাতাটা এটাই বারবার ডাকে।
     *
     * ── কেন আলাদা একটা ঠিকানা, আর কেন API নয় ────────────────────────
     * এটা একই পর্দার একই প্রশ্ন, কেবল আবার জিজ্ঞেস করা। তাই একই
     * সেশন, একই অনুমতি — টোকেন বা `/api/v1` লাগে না। একটা পাতা
     * নিজের সংখ্যাটা আবার আনার জন্য bearer টোকেন বানানো মানে XSS-এর
     * সামনে একটা সত্যিকারের টোকেন রেখে দেওয়া, কোনো লাভ ছাড়াই।
     */
    public function refresh(Request $request): JsonResponse
    {
        return response()->json([
            'at' => now()->format('H:i:s'),
            'dishes' => array_map(
                static fn (array $d): array => [
                    'id' => $d['recipe']->id,
                    'portions' => (int) $d['portions'],
                    'limiting' => $d['limiting']?->name(),
                ],
                $this->dishes($request),
            ),
        ]);
    }

    /**
     * রান্নাঘরের পর্দা — যে অর্ডারগুলো এখনো দেওয়া হয়নি।
     *
     * ── কেন পুরনোটা আগে ─────────────────────────────────────────────
     * যেটা সবচেয়ে বেশিক্ষণ বসে আছে, সেই খদ্দের সবচেয়ে বেশি অপেক্ষা
     * করছেন। ব্যস্ত সময়ে পর্দায় ত্রিশটা কার্ড, আর নতুনটা আগে দেখালে
     * পুরনোটা নিচে নেমে গিয়ে ভুলেই যাওয়া হত।
     */
    public function tickets(Request $request): View
    {
        return view('restaurant::kitchen.tickets', [
            'menu' => $this->menu->forUser($request->user()),
            'tickets' => $this->openTickets(),
        ]);
    }

    /**
     * একই তালিকা JSON-এ — পর্দাটা প্রতি দশ সেকেন্ডে এটাই ডাকে।
     *
     * বোর্ডের চেয়ে ঘন ঘন, কারণ প্রশ্নটা আলাদা: "আর কয় প্লেট হবে"
     * মিনিটে বদলায়, "নতুন অর্ডার এসেছে কি না" সেকেন্ডে।
     */
    public function ticketFeed(): JsonResponse
    {
        return response()->json([
            'at' => now()->format('H:i:s'),
            'tickets' => $this->openTickets()->map(fn (KitchenTicket $t) => [
                'id' => $t->id,
                'no' => $t->document_no,
                'dish' => $t->product?->name(),
                /*
                 * পরিমাণটা লেখা হিসেবে যায়, সংখ্যা হিসেবে নয়।
                 *
                 * `(float)` লেখা ছিল, আর [[MoneyIsNeverAFloatTest]] ধরল।
                 * প্লেটের সংখ্যা টাকা নয় ঠিকই, কিন্তু নিয়মটা ঘর ধরে
                 * চলে না — চললে পরের জনকে প্রতিবার ভাবতে হত "এটা কি
                 * টাকা", আর একদিন ভুল হত।
                 *
                 * পর্দার JS এটা দিয়ে কোনো হিসাব করে না, কেবল দেখায়।
                 */
                'qty' => rtrim(rtrim((string) $t->qty, '0'), '.'),
                'state' => $t->state,
                'waiting' => $t->waitingMinutes(),
                'note' => $t->note,
            ])->values(),
        ]);
    }

    /**
     * টিকিটটা পরের ধাপে।
     *
     * ── কেন POST, আর কেন গন্তব্যটা অনুরোধে আসে ──────────────────────
     * চারটা অবস্থার জন্য চারটা ঠিকানা বানালে রুটের তালিকা ফুলত, আর
     * ধাপের নিয়মটা রুটে ছড়িয়ে যেত। নিয়মটা এক জায়গায় থাকে
     * ([[KitchenTicketService::advance()]]), আর ওটাই লাফ দেওয়া আটকায়।
     */
    public function advance(Request $request, KitchenTicket $ticket): RedirectResponse
    {
        $to = PhoneInput::posted($request, 'to');

        abort_unless(in_array($to, KitchenTicket::STATES, true), 422);

        // A skipped or backward step is the cook's mistake, not a crash: the rule stays in the service,
        // the page gets the reason back (a JSON caller gets 422), and the ticket stays where it was.
        try {
            $this->tickets->advance($ticket, $to);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['ticket' => $e->getMessage()]);
        }

        return back();
    }

    /** @return Collection<int, KitchenTicket> */
    private function openTickets()
    {
        return KitchenTicket::query()
            ->with('product')
            ->open()
            ->orderBy('placed_at')
            ->get();
    }

    private function warehouse(Request $request): ?Warehouse
    {
        $id = (int) $request->query('warehouse');

        return $id > 0
            ? Warehouse::query()->find($id)
            : Warehouse::query()->where('is_default', true)->first();
    }

    /**
     * প্রতিটা সচল রেসিপির জন্য: কয় প্লেট, আর কোনটা আটকাচ্ছে।
     *
     * ── ক্রমটা ইচ্ছাকৃত: শূন্যগুলো আগে ───────────────────────────────
     * বোর্ডটা দেখা হয় এক নজরে, আর যেটা **শেষ** সেটাই সবচেয়ে জরুরি
     * খবর — ওটা জানার আগেই অর্ডার নেওয়া হয়ে যায়। বর্ণানুক্রমে সাজালে
     * শেষ হয়ে যাওয়া পদটা তালিকার মাঝখানে হারিয়ে যেত।
     *
     * @return list<array{recipe: Recipe, portions: string, limiting: ?Product}>
     */
    private function dishes(Request $request): array
    {
        $warehouse = $this->warehouse($request);

        $rows = Recipe::query()
            ->with(['product', 'lines.product'])
            ->where('is_active', true)
            ->get()
            ->map(fn (Recipe $recipe): array => [
                'recipe' => $recipe,
                ...$this->recipes->portionsPossible($recipe, $warehouse),
            ])
            ->sortBy([
                fn (array $a, array $b) => (int) $a['portions'] <=> (int) $b['portions'],
                fn (array $a, array $b) => $a['recipe']->product?->name() <=> $b['recipe']->product?->name(),
            ])
            ->values()
            ->all();

        return $rows;
    }
}
