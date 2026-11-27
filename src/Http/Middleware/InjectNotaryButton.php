<?php

namespace Dennisbusk\DebugNotary\Http\Middleware;

use Closure;
use Dennisbusk\DebugNotary\Support\DebugNotaryAccess;
use Illuminate\Http\Request;

class InjectNotaryButton
{
    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $prefix = trim(config('debug-notary.route_prefix', config('debug-notary.prefix', 'laravel-debug-notary')), '/');
        $path = trim($request->getPathInfo(), '/');

        // 1. Quick checks based on the request alone
        if (! config('debug-notary.enabled')
            || ! config('debug-notary.notary_log', true)
            || $request->ajax()
            || $request->isXmlHttpRequest()
            || $request->wantsJson()
            || $request->hasHeader('X-Livewire')
            || str_contains($path, 'livewire')
            || ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix.'/')))
        ) {
            return $next($request);
        }

        $response = $next($request);

        try {
            if (! DebugNotaryAccess::allows()) {
                return $response;
            }
        } catch (\Throwable) {
            return $response;
        }

        // Check if it's a Response instance and if it's HTML
        if (! method_exists($response, 'getContent') || ! str_contains($response->headers->get('Content-Type', ''), 'text/html')) {
            return $response;
        }

        $content = $response->getContent();

        if (! is_string($content)) {
            return $response;
        }

        try {
            $view = view('debug-notary::components.notary-button')->render();
        } catch (\Exception $e) {
            return $response;
        }

        // Find position before </body>
        $pos = strripos($content, '</body>');

        if ($pos !== false) {
            $newContent = substr($content, 0, $pos).$view.substr($content, $pos);
        } else {
            $newContent = $content.$view;
        }

        $response->setContent($newContent);

        return $response;
    }
}
