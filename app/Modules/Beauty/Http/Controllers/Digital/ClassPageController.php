<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Digital;

use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Services\Digital\BookingCatalog;
use App\Modules\Beauty\Services\Digital\CustomerPortal;
use App\Modules\Beauty\Services\Digital\WebClasses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Beauty plan row 10 online - one class on the brand's site: the seats left, name + phone, the code, the seat
 * ([[WebClasses]] -> ClassSeats::seat). Behind the brand door like every booking page; the proved seat opens on the same
 * "your booking" page as a web time (deposit link included).
 */
final class ClassPageController extends Controller
{
    private const TICKET = 'beauty.web.class_ticket';

    public function __construct(private readonly BookingCatalog $catalog, private readonly WebClasses $classes) {}

    public function show(Request $request, string $brand, string $branch, string $class): View
    {
        [$b, $row, $offer] = $this->classOf($request, $branch, $class);

        return view('beauty::digital.class', [
            'brand' => $b, 'branch' => $row['branch'], 'profile' => $row['profile'], 'offer' => $offer,
            'asked' => $request->session()->has(self::TICKET.'.'.$class),
            'policy' => ['window' => (int) ($row['profile']->cancel_window_min ?? 240)],
        ]);
    }

    public function ask(Request $request, string $brand, string $branch, string $class): RedirectResponse
    {
        [$b, $row, $offer] = $this->classOf($request, $branch, $class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'website' => ['nullable', 'max:0'],
            'policy' => ['accepted'],
        ], ['policy.accepted' => __('beauty::booking.refuse.policy')]);

        $ticket = $this->classes->ask($offer['class'], $data['name'], $data['phone']);
        $request->session()->put(self::TICKET.'.'.$class, $ticket);

        return redirect()->route('beauty.public.class', [$b->booking_slug, $row['branch']->public_id, $class]);
    }

    public function prove(Request $request, string $brand, string $branch, string $class): RedirectResponse
    {
        [$b, $row, $offer] = $this->classOf($request, $branch, $class);
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']]);
        $ticket = $request->session()->get(self::TICKET.'.'.$class);
        abort_unless(is_string($ticket), 404);

        [$seat, $token] = $this->classes->prove($offer['class'], $ticket, $data['code']);
        $request->session()->forget(self::TICKET.'.'.$class);

        // the same browser-held booking as a web time: the booking page, the portal without a second code, the deposit link
        $mine = (array) $request->session()->get(BookingPageController::MINE, []);
        $request->session()->put(BookingPageController::MINE, array_values(array_unique([...$mine, (string) $seat->public_id])));
        app(CustomerPortal::class)->signIn($request, (int) $seat->customer_id);
        if ($token !== null) {
            $request->session()->put(BookingPageController::PAY.'.'.$seat->public_id, $token);
        }

        return redirect()->route('beauty.public.book.booking', [$b->booking_slug, $row['branch']->public_id, $seat->public_id]);
    }

    /** @return array{0: Brand, 1: array<string, mixed>, 2: array<string, mixed>} */
    private function classOf(Request $request, string $branch, string $class): array
    {
        /** @var Brand $b */
        $b = $request->attributes->get('beauty_brand');
        $row = preg_match('/^[0-9a-f-]{36}$/i', $branch) === 1 ? $this->catalog->branch($b, $branch) : null;
        abort_if($row === null || preg_match('/^[0-9a-f-]{36}$/i', $class) !== 1, 404);
        $offer = $this->classes->offered($row['profile'], $class);
        abort_if($offer === null, 404);

        return [$b, $row, $offer];
    }
}
