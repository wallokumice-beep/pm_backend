<?php

namespace App\Http\Middleware;

use App\Models\RequestLog;
use Closure;
use Illuminate\Http\Request;

class LogRequests
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     * 
     * 
     * 
     * 
     */

    private function getTimeBuckets($ip, $currentBody)
{
    $now = now();

    $logs = \App\Models\RequestLog::where('ip_address', $ip)
        ->where('request_body', $currentBody)
        ->whereDate('created_at', today())
        ->get();

    return [
        '1_min'  => $logs->where('created_at', '>=', $now->copy()->subMinutes(1))->count(),
        '5_min'  => $logs->where('created_at', '>=', $now->copy()->subMinutes(5))->count(),
        '15_min' => $logs->where('created_at', '>=', $now->copy()->subMinutes(15))->count(),
        '30_min' => $logs->where('created_at', '>=', $now->copy()->subMinutes(30))->count(),
        '1_hr'   => $logs->where('created_at', '>=', $now->copy()->subHour())->count(),
    ];
}






 public function handle($request, Closure $next)
{
    $response = $next($request);

    try {
        $ip = $request->ip();
        $url = $request->fullUrl();
        $method = $request->method();
        $userAgent = $request->userAgent();
        $userId = auth()->id();

        $currentBody = json_encode($request->all(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Find entry for same IP + same body today
        $log = RequestLog::where('ip_address', $ip)
            ->where('request_body', $currentBody)
            ->whereDate('created_at', today())
            ->first();

        // Calculate time buckets
        $timeBuckets = $this->getTimeBuckets($ip, $currentBody);

        if ($log) {
            // UPDATE existing entry
            $log->update([
                'user_id' => $userId,
                'url' => $url,
                'method' => $method,
                'user_agent' => $userAgent,
                'total_requests_today' => $log->total_requests_today + 1,
                'time_buckets' => json_encode($timeBuckets),
            ]);
        } else {
            // INSERT new entry
            RequestLog::create([
                'user_id' => $userId,
                'ip_address' => $ip,
                'method' => $method,
                'url' => $url,
                'request_body' => $currentBody,
                'user_agent' => $userAgent,
                'total_requests_today' => 1,
                'time_buckets' => json_encode($timeBuckets),
            ]);
        }

    } catch (\Exception $e) {
        // ignore errors
    }

    return $response;
}

}
