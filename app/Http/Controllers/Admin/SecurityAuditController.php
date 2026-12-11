<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityAuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecurityAuditController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        return view('admin.security-audit.index', [
            'logs' => SecurityAuditLog::with('user')->latest('created_at')->paginate(30)->withQueryString(),
        ]);
    }
}
