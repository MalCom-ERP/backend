<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class AuditLogService
{
    public static function record(
        string $module,
        string $action,
        string $summary,
        array $context = []
    ): void {
        try {
            if (!Schema::hasTable('activity_logs')) {
                return;
            }

            $user = $context['user'] ?? Auth::user();
            $request = null;
            if (app()->bound('request')) {
                $candidate = app('request');
                if ($candidate instanceof Request) {
                    $request = $candidate;
                }
            }

            $boutiqueId = $context['boutique_id']
                ?? ($request ? ($request->header('X-Boutique-ID') ?: $request->input('boutique_id')) : null)
                ?? $user?->boutique_id;

            ActivityLog::create([
                'boutique_id' => is_numeric($boutiqueId) ? (int) $boutiqueId : null,
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? ($context['user_name'] ?? 'Système'),
                'user_role' => $user?->role ?? ($context['user_role'] ?? 'system'),
                'module' => mb_substr($module, 0, 50),
                'action' => mb_substr($action, 0, 60),
                'entity_type' => isset($context['entity_type']) ? mb_substr((string) $context['entity_type'], 0, 80) : null,
                'entity_id' => isset($context['entity_id']) && is_numeric($context['entity_id']) ? (int) $context['entity_id'] : null,
                'summary' => mb_substr($summary, 0, 500),
                'old_values' => $context['old_values'] ?? null,
                'new_values' => $context['new_values'] ?? null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Ne jamais casser une opération métier si l'audit échoue
        }
    }
}
