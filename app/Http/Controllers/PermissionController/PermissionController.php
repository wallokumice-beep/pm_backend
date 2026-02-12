<?php
namespace App\Http\Controllers\PermissionController;

use App\Http\Controllers\Controller;
use App\Models\ApplicationModels\ApplicationUsers;
use Illuminate\Support\Facades\DB;

class PermissionController extends Controller
{
    public function checkUserAccess($userId)
    {
        // Step 1: Get user's organization_id
        $user = DB::table('organization_users')
            ->where('organization_user_id', $userId)
            ->first();

        if (!$user) {
            return response()->json([
                'user_id' => $userId,
                'allowed_actions' => [],
                'message' => 'User not found'
            ], 404);
        }

        $organizationId = $user->organization_id;

        // Step 2: Get all actions (id => code) for this organization
        $allActions = DB::table('application_module_actions')
            ->pluck('module_action_code', 'application_module_action_id');

        // Step 3: Get active role IDs for the user
        $roleIds = DB::table('organization_user_role_assignments')
            ->where('organization_user_id', $userId)
            ->where('is_active', 1)
            ->pluck('application_user_role_id');

        if ($roleIds->isEmpty()) {
            return response()->json([
                'user_id' => $userId,
                'organization_id' => $organizationId,
                'allowed_actions' => [],
                'message' => 'User has no active roles'
            ]);
        }

        // Step 4: Get allowed permission action IDs filtered by organization
        $allowedActionIds = DB::table('application_user_role_permissions')
            ->whereIn('application_user_role_id', $roleIds)
            ->where('permission_allowed', 1)
            ->where('organization_id', $organizationId) // Filter by organization
            ->pluck('application_module_action_id')
            ->unique();

        // Step 5: Map IDs to action codes
        $allowedActionCodes = $allowedActionIds
            ->map(function ($actionId) use ($allActions) {
                return $allActions[$actionId] ?? null;
            })
            ->filter() // remove nulls
            ->values(); // reset keys

        return response()->json([
            'user_id' => $userId,
            'organization_id' => $organizationId,
            'allowed_actions' => $allowedActionCodes
        ]);
    }
}