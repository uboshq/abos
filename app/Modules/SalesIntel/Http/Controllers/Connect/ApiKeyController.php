<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Modules\MasterData\Models\Brand;
use App\Modules\SalesIntel\Models\Connect\ApiCall;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\MailReceipt;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Services\Connect\GoogleSheet;
use App\Modules\SalesIntel\Services\Connect\PublicAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ API ও সংযোগ — নমুনা v4-এর পর্দা ১৯ (মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ চাবি বানানো আর বাতিল `sales_intel.settings.manage` — সেটিংসের একই মানুষ; নতুন চাবি যোগ হয়নি।
 * ⛔ চাবির লেখা একবারই দেখায় (বানানোর ঠিক পরের পাতায়, session flash) — ডাটাবেজে কেবল ছাপ ([[ApiKey::issue()]])।
 * ⓘ "আজ পাঠানো · আজ ফেরানো" [[ApiCall]] থেকে — পাঠানো = বসা লেখা (POST, ৪০০-এর নিচে), ফেরানো = ৪০০ বা বেশি।
 */
final class ApiKeyController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.settings.manage')];
    }

    public function index(Request $request): View
    {
        $today = now()->startOfDay();
        $list = ApiKey::query()->with('distributor:id,code,name')->orderByRaw('revoked_at is not null')
            ->when(trim((string) $request->query('q')) ?: null, fn ($q, $term) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('last_four', $term)))
            ->tap(fn ($q) => ListSort::apply($q, $request, ['name_az' => ['name', 'asc'], 'newest' => ['id', 'desc']]));
        $filters = Columns::set([
            Columns::is('kind', __('sales_intel::connect.field.kind'), 'kind', collect(ApiKey::KINDS)->mapWithKeys(fn ($k) => [$k => __('sales_intel::connect.kind.'.$k)])->all()),
            Columns::is('distributor', __('sales_intel::field.distributor'), 'distributor_id', self::distributors()),
        ]);
        $whole = clone $list;
        $filters->apply($list, $request);
        $keys = $list->paginate(PerPage::of())->withQueryString();
        $counts = ApiCall::query()->where('created_at', '>=', $today)
            ->groupBy('api_key_id')
            ->select('api_key_id',
                DB::raw("sum(case when status < 400 and method = 'POST' then 1 else 0 end) as sent"),
                DB::raw('sum(case when status >= 400 then 1 else 0 end) as refused'))
            ->get()->keyBy('api_key_id');

        return view('sales_intel::connect.keys.index', [
            'menu' => $this->menu->forUser($request->user()),
            'keys' => $keys->through(function (ApiKey $k) use ($counts): ApiKey {
                $k->setAttribute('sent_today', (int) ($counts->get($k->id)?->getAttribute('sent') ?? 0));
                $k->setAttribute('refused_today', (int) ($counts->get($k->id)?->getAttribute('refused') ?? 0));

                return $k;
            }),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'q' => $request->query('q'),
            'refused' => ApiCall::query()->where('created_at', '>=', $today)->where('status', '>=', 400)
                ->with('key:id,name')->latest('id')->limit(20)->get(),
            'token' => $request->session()->get('si_new_token'),
            // ⭐ আজ ইমেইলে যা এল (পরিকল্পনার গ-৭) — কে, কোন সংযোগ, কী হল
            'receipts' => MailReceipt::query()->where('created_at', '>=', $today)->with('key:id,name')->latest('id')->limit(20)->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return view('sales_intel::connect.keys.form', [
            'menu' => $this->menu->forUser($request->user()),
            'distributors' => self::distributors(),
            'brands' => self::brands(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = CompanyContext::id();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(ApiKey::KINDS)],
            'distributor_id' => ['nullable', 'integer', 'required_if:kind,abos',
                Rule::exists('si_distributors', 'id')->where('company_id', $company)->where('is_active', true)->whereNull('deleted_at')],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => [Rule::in(ApiKey::SCOPES)],
            'remote_url' => ['nullable', 'url:https', 'max:190'],
            // ⭐ ওয়েবহুক (নমুনা v6-এর পর্দা ২৭) — কেবল https আর সাধারণ ইন্টারনেট; ভেতরের নেটওয়ার্ক নয় ([[PublicAddress]])
            'webhook_url' => ['nullable', 'url:https', 'max:255', function (string $attr, mixed $v, \Closure $fail): void {
                if ($v !== null && $v !== '' && ! PublicAddress::ok((string) $v)) {
                    $fail(__('sales_intel::connect.webhook.not_public'));
                }
            }],
            'is_test' => ['nullable', 'boolean'],
            // ⭐ ইমেইলে ফাইল (পরিকল্পনার গ-৭) — এক লাইনে একটা প্রেরকের ঠিকানা; এর বাইরের মেইল ফেরে
            'mail_senders' => ['nullable', 'string', 'max:2000', function (string $attr, mixed $v, \Closure $fail): void {
                foreach (self::senders((string) $v) as $address) {
                    if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                        $fail(__('sales_intel::connect.mail.bad_sender', ['value' => $address]));

                        return;
                    }
                }
            }],
            // ⭐ অনুমতির সীমা (নমুনা v6-এর পর্দা ২৪; মালিক, ৭ ডিসেম্বর ২০২৬)
            'data_from' => ['nullable', 'date'],
            'per_day' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'brand_ids' => ['nullable', 'array'],
            'brand_ids.*' => ['integer', Rule::in(array_keys(self::brands()))],
            // ⭐ Google Sheet (মালিক, ৭ ডিসেম্বর ২০২৬) — কেবল docs.google.com-এর শিটের লিংক
            'sheet_url' => ['nullable', 'string', 'max:500', function (string $attr, mixed $v, \Closure $fail): void {
                if ($v !== null && $v !== '' && GoogleSheet::csvUrl((string) $v) === null) {
                    $fail(__('sales_intel::connect.sheet.bad_link'));
                }
            }],
        ]);
        $data['scopes'] = array_values(array_intersect(ApiKey::SCOPES, $data['scopes']));
        $data['sheet_url'] = trim((string) ($data['sheet_url'] ?? '')) ?: null;
        $data['brand_ids'] = array_values(array_map('intval', (array) ($data['brand_ids'] ?? []))) ?: null;

        $data['webhook_url'] = trim((string) ($data['webhook_url'] ?? '')) ?: null;
        $data['is_test'] = (bool) ($data['is_test'] ?? false);
        $data['mail_senders'] = self::senders((string) ($data['mail_senders'] ?? '')) ?: null;

        [$key, $token] = ApiKey::issue($data, (int) $request->user()->id);
        $secret = $key->webhook_url !== null ? $key->newWebhookSecret() : null;
        if ($key->mail_senders !== null) {
            $key->newMailName();
        }

        // ⭐ ডিস্ট্রিবিউটরের চাবি = ডিপোর তথ্য — ডিপোর মালিক "হ্যাঁ" না দেওয়া পর্যন্ত চাবি চলে না (পরিকল্পনার গ-৩)
        $link = null;
        // ⓘ পরীক্ষার চাবিতে আসল তথ্য যায় না, তাই ডিপোর সম্মতিও লাগে না
        if ($key->distributor_id !== null && ! $key->is_test) {
            $key->forceFill(['consent' => 'pending'])->save();
            $link = route('sales_intel.consent.show', ['token' => $key->newConsentLink()]);
        }

        return redirect()->route('sales_intel.connect.keys')
            ->with('si_new_token', ['name' => $key->name, 'token' => $token, 'consent_link' => $link, 'webhook_secret' => $secret])
            ->with('saved', __('sales_intel::connect.key_made', ['name' => $key->name]));
    }

    /** অপেক্ষার চাবির নতুন সম্মতির লিংক — আগের লিংক হারালে বা ভুল মানুষের কাছে গেলে (আগেরটা মরে যায়) */
    public function consentLink(ApiKey $key): RedirectResponse
    {
        abort_if($key->revoked_at !== null, 409);
        $link = route('sales_intel.consent.show', ['token' => $key->newConsentLink()]);

        return redirect()->route('sales_intel.connect.keys')
            ->with('si_new_token', ['name' => $key->name, 'token' => null, 'consent_link' => $link])
            ->with('saved', __('sales_intel::connect.consent_link_made', ['name' => $key->name]));
    }

    /** শিট এখনই টানা — ১৫ মিনিট অপেক্ষা না করে (মালিক, ৭ ডিসেম্বর ২০২৬) */
    public function syncSheet(ApiKey $key, GoogleSheet $sheets): RedirectResponse
    {
        abort_if($key->sheet_url === null || $key->revoked_at !== null, 409);
        $s = $sheets->sync($key);

        if ($s['error'] !== null) {
            return redirect()->route('sales_intel.connect.keys')->withErrors(['sheet' => $s['error']]);
        }

        return redirect()->route('sales_intel.connect.keys')->with('saved', __('sales_intel::connect.sheet.synced',
            ['landed' => $s['landed'], 'waiting' => $s['waiting'], 'stopped' => count($s['stopped']), 'changed' => count($s['changed'])]));
    }

    public function revoke(Request $request, ApiKey $key): RedirectResponse
    {
        abort_if($key->revoked_at !== null, 409);
        $key->forceFill(['revoked_at' => now(), 'revoked_by' => $request->user()->id])->save();

        return redirect()->route('sales_intel.connect.keys')->with('saved', __('sales_intel::connect.key_revoked', ['name' => $key->name]));
    }

    /** @return array<int, string> */
    public static function distributors(): array
    {
        return Distributor::query()->where('is_active', true)->orderBy('code')->get()
            ->mapWithKeys(fn (Distributor $d) => [$d->id => $d->code.' · '.$d->name])->all();
    }

    /** @return array<int, string> চালু ব্র্যান্ড — "কেবল এই ব্র্যান্ড" বাছার জন্য */
    public static function brands(): array
    {
        // ⓘ toBase() — কোম্পানির ছাঁকনি থাকে, ঘরগুলো সাদা সারি হিসেবে আসে (Brand-এ ঘরের নাম ঘোষিত নেই; PHPStan L5)
        return Brand::query()->where('is_active', true)->orderBy('code')->toBase()->get(['id', 'code', 'name_bn', 'name_en'])
            ->mapWithKeys(fn (object $b) => [(int) $b->id => $b->code.' · '.(app()->getLocale() === 'bn' && $b->name_bn ? $b->name_bn : $b->name_en)])->all();
    }

    /** @return list<string> প্রেরকের তালিকা — লাইন, কমা বা ফাঁকা দিয়ে আলাদা; ছোট হাতের, একটাই করে */
    public static function senders(string $text): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($s) => mb_strtolower(trim($s)), preg_split('/[\s,;]+/u', $text) ?: []),
            fn ($s) => $s !== '')));
    }

    /** "কী করতে পারে" — মানুষের ভাষায় */
    public static function scopeLine(ApiKey $key): string
    {
        return collect((array) $key->scopes)->map(fn (string $s) => __('sales_intel::connect.scope.'.$s))->implode(' · ');
    }
}
