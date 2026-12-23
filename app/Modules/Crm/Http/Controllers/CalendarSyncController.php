<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\CalendarLink;
use App\Modules\Crm\Services\CalendarSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * "আমার দিন" নিজের Google/Outlook ক্যালেন্ডারে — জোড়া, ফেরত আসা, বন্ধ ([[CalendarSync]])।
 *
 * ⛔ প্রত্যেকে কেবল নিজের ক্যালেন্ডার জোড়েন; state সেশনে, একবারই চলে (অন্যের ফেরত-লিংক দিয়ে কারো ক্যালেন্ডার জোড়া যায় না)।
 */
final class CalendarSyncController extends Controller implements HasMiddleware
{
    private const STATE = 'crm_calendar_state';

    public function __construct(private readonly CalendarSync $sync) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.activity.view')];
    }

    public function go(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, CalendarSync::PROVIDERS, true), 404);
        if (! $this->sync->configured($provider)) {
            return redirect()->route('crm.activity.index')->with('failed', __('crm::activity.sync_not_set'));
        }
        $state = Str::random(40);
        $request->session()->put(self::STATE, ['state' => $state, 'provider' => $provider, 'company' => (int) CompanyContext::id()]);

        return redirect()->away($this->sync->authUrl($provider, $state, route('crm.calendar_sync.back', $provider)));
    }

    public function back(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, CalendarSync::PROVIDERS, true), 404);
        $kept = (array) $request->session()->pull(self::STATE, []);
        $ok = ($kept['provider'] ?? null) === $provider && is_string($request->query('state'))
            && hash_equals((string) ($kept['state'] ?? ''), PhoneInput::text($request, 'state'))
            && (int) ($kept['company'] ?? 0) === (int) CompanyContext::id();
        if (! $ok || ! is_string($request->query('code')) || $request->query('code') === '') {
            return redirect()->route('crm.activity.index')->with('failed', __('crm::activity.sync_refused'));
        }

        try {
            $this->sync->finish($provider, PhoneInput::text($request, 'code'), (int) CompanyContext::id(), (int) $request->user()->id,
                route('crm.calendar_sync.back', $provider));
        } catch (InvalidArgumentException) {
            return redirect()->route('crm.activity.index')->with('failed', __('crm::activity.sync_refused'));
        }

        return redirect()->route('crm.activity.index')->with('saved', __('crm::activity.sync_joined'));
    }

    public function stop(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, CalendarSync::PROVIDERS, true), 404);
        $link = CalendarLink::query()->where('user_id', $request->user()->id)->where('provider', $provider)->first();
        if ($link !== null) {
            $this->sync->stop($link);
        }

        return back()->with('saved', __('crm::activity.sync_stopped'));
    }
}
