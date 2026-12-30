<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\Purchase\Models\CompanyLink\CompanyLink;
use App\Modules\Purchase\Models\CompanyLink\LinkSend;
use App\Modules\Purchase\Services\CompanyLink\CompanyLinkClient;
use App\Modules\Purchase\Services\CompanyLink\ProductMatcher;
use App\Modules\Purchase\Services\CompanyLink\TheDayGoesToTheCompany;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * ⭐ কোম্পানির সাথে সংযোগ — নমুনা v5 পর্দা ২৩ (সংযোগ), ২৪ (পণ্য মেলানো), ২৫ (পাঠানোর খাতা); পরিকল্পনা §১০, ৫ ডিসেম্বর ২০২৬।
 *
 * ⓘ ডিস্ট্রিবিউটরের নিজের ABOS-এ: কোম্পানি যে চাবি দিয়েছে, সেটা এখানে বসে; দিনশেষে কেনা, বেচা আর পরিশোধ নিজে যায়
 *   ([[TheDayGoesToTheCompany]], `abos:send-to-company`)।
 * ⛔ চাবির লেখা কখনো পর্দায় ফেরে না — বদলাতে নতুনটা দিন, খালি রাখলে আগেরটাই থাকে।
 * ⛔ কেবল https ঠিকানা — চাবি খোলা পথে যায় না।
 */
final class CompanyLinkController implements HasMiddleware
{
    public const LOG_TABS = ['all', 'refused'];

    public const PRODUCT_TABS = ['all', 'unmatched', 'by_hand'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly CompanyLinkClient $client,
        private readonly ProductMatcher $matcher,
        private readonly TheDayGoesToTheCompany $sender,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:purchase.manage')];
    }

    /**
     * পর্দা ২৩ — একটা সংযোগের ফর্ম (`?link=` বাছা; `?new=1` নতুন কোম্পানি)। ⓘ তালিকা নয়: উপরের ট্যাব কোম্পানি-প্রতি একটা
     * (সরবরাহকারীর সংখ্যায় বাঁধা), নিচে কেবল শেষ ৩ দিন; পুরো খাতা পাতায় ভাগ করে [[log()]]-এ।
     */
    public function show(Request $request): View
    {
        $links = CompanyLink::query()->with('supplier:id,code,name_en,name_bn')->orderBy('id')->get();
        $link = $request->boolean('new') ? null
            : ($links->firstWhere('id', (int) $request->query('link')) ?? $links->first());

        $days = [];
        if ($link !== null) {
            $sends = LinkSend::query()->where('link_id', $link->id)->where('for_date', '>=', today()->subDays(2)->toDateString())
                ->orderByDesc('for_date')->get();
            foreach ([today(), today()->subDay(), today()->subDays(2)] as $d) {
                $days[$d->toDateString()] = $sends->filter(fn (LinkSend $s) => $s->for_date->isSameDay($d))->values();
            }
        }

        return view('purchase::company_link.index', [
            'menu' => $this->menu->forUser($request->user()),
            'links' => $links,
            'link' => $link,
            'days' => $days,
            'matched' => $link !== null ? $this->matchCount($link) : null,
            // ⓘ বাছার তালিকা হেডারে বাছা শাখা মানে — ক্রয়ের অন্য বাছাইয়ের মতো (EveryPartyListFollowsTheViewedBranchTest)
            'suppliers' => Supplier::query()->inViewedBranch()->where('is_active', true)
                ->whereNotIn('id', $links->pluck('supplier_id')->reject(fn ($id) => $id === $link?->supplier_id))
                ->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn'])
                ->mapWithKeys(fn (Supplier $s) => [$s->id => $s->code.' · '.($s->name_bn ?: $s->name_en)])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $link = new CompanyLink($data + ['token_last_four' => substr((string) $data['token'], -4)]);
        $link->save();

        return $this->testAndBack($link);
    }

    public function update(Request $request, CompanyLink $link): RedirectResponse
    {
        $data = $this->validated($request, $link);
        if (($data['token'] ?? '') === '') {
            unset($data['token']);
        } else {
            $data['token_last_four'] = substr((string) $data['token'], -4);
        }
        $changedDoor = isset($data['token']) || $data['remote_url'] !== $link->remote_url;
        $link->fill($data)->save();

        return $changedDoor ? $this->testAndBack($link) : $this->back($link, __('purchase::company_link.saved'));
    }

    public function test(CompanyLink $link): RedirectResponse
    {
        return $this->testAndBack($link);
    }

    public function stop(CompanyLink $link): RedirectResponse
    {
        $link->update(['is_active' => ! $link->is_active]);

        return $this->back($link, __($link->is_active ? 'purchase::company_link.started' : 'purchase::company_link.stopped'));
    }

    /** "আজকেরটা এখনই পাঠান" — সময়ের অপেক্ষা না করে; যা আগে গেছে তা আবার যায় না */
    public function sendToday(CompanyLink $link): RedirectResponse
    {
        $rows = $this->sender->send($link, today());
        $bad = collect($rows)->where('status', '!=', 'sent')->count();

        return redirect()->route('purchase.company_link.log', ['link' => $link->id])
            ->with($bad > 0 ? 'warning' : 'saved', __('purchase::company_link.sent_now', ['sent' => count($rows) - $bad, 'bad' => $bad]));
    }

    /** পর্দা ২৪ */
    public function products(Request $request, CompanyLink $link): View
    {
        $tab = in_array($request->query('tab'), self::PRODUCT_TABS, true) ? PhoneInput::text($request, 'tab') : 'all';
        $map = $link->products()->get()->keyBy('product_id');
        $rows = $this->matcher->companyProducts($link)->map(fn ($p) => ['product' => $p, 'map' => $map->get($p->id)]);

        $counts = [
            'all' => $rows->count(),
            'unmatched' => $rows->whereNull('map')->count(),
            'by_hand' => $rows->filter(fn ($r) => $r['map']?->how === 'by_hand')->count(),
            'same_code' => $rows->filter(fn ($r) => $r['map']?->how === 'same_code')->count(),
        ];
        $shown = match ($tab) {
            'unmatched' => $rows->whereNull('map'),
            'by_hand' => $rows->filter(fn ($r) => $r['map']?->how === 'by_hand'),
            default => $rows,
        };

        return view('purchase::company_link.products', [
            'menu' => $this->menu->forUser($request->user()),
            'link' => $link->load('supplier:id,code,name_en,name_bn'),
            'tab' => $tab,
            'rows' => $shown->values(),
            'counts' => $counts,
        ]);
    }

    public function refreshProducts(CompanyLink $link): RedirectResponse
    {
        try {
            $new = $this->matcher->refresh($link);
        } catch (RuntimeException $e) {
            return redirect()->route('purchase.company_link.products', ['link' => $link->id])->withErrors(['link' => $e->getMessage()]);
        }

        return redirect()->route('purchase.company_link.products', ['link' => $link->id])
            ->with('saved', __('purchase::company_link.products_refreshed', ['n' => $new]));
    }

    public function saveProducts(Request $request, CompanyLink $link): RedirectResponse
    {
        $data = $request->validate([
            'codes' => ['array', 'max:2000'],
            'codes.*' => ['nullable', 'string', 'max:64'],
        ]);
        $theirs = $this->matcher->companyProducts($link)->pluck('id')->all();
        foreach ((array) ($data['codes'] ?? []) as $productId => $code) {
            // ⛔ কেবল এই কোম্পানির পণ্য — অন্য পণ্যের id পাঠিয়ে মেলানো বসানো যায় না
            if (in_array((int) $productId, $theirs, true)) {
                $current = $link->products()->where('product_id', (int) $productId)->value('remote_code');
                if ((string) $current !== trim((string) $code)) {
                    $this->matcher->setByHand($link, (int) $productId, $code);
                }
            }
        }

        return redirect()->route('purchase.company_link.products', ['link' => $link->id, 'tab' => $request->query('tab')])
            ->with('saved', __('purchase::company_link.saved'));
    }

    /** পর্দা ২৫ */
    public function log(Request $request, CompanyLink $link): View
    {
        $tab = in_array($request->query('tab'), self::LOG_TABS, true) ? PhoneInput::text($request, 'tab') : 'all';
        $base = LinkSend::query()->where('link_id', $link->id);
        $filters = Columns::set([
            Columns::between(__('core.list_filter.date'), 'for_date'),
            Columns::is('kind', (string) __('purchase::company_link.col.what'), 'kind', (clone $base)->distinct()->pluck('kind')->mapWithKeys(fn ($k) => [(string) $k => (string) __('purchase::company_link.kind.'.$k)])->all()),
        ]);
        $list = (clone $base)->when($tab === 'refused', fn ($q) => $q->where('status', '!=', 'sent'));
        $whole = clone $list;
        $filters->apply($list, $request);

        return view('purchase::company_link.log', [
            'menu' => $this->menu->forUser($request->user()),
            'link' => $link->load('supplier:id,code,name_en,name_bn'),
            'tab' => $tab,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'counts' => ['all' => (clone $base)->count(), 'refused' => (clone $base)->where('status', '!=', 'sent')->count()],
            'sends' => $list->orderByDesc('for_date')->orderByDesc('id')->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    public function resend(LinkSend $send): RedirectResponse
    {
        abort_if($send->status === 'sent', 409, __('purchase::company_link.already_sent'));
        $after = $this->sender->resend($send);

        return redirect()->route('purchase.company_link.log', ['link' => $send->link_id])
            ->with($after->status === 'sent' ? 'saved' : 'warning', $after->status === 'sent'
                ? __('purchase::company_link.resent')
                : __('purchase::company_link.still_refused', ['why' => (string) $after->message]));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?CompanyLink $link): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('company_id', CompanyContext::id()),
                Rule::unique('pur_si_links', 'supplier_id')->where('company_id', CompanyContext::id())->ignore($link?->id)],
            'remote_url' => ['required', 'string', 'max:190', 'url:https'],
            'token' => [$link === null ? 'required' : 'nullable', 'string', 'min:12', 'max:200', 'starts_with:abos_si_'],
            'sends_primary' => ['boolean'],
            'sends_secondary' => ['boolean'],
            'sends_collection' => ['boolean'],
            'send_at' => ['required', 'date_format:H:i'],
        ]);

        foreach (['sends_primary', 'sends_secondary', 'sends_collection'] as $k) {
            $data[$k] = $request->boolean($k);
        }
        $data['remote_url'] = rtrim((string) $data['remote_url'], '/');

        return $data;
    }

    private function testAndBack(CompanyLink $link): RedirectResponse
    {
        try {
            $me = $this->client->whoAmI($link);
        } catch (RuntimeException $e) {
            $link->update(['remote_distributor_code' => null, 'remote_distributor_name' => null, 'tested_at' => null]);

            return redirect()->route('purchase.company_link.index', ['link' => $link->id])->withErrors(['link' => $e->getMessage()]);
        }
        $link->update(['remote_distributor_code' => $me['code'], 'remote_distributor_name' => $me['name'], 'tested_at' => now()]);

        try {
            $this->matcher->refresh($link);
        } catch (RuntimeException $e) {
            return redirect()->route('purchase.company_link.index', ['link' => $link->id])
                ->with('saved', __('purchase::company_link.tested_ok', ['code' => $me['code']]))
                ->withErrors(['link' => $e->getMessage()]);
        }

        return $this->back($link, __('purchase::company_link.tested_ok', ['code' => $me['code']]));
    }

    private function back(CompanyLink $link, string $message): RedirectResponse
    {
        return redirect()->route('purchase.company_link.index', ['link' => $link->id])->with('saved', $message);
    }

    /** @return array{matched: int, total: int} */
    private function matchCount(CompanyLink $link): array
    {
        $theirs = $this->matcher->companyProducts($link)->pluck('id');

        return ['matched' => $link->products()->whereIn('product_id', $theirs)->count(), 'total' => $theirs->count()];
    }
}
