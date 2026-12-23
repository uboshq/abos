<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers\Connect;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\SalesIntel\Models\Connect\ApiCall;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\MailReceipt;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * ⭐ সংযোগের ঘর — নমুনা v6-এর পর্দা ২৩ (১০ ডিসেম্বর ২০২৬)। সব পথ এক তালিকায়: ABOS সংযোগ, API চাবি, Google Sheet,
 *    ইমেইলে ফাইল — প্রতিটা সংযোগের অনুমতি, দিনের সীমা, শেষ কবে এল, আজ কত এল, কত ফেরানো, অবস্থা। SR-এর ফোন আলাদা এক সারিতে
 *    (ফোন চাবি দিয়ে নয়, SR-এর নিজের লগইনে আসে)।
 *
 * ⓘ অবস্থা: বাতিল (কোম্পানি চাবি বাতিল করেছে) · ডিপো বন্ধ করেছে · ডিপোর হ্যাঁ-র অপেক্ষায় · চালু।
 * ⓘ "আজ এল" = আজকের সফল পাঠানো (API/ABOS) + আজ ইমেইলে ঢোকা সারি; "ফেরানো" = আজ ফেরানো ডাক, কারণ নিচের তালিকায়।
 * ⓘ চাবি বানানো/বাতিলের একই মানুষ (`sales_intel.settings.manage`)। পরীক্ষার চাবি এই তালিকায় নেই — আসল তথ্য পাঠায় না।
 */
final class ConnectionHubController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.settings.manage')];
    }

    public function index(Request $request): View
    {
        $today = now()->startOfDay();
        $base = ApiKey::query()->where('is_test', false);
        $state = in_array($request->query('state'), ['live', 'waiting'], true) ? PhoneInput::text($request, 'state') : null;

        $calls = ApiCall::query()->where('created_at', '>=', $today)->groupBy('api_key_id')
            ->select('api_key_id',
                DB::raw("sum(case when status in (201, 202) and method = 'POST' then 1 else 0 end) as came"),
                DB::raw('sum(case when status >= 400 then 1 else 0 end) as refused'))
            ->get()->keyBy('api_key_id');
        $mails = MailReceipt::query()->where('created_at', '>=', $today)->groupBy('api_key_id')
            ->select('api_key_id', DB::raw('COALESCE(SUM(landed), 0) as landed'), DB::raw('MAX(created_at) as last_at'))
            ->get()->keyBy('api_key_id');

        $rows = (clone $base)->with('distributor:id,code,name')
            ->when($state === 'live', fn ($q) => $q->whereNull('revoked_at')->whereIn('consent', ['none', 'granted']))
            ->when($state === 'waiting', fn ($q) => $q->whereNull('revoked_at')->where('consent', 'pending'))
            ->orderByRaw('revoked_at is not null')->orderBy('name')->orderBy('id')
            ->paginate(PerPage::of())->withQueryString()
            ->through(function (ApiKey $k) use ($calls, $mails): ApiKey {
                $mail = $mails->get($k->id);
                $k->setAttribute('came_today', (int) ($calls->get($k->id)?->getAttribute('came') ?? 0) + (int) ($mail?->getAttribute('landed') ?? 0));
                $k->setAttribute('refused_today', (int) ($calls->get($k->id)?->getAttribute('refused') ?? 0));
                $k->setAttribute('last_came', self::latest([$k->last_used_at, $k->getAttribute('sheet_synced_at'), $mail?->getAttribute('last_at')]));
                $k->setAttribute('paths', self::paths($k));
                $k->setAttribute('hub_state', self::state($k));

                return $k;
            });

        $live = (clone $base)->whereNull('revoked_at')->whereIn('consent', ['none', 'granted'])->count();
        $waiting = (clone $base)->whereNull('revoked_at')->where('consent', 'pending')->count();
        $phone = Entry::query()->where('source', 'sr')->where('created_at', '>=', $today);

        return view('sales_intel::connect.hub', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'state' => $state,
            'tiles' => [
                'live' => $live,
                'came' => (int) $calls->sum('came') + (int) $mails->sum('landed') + (clone $phone)->count(),
                'refused' => (int) $calls->sum('refused'),
                'waiting' => $waiting,
            ],
            'phone' => ['came' => (clone $phone)->count(), 'last' => (clone $phone)->max('created_at')],
            'refused' => ApiCall::query()->where('created_at', '>=', $today)->where('status', '>=', 400)
                ->with('key:id,name')->latest('id')->limit(20)->get(),
        ]);
    }

    /** @return list<string> কোন কোন পথে এই সংযোগ তথ্য আনে */
    public static function paths(ApiKey $k): array
    {
        if ($k->kind === 'abos') {
            return ['abos'];
        }
        $out = ['api'];
        if (filled($k->sheet_url)) {
            $out[] = 'sheet';
        }
        if (filled($k->mail_name) && ! empty($k->mail_senders)) {
            $out[] = 'mail';
        }

        return $out;
    }

    public static function state(ApiKey $k): string
    {
        return match (true) {
            $k->revoked_at !== null => 'revoked',
            $k->consent === 'withdrawn' => 'withdrawn',
            $k->consent === 'pending' => 'waiting',
            default => 'live',
        };
    }

    /** @param  list<mixed>  $times */
    private static function latest(array $times): ?Carbon
    {
        $out = null;
        foreach ($times as $t) {
            if ($t === null || $t === '') {
                continue;
            }
            $c = $t instanceof Carbon ? $t : Carbon::parse((string) $t);
            $out = $out === null || $c->greaterThan($out) ? $c : $out;
        }

        return $out;
    }
}
