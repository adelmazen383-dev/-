<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SuspiciousActivityMonitor
{
    /**
     * Sensitive input keys that MUST NEVER be logged in plain text.
     */
    protected array $redactedKeys = [
        'password',
        'password_confirmation',
        'current_password',
        'smtp_password',
        '_token',
        'signature',
    ];

    /**
     * Payload / URI patterns indicating SQLi, XSS, RCE, traversal, or sensitive-file probing.
     */
    protected array $suspiciousPatterns = [
        '/<script\b/i',
        '/javascript\s*:/i',
        '/union\s+(all\s+)?select/i',
        '/drop\s+table/i',
        '/insert\s+into\s+/i',
        '/information_schema/i',
        '/sleep\s*\(\s*\d+\s*\)/i',
        '/benchmark\s*\(/i',
        '/exec\s*\(/i',
        '/\.\.\//i',
        '/\.\.%2f/i',
        '/etc\/passwd/i',
        '/cmd\.exe/i',
        '/powershell/i',
        '/base64_decode\s*\(/i',
        '/eval\s*\(/i',
        '/\bphpinfo\b/i',
        '/\bwget\b.*http/i',
        '/\bcurl\b.*http/i',
    ];

    /**
     * Sensitive paths frequently probed by automated bots / vulnerability scanners.
     */
    protected array $blockedPathPatterns = [
        '/^\/?\.env(\.|$)/i',
        '/^\/?\.git(\/|$)/i',
        '/^\/?\.htaccess$/i',
        '/^\/?composer\.(json|lock)$/i',
        '/^\/?phpunit\.xml$/i',
        '/^\/?wp-(login|admin|content|includes)/i',
        '/^\/?xmlrpc\.php$/i',
        '/^\/?phpmyadmin/i',
        '/^\/?vendor\/phpunit/i',
        '/^\/?storage\/logs/i',
    ];

    /**
     * Known offensive scanner User-Agents.
     */
    protected array $scannerAgents = [
        'sqlmap',
        'nikto',
        'acunetix',
        'nuclei',
        'wpscan',
        'masscan',
        'dirbuster',
        'gobuster',
        'nessus',
        'openvas',
    ];

    public function handle(Request $request, Closure $next)
    {
        $ip = (string) $request->ip();
        $cacheKey = "suspicious_ip_{$ip}";

        // 1. Reject already-banned IPs immediately
        if (Cache::get("blocked_ip_{$ip}")) {
            Log::channel('security')->warning('BLOCKED_IP_ACCESS_ATTEMPT', [
                'ip'  => $ip,
                'url' => $request->fullUrl(),
            ]);
            abort(403, 'تم حظر هذا الطلب.');
        }

        $path = '/' . ltrim($request->path(), '/');
        $rawUri = (string) $request->getRequestUri();
        $decodedUri = rawurldecode($rawUri);
        $userAgent = strtolower((string) $request->userAgent());

        $reason = null;

        // 2. Check scanner User-Agents
        foreach ($this->scannerAgents as $agent) {
            if ($userAgent !== '' && str_contains($userAgent, $agent)) {
                $reason = 'scanner_user_agent:' . $agent;
                break;
            }
        }

        // 3. Check sensitive file probe paths
        if ($reason === null) {
            foreach ($this->blockedPathPatterns as $pattern) {
                if (preg_match($pattern, $path) || preg_match($pattern, $decodedUri)) {
                    $reason = 'sensitive_path_probe';
                    break;
                }
            }
        }

        // 4. Inspect redacted input + URI for injection / traversal signatures
        $safePayload = $request->except($this->redactedKeys);
        $requestData = json_encode($safePayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            . ' ' . $rawUri . ' ' . $decodedUri;

        if ($reason === null) {
            foreach ($this->suspiciousPatterns as $pattern) {
                if (preg_match($pattern, $requestData)) {
                    $reason = 'payload_pattern_match';
                    break;
                }
            }
        }

        if ($reason !== null) {
            $attempts = ((int) Cache::get($cacheKey, 0)) + 1;
            Cache::put($cacheKey, $attempts, now()->addHours(24));

            Log::channel('security')->warning('SUSPICIOUS_REQUEST_DETECTED', [
                'reason'   => $reason,
                'ip'       => $ip,
                'method'   => $request->method(),
                'path'     => $path,
                'ua'       => substr((string) $request->userAgent(), 0, 180),
                'payload'  => substr($requestData, 0, 400),
                'user_id'  => auth('web')->id(),
                'attempts' => $attempts,
            ]);

            if ($attempts >= 5) {
                Cache::put("blocked_ip_{$ip}", true, now()->addHours(24));
                Log::channel('security')->critical('IP_AUTO_BLOCKED', [
                    'ip'       => $ip,
                    'attempts' => $attempts,
                    'reason'   => $reason,
                ]);
                abort(403, 'تم حظر هذا الطلب.');
            }

            if ($reason === 'sensitive_path_probe' || str_starts_with($reason, 'scanner_user_agent')) {
                abort(403, 'غير مصرح بالوصول.');
            }

            abort(400, 'طلب غير صالح.');
        }

        return $next($request);
    }
}
