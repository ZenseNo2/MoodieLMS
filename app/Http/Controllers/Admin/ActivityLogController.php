<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * FR-30: activity log of logins, submissions and admin actions.
 */
class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $action = $request->query('action');
        $search = trim((string) $request->query('q'));

        $logs = ActivityLog::query()
            ->with('user:id,name,nrp_nip')
            ->when($action, fn ($q) => $q->where('action', 'like', $action.'%'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('description', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('nrp_nip', 'like', "%{$search}%"))))
            ->latest('created_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $groups = ActivityLog::query()->selectRaw('action')->distinct()->pluck('action')
            ->map(fn ($a) => explode('.', $a)[0])->unique()->sort()->values();

        return view('admin.activity.index', compact('logs', 'action', 'search', 'groups'));
    }
}
