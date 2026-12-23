<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\PlatformFeature;
use App\Core\Platform\TwoPerson;
use App\Core\Support\PhoneInput;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ প্ল্যাটফর্মের নিয়ন্ত্রণ — ফিচার চালু-বন্ধ, দুইজনের সইয়ের অপেক্ষা, legal hold, নিজস্ব ডোমেইন, SLA চুক্তি (১৬ ডিসেম্বর ২০২৬)।
 */
final class PlatformControlsController extends PlatformController
{
    public function features(Request $request): View
    {
        $this->authorizePlatform('view');
        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬)
        $term = self::term($request);
        [$query, $filters] = $this->listBar($request,
            fn () => \App\Core\Platform\Models\PlatformRow::of('platform_features')->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('key', 'like', "%{$t}%")->orWhere('name', 'like', "%{$t}%"))),
            [\App\Core\ListFilter\Columns::is('default', __('platform.feat.default'), 'default_on', ['1' => __('platform.feat.on_all'), '0' => __('platform.feat.off_all')])],
            ['code' => ['key', 'asc'], 'name_az' => ['name', 'asc'], 'newest' => ['id', 'desc']],
        );
        $features = $query->paginate(\App\Core\Support\PerPage::of())->withQueryString();
        $counts = DB::table('platform_company_features')->selectRaw('platform_feature_id, SUM(is_on) as on_n, COUNT(*) as n')->groupBy('platform_feature_id')->get()->keyBy('platform_feature_id');

        return $this->page('features', ['features' => $features, 'counts' => $counts, 'filters' => $filters]);
    }

    public function featureStore(Request $request): RedirectResponse
    {
        $this->authorizePlatform('plans');
        $data = $request->validate([
            'key' => ['required', 'string', 'max:48', 'alpha_dash', 'unique:platform_features,key'],
            'name' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string', 'max:500'],
            'default_on' => ['required', 'boolean'],
        ]);
        DB::table('platform_features')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
        PlatformFeature::forget();
        PlatformEvent::write($request->user(), null, 'feature', $data['key'], null, $data['default_on'] ? 'on' : 'off');

        return back()->with('saved', __('platform.feat.saved'));
    }

    public function featureDefault(Request $request, int $feature): RedirectResponse
    {
        $this->authorizePlatform('plans');
        $row = DB::table('platform_features')->where('id', $feature)->first();
        abort_if($row === null, 404);
        DB::table('platform_features')->where('id', $feature)->update(['default_on' => ! $row->default_on, 'updated_at' => now()]);
        PlatformFeature::forget();
        PlatformEvent::write($request->user(), null, 'feature', $row->key, $row->default_on ? 'on' : 'off', $row->default_on ? 'off' : 'on');

        return back();
    }

    /** ⓘ কোম্পানির পাতা থেকে — on · off · default (কোম্পানির নিজের ঘর মোছে) */
    public function featureForCompany(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('shape');
        $data = $request->validate(['feature' => ['required', 'integer', 'exists:platform_features,id'], 'to' => ['required', Rule::in(['on', 'off', 'default'])]]);
        $key = (string) DB::table('platform_features')->where('id', $data['feature'])->value('key');
        if ($data['to'] === 'default') {
            DB::table('platform_company_features')->where('platform_feature_id', $data['feature'])->where('company_id', $company->id)->delete();
        } else {
            DB::table('platform_company_features')->updateOrInsert(
                ['platform_feature_id' => $data['feature'], 'company_id' => $company->id],
                ['is_on' => $data['to'] === 'on', 'updated_at' => now(), 'created_at' => now()],
            );
        }
        PlatformFeature::forget();
        PlatformEvent::write($request->user(), $company->id, 'feature', $key, null, $data['to']);

        return redirect()->to(route('platform.company.show', $company).'#controls');
    }

    public function approvals(Request $request): View
    {
        $this->authorizePlatform('view');
        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬)
        $term = self::term($request);
        [$query, $filters] = $this->listBar($request,
            fn () => \App\Core\Platform\Models\PlatformRow::of('platform_pending_actions')->from('platform_pending_actions as p')
                ->leftJoin('companies as c', 'c.id', '=', 'p.company_id')
                ->leftJoin('users as a', 'a.id', '=', 'p.asked_by')->leftJoin('users as d', 'd.id', '=', 'p.decided_by')
                ->select(['p.*', 'c.name_en as company_name', 'a.name as asker', 'd.name as decider'])
                ->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('p.reason', 'like', "%{$t}%")->orWhere('c.name_en', 'like', "%{$t}%")->orWhere('a.name', 'like', "%{$t}%"))),
            [
                \App\Core\ListFilter\Columns::is('status', __('platform.bill.status'), 'p.status', collect(['waiting', 'done', 'refused'])->mapWithKeys(fn ($k) => [$k => __('platform.two.statuses.'.$k)])->all()),
                \App\Core\ListFilter\Columns::is('kind', __('platform.two.kind'), 'p.kind', collect(\App\Core\Platform\TwoPerson::KINDS)->mapWithKeys(fn ($k) => [$k => __('platform.two.kinds.'.$k)])->all()),
                \App\Core\ListFilter\Columns::between(__('platform.two.asked'), 'p.created_at'),
            ],
            ['newest' => ['p.id', 'desc'], 'oldest' => ['p.id', 'asc']],
        );
        $rows = $query->orderByRaw("p.status = 'waiting' desc")->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return $this->page('approvals', ['rows' => $rows, 'filters' => $filters]);
    }

    public function decide(Request $request, int $action): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['required', 'string', 'min:3', 'max:500']]);
        TwoPerson::decide($action, (bool) $data['approve'], $data['note'], $request->user());

        return back()->with('saved', __($data['approve'] ? 'platform.two.approved' : 'platform.two.refused'));
    }

    public function hold(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('lifecycle');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $on = $company->legal_hold_at === null;
        $company->forceFill(['legal_hold_at' => $on ? now() : null, 'legal_hold_reason' => $on ? $data['reason'] : null])->save();
        PlatformEvent::write($request->user(), $company->id, 'legal_hold', 'legal_hold', $on ? 'off' : 'on', $on ? 'on' : 'off', $data['reason']);

        return redirect()->to(route('platform.company.show', $company).'#controls')->with('saved', __($on ? 'platform.hold.on' : 'platform.hold.off'));
    }

    public function domainStore(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('shape');
        $request->merge(['host' => mb_strtolower(trim(PhoneInput::posted($request, 'host')))]);
        $data = $request->validate(['host' => ['required', 'string', 'max:191', 'regex:/^(?!-)[a-z0-9-]+(\.[a-z0-9-]+)+$/', 'unique:company_domains,host']]);
        DB::table('company_domains')->insert(['company_id' => $company->id, 'host' => $data['host'], 'token' => Str::random(32), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        PlatformEvent::write($request->user(), $company->id, 'domain', $data['host'], null, 'pending');

        return redirect()->to(route('platform.company.show', $company).'#controls');
    }

    /** ⓘ DNS-এ `_managio-verify.<host>` TXT = টোকেন থাকলে যাচাই হলো; SSL আর সার্ভারে ঠিকানা বসানো হাতে (সেটিং দেখায়) */
    public function domainVerify(Request $request, Company $company, int $domain): RedirectResponse
    {
        $this->authorizePlatform('shape');
        $row = DB::table('company_domains')->where('id', $domain)->where('company_id', $company->id)->first();
        abort_if($row === null, 404);
        $records = @dns_get_record('_managio-verify.'.$row->host, DNS_TXT) ?: [];
        $ok = collect($records)->contains(fn ($r) => trim((string) ($r['txt'] ?? '')) === $row->token);
        DB::table('company_domains')->where('id', $domain)->update(['status' => $ok ? 'verified' : 'failed', 'verified_at' => $ok ? now() : null, 'last_check' => $ok ? 'TXT ok' : 'TXT not found ('.count($records).')', 'updated_at' => now()]);
        PlatformEvent::write($request->user(), $company->id, 'domain', $row->host, $row->status, $ok ? 'verified' : 'failed');

        return redirect()->to(route('platform.company.show', $company).'#controls');
    }

    public function domainRemove(Request $request, Company $company, int $domain): RedirectResponse
    {
        $this->authorizePlatform('shape');
        $host = DB::table('company_domains')->where('id', $domain)->where('company_id', $company->id)->value('host');
        abort_if($host === null, 404);
        DB::table('company_domains')->where('id', $domain)->delete();
        PlatformEvent::write($request->user(), $company->id, 'domain', (string) $host, 'set', 'removed');

        return redirect()->to(route('platform.company.show', $company).'#controls');
    }

    public function contractStore(Request $request, Company $company): RedirectResponse
    {
        $this->authorizePlatform('plans');
        $data = $request->validate([
            'sla' => ['required', Rule::in(['standard', 'priority', 'enterprise'])],
            'response_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'uptime_percent' => ['nullable', 'decimal:0,2', 'min:90', 'max:100'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:starts_on'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        DB::table('platform_contracts')->insert($data + ['company_id' => $company->id, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        PlatformEvent::write($request->user(), $company->id, 'contract', $data['sla'], null, $data['response_hours'].'h · '.$data['starts_on'].' → '.($data['ends_on'] ?? '∞'));

        return redirect()->to(route('platform.company.show', $company).'#controls')->with('saved', __('platform.sla.saved'));
    }
}
