<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformRequest;
use App\Core\Platform\PlatformDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্রাহকের অনুরোধ — অনুমোদন দিলে কোম্পানি খোলে আর প্রথম অ্যাডমিনের আমন্ত্রণের লিংক আসে; ফেরত দিলে কারণ লাগে।
 */
final class PlatformRequestController extends PlatformController
{
    public function approve(Request $request, PlatformRequest $platformRequest, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('open');

        $data = $request->validate(['start' => ['required', Rule::in(['trial', 'active'])]]);

        // ⓘ সীমা বাড়ানোর অনুরোধ কোম্পানি খোলে না — ইমেইল দেখার আগেই 409 (কোম্পানির নিজের ইমেইল তো ব্যবহারকারীর তালিকায় থাকবেই)
        abort_if($platformRequest->source === 'raise', 409);

        // ⓘ ইমেইল গোটা ব্যবস্থায় অনন্য — নিবন্ধনের দরজার একই নিয়ম (Rule::unique), কারো তালিকা পড়া নয়
        if (! filled($platformRequest->email) || Validator::make(['email' => mb_strtolower((string) $platformRequest->email)], ['email' => [Rule::unique('users', 'email')]])->fails()) {
            throw ValidationException::withMessages(['request' => __('platform.request_email_taken')]);
        }

        $opened = $desk->approve($platformRequest, $data['start'], $request->user());

        return redirect()->route('platform.company.show', $opened['company'])->with('invite', $opened['invite']);
    }

    public function reject(Request $request, PlatformRequest $platformRequest, PlatformDesk $desk): RedirectResponse
    {
        $this->authorizePlatform('open');

        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $desk->reject($platformRequest, $data['note'], $request->user());

        return back()->with('saved', __('platform.request_rejected'));
    }
}
