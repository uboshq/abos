<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\DateFormat;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Modules\MasterData\Models\Currency;
use App\Modules\MasterData\Services\ExchangeRateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * একটা মুদ্রার হারের ইতিহাস।
 *
 * ── কেন এটার নিজের পর্দা ─────────────────────────────────────────────
 * বাকি মাস্টারগুলোয় এক সারি = এক রেকর্ড, তাই একটাই সাধারণ ফর্মে চলে।
 * মুদ্রা আলাদা: তার হার একটা নয়, তারিখে-তারিখে অনেকগুলো। সাধারণ
 * ফর্মে একটা "হার" ঘর বসালে নতুন হার বসানোর সাথে সাথে আগেরটা মুছে
 * যেত — আর গত মাসের বিলটা আজ অন্য টাকায় দেখাত।
 */
class ExchangeRateController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly ExchangeRateService $rates,
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:master_data.view', only: ['index']),
            new Middleware('can:master_data.manage', only: ['store']),
        ];
    }

    public function index(Request $request, int $id): View
    {
        $currency = $this->currency($id);

        return view('master_data::currency.rates', [
            'menu' => $this->menu->forUser($request->user()),
            'currency' => $currency,
            'base' => $this->rates->baseCurrency(),
            /*
             * ⚠️ এই তালিকাটা এই মডিউলের একমাত্র তালিকা যা **রোজ বাড়ে**।
             *
             * একক, কর, ব্র্যান্ড — সবই বসানোর জিনিস, একবার বসলে থেমে
             * থাকে। বিনিময় হার তা নয়: প্রতিটা মুদ্রায় প্রতিদিন একটা করে
             * সারি জমে, আর কেউ কখনো পুরনো হার মোছে না (মুছলে গত বছরের
             * বিলটা আজ অন্য টাকায় দাঁড়াত)। দুই বছর পরে একটা মুদ্রাতেই
             * সাতশো সারি — আর আজ ডেটা কম বলে সেটা দেখা যায় না।
             *
             * নতুনটা আগে: প্রশ্নটা প্রায় সবসময় "আজকের হার কত", "দুই
             * বছর আগে কত ছিল" নয়।
             */
            'rates' => $currency->rates()
                ->with('creator')
                // ⭐ পুরো বার — কার্যকর তারিখের পরিসর, উৎস খোঁজা, পুরনো আগে (মালিক, ২৪ নভেম্বর ২০২৬)
                ->when(DateFormat::plainDay($request->query('from')), fn ($q, $d) => $q->whereDate('effective_from', '>=', $d))
                ->when(DateFormat::plainDay($request->query('to')), fn ($q, $d) => $q->whereDate('effective_from', '<=', $d))
                ->when(is_string($request->query('q')) && trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('source', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'))
                ->when($request->query('sort') === 'oldest', fn ($q) => $q->reorder()->orderBy('effective_from')->orderBy('id'))
                ->paginate(PerPage::of())
                ->withQueryString(),
            'today' => $currency->rateOn(),
        ]);
    }

    public function store(Request $request, int $id): RedirectResponse
    {
        $currency = $this->currency($id);

        $data = $request->validate([
            'effective_from' => ['required', 'date'],
            /*
             * ⛔ সাদা সংখ্যা — মাস্টার লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬। ⓘ `numeric` `1e3` ছেড়ে দিত, আর সেবার
             * `bccomp()` ওগুলোয় ValueError-এ ৫০০ দিত; ১২ অঙ্কের বেশি হলে কলাম (decimal 18,6) উপচে আবার ৫০০। ⭐ এখন "১১৭.৫০",
             * "1,17" নয় — কমা ও বাংলা অঙ্ক পড়া হয় [[PlainNumber::from()]] দিয়ে, কন্ট্রোল প্যানেলের একই নিয়মে।
             */
            'rate' => ['required', function (string $attribute, mixed $value, \Closure $fail): void {
                $plain = PlainNumber::from($value);

                if ($plain === null || bccomp($plain, '0', 6) <= 0 || strlen(ltrim(explode('.', $plain)[0], '-')) > 12) {
                    $fail(__('master_data::validation.rate_plain_number'));
                }
            }],
            'source' => ['nullable', 'string', 'max:120'],
        ]);

        $this->rates->record(
            $currency,
            $data['effective_from'],
            (string) PlainNumber::from($data['rate']),
            $data['source'] ?? null,
        );

        return back()->with('saved', __('master_data::message.rate_saved'));
    }

    /**
     * মুদ্রা বন্ধ থাকলে হারের পর্দাও নেই।
     *
     * তালিকার পর্দাটা বন্ধ অথচ হারের পর্দা খোলা থাকলে সুইচটা অর্ধেক
     * কাজ করত — আর ঠিক ওই অর্ধেকটা মনে রাখতে হত।
     */
    private function currency(int $id): Currency
    {
        abort_unless((bool) $this->settings->get('master_data.multi_currency_enabled'), 404);

        return Currency::query()->findOrFail($id);
    }
}
