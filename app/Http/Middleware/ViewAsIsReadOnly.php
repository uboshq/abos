<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Platform\ViewAs;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ সাপোর্ট যখন কোম্পানির চোখে দেখছেন (১৬ ডিসেম্বর ২০২৬):
 *   ১. মেয়াদ শেষ বা সম্মতি তুলে নেওয়া → নিজে থেকে নিজের হিসাবে ফেরা;
 *   ২. ⛔ কেবল পড়া — GET/HEAD ছাড়া কিছু চলে না, শুধু "শেষ করুন" আর লগআউট।
 */
final class ViewAsIsReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! ViewAs::active($request)) {
            return $next($request);
        }

        if (! ViewAs::stillAllowed($request)) {
            ViewAs::end($request, 'expired');

            return redirect()->route('platform.index')->with('status', __('platform.va.expired'));
        }

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD') && ! $request->routeIs('platform.view_as.stop', 'logout')) {
            abort(403, __('platform.va.read_only'));
        }

        return $next($request);
    }
}
