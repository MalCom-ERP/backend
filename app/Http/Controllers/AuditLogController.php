<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $role = strtolower(trim((string) ($user?->role ?? '')));

        if (!$user || !in_array($role, ['admin', 'admin1', 'super_admin', 'comptable'], true) && !$user->hasPermission('can_view_audit_logs')) {
            return response()->json([
                'message' => 'Accès refusé au journal d\'audit.',
            ], 403);
        }

        $boutiqueId = $request->header('X-Boutique-ID')
            ?: $request->header('x-boutique-id')
            ?: $request->input('boutique_id')
            ?: $user->boutique_id;

        if (!$boutiqueId || !is_numeric($boutiqueId)) {
            return response()->json([
                'message' => 'Boutique non identifiée.',
            ], 400);
        }

        $query = ActivityLog::where('boutique_id', (int) $boutiqueId)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($request->filled('module')) {
            $query->where('module', (string) $request->input('module'));
        }
        if ($request->filled('action')) {
            $query->where('action', (string) $request->input('action'));
        }
        if ($request->filled('user_id') && is_numeric($request->input('user_id'))) {
            $query->where('user_id', (int) $request->input('user_id'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', (string) $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', (string) $request->input('date_to'));
        }
        if ($request->filled('q')) {
            $q = trim((string) $request->input('q'));
            $query->where(function ($sub) use ($q) {
                $sub->where('summary', 'like', "%{$q}%")
                    ->orWhere('user_name', 'like', "%{$q}%")
                    ->orWhere('action', 'like', "%{$q}%")
                    ->orWhere('module', 'like', "%{$q}%");
            });
        }

        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));
        $paginated = $query->paginate($perPage);

        return response()->json($paginated, 200);
    }
}
