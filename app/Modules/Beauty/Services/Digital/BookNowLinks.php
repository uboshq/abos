<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Beauty digital D6 (19 Dec 2026) - "Book Now" on Facebook, Instagram, Google (Business Profile booking link), WhatsApp, a QR
 * card, and the widget on the salon's own website. Every link is the brand's own booking page with ?src=; the source rides in
 * the session to the booking (bw_appointments.web_source) so the owner sees which channel brings bookings.
 * The widget ([[public/beauty-book-widget.js]]) opens the pages in a window of their own, not a frame: the session cookie is
 * SameSite=Lax, a cross-site frame would lose it (the hold and the phone code need it), and no site has to be listed.
 */
final class BookNowLinks
{
    public const SOURCES = ['facebook', 'instagram', 'google', 'whatsapp', 'qr', 'widget', 'site', 'pwa'];

    public const SESSION_SOURCE = 'beauty.web_src';

    /** Remember where the visitor came from - the first known source wins until the booking */
    public function remember(Request $request): void
    {
        $src = $request->query('src');

        if (is_string($src) && in_array($src, self::SOURCES, true) && ! $request->session()->has(self::SESSION_SOURCE)) {
            $request->session()->put(self::SESSION_SOURCE, $src);
        }
    }

    /** Write the remembered source on the new booking, once, then forget it */
    public function stamp(Request $request, Appointment $appointment): void
    {
        $src = $request->session()->pull(self::SESSION_SOURCE);

        if (is_string($src) && in_array($src, self::SOURCES, true) && $appointment->web_source === null) {
            $appointment->forceFill(['web_source' => $src])->saveQuietly();
        }
    }

    /** @return array<string, string> source => the brand's booking link for it */
    public function links(Brand $brand): array
    {
        $out = [];
        foreach (self::SOURCES as $src) {
            $out[$src] = route('beauty.public.book', ['brand' => $brand->booking_slug, 'src' => $src]);
        }

        return $out;
    }

    /** The one line to paste on the salon's website (before </body>) */
    public function snippet(Brand $brand): string
    {
        return '<script src="'.asset('beauty-book-widget.js').'" data-abos-book="'.e((string) $brand->booking_slug).'" async></script>';
    }

    /**
     * Online bookings of the last days by source, per brand (the branches wearing it).
     *
     * @return array<string, int> source (or 'direct') => count
     */
    public function counts(Brand $brand, int $days = 30): array
    {
        $branchIds = DB::table('bw_branch_profiles')->where('company_id', $brand->company_id)->where('brand_id', $brand->id)->pluck('branch_id');

        $rows = Appointment::query()->whereIn('branch_id', $branchIds)->where('channel', 'web')
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw("COALESCE(web_source, 'direct') as src, COUNT(*) as n")->groupBy('src')->pluck('n', 'src');

        return $rows->map(fn ($n) => (int) $n)->all();
    }
}
