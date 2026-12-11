<x-admin-layout title="Security activity">
    <div class="admin-content">
        <div class="admin-page-heading">
            <div><p class="admin-eyebrow">Sign-ins and access</p><h1>Security activity</h1><p>Review recent sign-ins, access decisions, and application errors.</p></div>
            <span class="admin-role-badge">Super admin</span>
        </div>
        <section class="admin-form-card dashboard-panel" aria-labelledby="security-audit-title">
            <div class="dashboard-panel-heading"><div><h2 id="security-audit-title">Audit records</h2></div><span>{{ $logs->total() }} total records</span></div>
            <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>When</th><th>Activity</th><th>Account</th><th>IP address</th><th>Page</th><th>Details</th></tr></thead><tbody>
                @forelse($logs as $log)
                    <tr>
                        <td data-label="When">{{ $log->created_at?->timezone('Africa/Kampala')->format('d M Y, H:i') }}</td>
                        <td data-label="Activity">{{ str($log->event_type)->replace('_', ' ')->title() }}</td>
                        <td data-label="Account">{{ $log->user?->name ?: ($log->account_hint ?: '—') }}</td>
                        <td data-label="IP address">{{ $log->ip_address ?: '—' }}</td>
                        <td data-label="Page">{{ $log->route_name ?: $log->path ?: '—' }}</td>
                        <td data-label="Details">{{ data_get($log->details, 'exception_type', '—') }}@if(data_get($log->details, 'reference')) <small>Ref {{ data_get($log->details, 'reference') }}</small>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6">No security events have been recorded yet.</td></tr>
                @endforelse
            </tbody></table></div>
            <p class="admin-help">Passwords and raw error messages are never included. Failed email addresses are masked.</p>
            <div class="admin-pagination">{{ $logs->links() }}</div>
        </section>
    </div>
</x-admin-layout>
