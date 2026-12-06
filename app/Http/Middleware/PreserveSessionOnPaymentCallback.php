<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreserveSessionOnPaymentCallback
{
    /**
     * Prevent cross-site payment gateway POST callbacks from overwriting the
     * user's existing authenticated session cookie with a blank guest session
     * when the browser omits SameSite=Lax cookies on the incoming POST request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->is('payment/success', 'payment/fail', 'payment/cancel', 'payment/ipn')) {
            return $next($request);
        }

        $cookieName = (string) config('session.cookie', 'laravel-session');
        $hadSessionCookie = $request->cookies->has($cookieName);

        /** @var Response $response */
        $response = $next($request);

        if (!$hadSessionCookie) {
            $response->headers->removeCookie(
                $cookieName,
                config('session.path', '/'),
                config('session.domain')
            );

            if ($request->hasSession()) {
                try {
                    $guestSessionId = $request->session()->getId();
                    if ($guestSessionId !== '') {
                        $request->session()->getHandler()->destroy($guestSessionId);
                    }
                } catch (\Throwable) {
                    // Non-blocking cleanup for throwaway guest session
                }
            }
        }

        return $response;
    }
}
