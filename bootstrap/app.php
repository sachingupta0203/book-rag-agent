<?php

use App\Http\Middleware\BasicAuth;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: BasicAuth::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A file bigger than PHP's post_max_size arrives as an empty request. Explain it instead of a 413 page.
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            return redirect()->back()->with('error', 'That file is larger than PHP allows ('.ini_get('post_max_size').' per request). Start the server with composer serve, or raise upload_max_filesize and post_max_size.');
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
