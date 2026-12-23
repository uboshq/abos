<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Platform\Models\CompanyWebhook;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Platform\Models\PlatformViewGrant;
use App\Core\Services\MenuBuilder;
use App\Core\Services\Ownership;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Jobs\SendCompanyWebhook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * ⭐ কোম্পানির নিজের "সংযোগ" পাতা (১৬ ডিসেম্বর ২০২৬) — API চাবি, webhook, SCIM, আর সাপোর্টের দেখার অনুরোধ।
 * ⛔ কেবল ঐ কোম্পানির সুপার অ্যাডমিন — চাবি মানে কোম্পানির সব তথ্য পড়ার পথ।
 */
final class CompanyIntegrationsController extends Controller
{
    public function index(Request $request, MenuBuilder $menu): View
    {
        $companyId = $this->guard($request);
        $hookIds = CompanyWebhook::query()->where('company_id', $companyId)->pluck('id');

        return view('platform.integrations', [
            'menu' => $menu->forUser($request->user()),
            'keys' => CompanyApiKey::query()->where('company_id', $companyId)->latest('id')->get(),
            'hooks' => CompanyWebhook::query()->where('company_id', $companyId)->latest('id')->get(),
            'sends' => DB::table('company_webhook_sends')->whereIn('company_webhook_id', $hookIds)->latest('id')->limit(20)->get(),
            'grants' => PlatformViewGrant::query()->with('asker')->where('company_id', $companyId)->latest('id')->limit(10)->get(),
            'plain' => session('plain_key'),
            'secret' => session('hook_secret'),
        ]);
    }

    public function keyStore(Request $request): RedirectResponse
    {
        $companyId = $this->guard($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['in:'.implode(',', CompanyApiKey::SCOPES)],
        ]);

        [$key, $plain] = CompanyApiKey::issue($companyId, $data['name'], $data['scopes'], $request->user()->id);
        PlatformEvent::write($request->user(), $companyId, 'api_key', 'issue', null, $key->prefix.'… '.implode(',', $key->scopes));

        // ⛔ আসল লেখা একবারই — পরের পাতায় আর পাওয়া যায় না
        return back()->with('plain_key', $plain);
    }

    public function keyRevoke(Request $request, CompanyApiKey $key): RedirectResponse
    {
        $companyId = $this->guard($request);
        abort_unless((int) $key->company_id === $companyId, 404);

        $key->forceFill(['revoked_at' => now()])->save();
        PlatformEvent::write($request->user(), $companyId, 'api_key', 'revoke', $key->prefix.'…', null);

        return back()->with('status', __('platform.int.revoked'));
    }

    public function hookStore(Request $request): RedirectResponse
    {
        $companyId = $this->guard($request);
        $data = $request->validate([
            'url' => ['required', 'url:https', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['in:'.implode(',', CompanyWebhook::EVENTS)],
        ]);

        // ⛔ ভিতরের ঠিকানায় পাঠানো নয় (SSRF) — পাঠানোর একই নিয়ম: শুধু https, ঠিকানায় লগইন নয়, নাম মেলে আর সব IP সাধারণ
        abort_if(CompanyWebhook::pinnedAddress((string) $data['url']) === null, 422, __('platform.int.private_url'));

        $secret = 'whsec_'.Str::random(32);
        CompanyWebhook::query()->create([
            'company_id' => $companyId, 'url' => $data['url'], 'secret' => $secret,
            'events' => array_values($data['events']), 'created_by' => $request->user()->id,
        ]);
        PlatformEvent::write($request->user(), $companyId, 'webhook', 'add', null, $data['url']);

        return back()->with('hook_secret', $secret);
    }

    public function hookToggle(Request $request, CompanyWebhook $hook): RedirectResponse
    {
        $companyId = $this->guard($request);
        abort_unless((int) $hook->company_id === $companyId, 404);

        $hook->forceFill(['is_active' => ! $hook->is_active, 'fails' => 0])->save();
        PlatformEvent::write($request->user(), $companyId, 'webhook', $hook->is_active ? 'on' : 'off', null, $hook->url);

        return back();
    }

    public function hookDelete(Request $request, CompanyWebhook $hook): RedirectResponse
    {
        $companyId = $this->guard($request);
        abort_unless((int) $hook->company_id === $companyId, 404);

        PlatformEvent::write($request->user(), $companyId, 'webhook', 'remove', $hook->url, null);
        $hook->delete();

        return back();
    }

    public function hookTest(Request $request, CompanyWebhook $hook): RedirectResponse
    {
        $companyId = $this->guard($request);
        abort_unless((int) $hook->company_id === $companyId, 404);

        SendCompanyWebhook::dispatch($hook->id, 'ping', ['message' => 'Managio webhook test']);

        return back()->with('status', __('platform.int.test_sent'));
    }

    private function guard(Request $request): int
    {
        $companyId = (int) CompanyContext::id();
        abort_unless($companyId > 0 && app(Ownership::class)->isOwnerIn($request->user(), $companyId), 403);

        return $companyId;
    }
}
