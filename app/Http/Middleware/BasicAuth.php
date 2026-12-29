<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One shared username and password for the whole site, set in .env.
 * Off when APP_BASIC_AUTH_USER is empty. Enough for a home or office server;
 * put it behind HTTPS (or a VPN) if it is reachable from the internet.
 */
class BasicAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = (string) config('rag.basic_auth.user');
        $password = (string) config('rag.basic_auth.password');

        if ($user === '' || $request->is('up')) {
            return $next($request);
        }

        if (hash_equals($user, (string) $request->getUser()) && hash_equals($password, (string) $request->getPassword())) {
            return $next($request);
        }

        return response('Sign in required.', 401, ['WWW-Authenticate' => 'Basic realm="Book Q&A agent", charset="UTF-8"']);
    }
}
