<?php

namespace App\Support;

use App\Models\SecurityAuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class SecurityAudit
{
    public function record(string $event, ?Request $request = null, ?User $user = null, array $details = [], ?string $account = null): void
    {
        try {
            $request ??= request();
            if (in_array($event, ['access_denied', 'application_error'], true)) {
                $key = 'security-audit:'.hash('sha256', implode('|', [
                    $event, (string) $request->ip(), (string) $request->route()?->getName(), $request->method(),
                ]));
                try {
                    if (! Cache::add($key, true, now()->addMinute())) return;
                } catch (Throwable) {
                    // Keep the audit attempt even when the cache backend is unavailable.
                }
            }

            SecurityAuditLog::create([
                'user_id' => $user?->getKey(),
                'event_type' => Str::limit($event, 48, ''),
                'account_hint' => $account ? Str::limit($this->maskAccount($account), 190, '') : null,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
                'route_name' => Str::limit((string) $request->route()?->getName(), 180, ''),
                'http_method' => Str::limit($request->method(), 12, ''),
                'path' => Str::limit($request->path(), 500, ''),
                'details' => $details ?: null,
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // Audit failures must not prevent sign-in, sign-out, or error handling.
        }
    }

    public function maskAccount(string $account): string
    {
        $account = trim($account);
        if (! str_contains($account, '@')) return Str::mask($account, '*', 1, max(0, mb_strlen($account) - 2));

        [$name, $domain] = explode('@', $account, 2);
        $visible = mb_substr($name, 0, 1);

        return $visible.str_repeat('*', max(2, min(8, mb_strlen($name) - 1))).'@'.$domain;
    }
}
