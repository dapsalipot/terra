<?php

namespace App\Http\Middleware;

use App\Models\Visit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts who opens the site: one anonymous code a day for each browser, and the pages it looked at (see Visit).
 *
 * It works in terminate(), after the page has been sent, so it never slows one down, and a failure here is reported and never shown.
 * Only a real person's page is counted: a successful GET that answered with HTML, not a Livewire update, not the admin area, not a
 * crawler, a link preview or a prefetch, and not staff looking at their own site.
 */
class TrackVisit
{
    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|pingdom|uptime|monitor|curl|wget|python|java|go-http|httpclient|scrapy/i';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $this->counts($request, $response)) {
            return;
        }

        try {
            Visit::record($request->ip() ?? '', (string) $request->userAgent(), $request->user()?->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function counts(Request $request, Response $response): bool
    {
        $agent = (string) $request->userAgent();

        return $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $request->hasHeader('X-Livewire')
            && ! $request->is('admin', 'admin/*', 'livewire*', 'dev/*', 'up')
            && ! in_array(strtolower((string) ($request->header('Purpose') ?? $request->header('Sec-Purpose'))), ['prefetch', 'prefetch;prerender'], true)
            && $agent !== ''
            && ! preg_match(self::BOTS, $agent)
            && ! $request->user()?->isAdmin();
    }
}
