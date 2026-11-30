<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TrafficPage;
use App\Models\TrafficVisitor;
use App\Support\VisitorDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class VisitController extends Controller
{
    /** Parts of the website that are not counted: the dashboard, and staff profiles whose address holds a code. */
    private const NOT_COUNTED = ['/admin', '/api', '/staff'];

    /**
     * The website's server reports that a visitor opened a page. It names the visitor's address and browser in
     * headers, which are used for the day's totals and not stored.
     */
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:255', 'starts_with:/'],
            'source' => ['nullable', 'string', 'max:100'],
        ]);

        $agent = (string) $request->header('X-Visitor-Agent', '');
        $path = rtrim((string) strtok($data['path'], '?#'), '/') ?: '/';

        if (VisitorDevice::isAutomated($agent) || $this->isNotCounted($path)) {
            return response()->noContent();
        }

        TrafficPage::count($path);
        TrafficVisitor::count(
            (string) ($request->header('X-Visitor-Ip') ?: $request->ip()),
            $agent,
            VisitorDevice::device($agent),
            VisitorDevice::browser($agent),
            $this->source($data['source'] ?? null),
        );

        return response()->noContent();
    }

    private function isNotCounted(string $path): bool
    {
        foreach (self::NOT_COUNTED as $prefix) {
            if ($path === $prefix || str_starts_with($path, "{$prefix}/")) {
                return true;
            }
        }

        return false;
    }

    /** The name of the website a visitor came from ("google.com"), or "Direct" without a usable one. */
    private function source(?string $host): string
    {
        $host = preg_replace('/^www\./', '', strtolower(trim((string) $host)));

        return preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', (string) $host) === 1 ? (string) $host : 'Direct';
    }
}
