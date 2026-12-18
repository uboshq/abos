<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Middleware;

use App\Modules\Beauty\Services\Digital\CustomerPortal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Beauty D4 - the customer's own pages: after the brand door ([[OpensTheBrandDoor]], which sets the company), a customer of this
 * company proved by a phone code in this session ([[CustomerPortal::who()]]); else to the sign-in page. The customer's id goes on
 * the request as `beauty_customer`; every row is then found by that id (another's booking = 404).
 */
final class RequiresTheProvedPhone
{
    public function __construct(private readonly CustomerPortal $portal) {}

    public function handle(Request $request, Closure $next): Response
    {
        $customerId = $this->portal->who($request);

        if ($customerId === null) {
            return redirect()->route('beauty.public.me.sign_in', $request->route('brand'));
        }

        $request->attributes->set('beauty_customer', $customerId);

        return $next($request);
    }
}
