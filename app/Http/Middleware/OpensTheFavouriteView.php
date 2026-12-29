<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Support\CompanyContext;
use App\Core\Support\ScreenAddress;
use App\Models\SavedView;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ শুরুর দৃশ্যটা সত্যিই শুরুতে খোলে (অডিট C-05, ৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে তারাটা কেবল রাখা হত: পর্দা বলত *"পর্দাটা খুললেই এটা দেখাও"* আর *"এখন থেকে পর্দাটা … দিয়ে খুলবে"*, অথচ
 * `is_default` কেউ পড়ত না — মেনু থেকে খুললে প্রতিবার ছাঁকনিহীন তালিকাই আসত।
 *
 * ── ⓘ কখন **নয়** ────────────────────────────────────────────────────
 * · ঠিকানায় কোনো ছাঁকনি থাকলে — মানুষ বা লিংক নিজেই বলেছে কী দেখাতে হবে।
 * · একই পর্দা থেকে এলে — "সব সারি" আর "ছাঁকনি মুছে সব দেখুন" এই ছাঁকনিহীন ঠিকানাই, ওগুলো যেন কাজ করে।
 * · কোনো কাজ সেরে ফিরলে (বার্তা সাথে) — এইমাত্র বানানো সারিটা শুরুর দৃশ্যের ছাঁকনিতে লুকিয়ে যেত।
 * · পাতার ভিতরের ডাকে (তালিকা বদল, তাজা তথ্য) — কেবল গোটা পাতা খোলায়।
 */
final class OpensTheFavouriteView
{
    public function handle(Request $request, Closure $next): Response
    {
        $url = $this->favourite($request);

        return $url === null ? $next($request) : redirect()->to($url);
    }

    private function favourite(Request $request): ?string
    {
        $user = $request->user();

        if (! $request->isMethod('GET') || $user === null || $request->query->count() > 0 || CompanyContext::id() === null) {
            return null;
        }

        $name = (string) $request->route()?->getName();

        if (! str_ends_with($name, '.index') && ! str_ends_with($name, 'report.show')) {
            return null;
        }

        if ($request->ajax() || $request->expectsJson() || $request->headers->get('Sec-Fetch-Dest', 'document') !== 'document') {
            return null;
        }

        if ($this->cameFromHere($request) || (array) $request->session()->get('_flash.old', []) !== []) {
            return null;
        }

        $screen = ScreenAddress::of($request->route());

        if ($screen === null) {
            return null;
        }

        $query = SavedView::query()
            ->where('user_id', $user->getAuthIdentifier())
            ->where('screen', $screen)
            ->where('is_default', true)
            ->value('query');

        return is_string($query) && trim($query, '?& ') !== '' ? ScreenAddress::url($screen, $query) : null;
    }

    private function cameFromHere(Request $request): bool
    {
        $path = parse_url((string) $request->headers->get('referer', ''), PHP_URL_PATH);

        return is_string($path) && rtrim($path, '/') === rtrim($request->getBaseUrl().$request->getPathInfo(), '/');
    }
}
