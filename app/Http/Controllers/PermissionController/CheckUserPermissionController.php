<?php

namespace App\Http\Controllers\PermissionController;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class CheckUserPermissionController extends Controller
{
    public function checkPermissionAccess($organizationUserId)
    {
        // 1️⃣ Get organization + application user
        $orgUser = DB::table('organization_users')
            ->where('organization_user_id', $organizationUserId)
            ->first();

        if (!$orgUser) {
            return response()->json([
                'allowed_actions' => [],
                'message' => 'User not found'
            ], 404);
        }

        $organizationId   = $orgUser->organization_id;
        $applicationUserId = $orgUser->application_user_id;

        /**
         * 2️⃣ Get ALL module actions [id => code]
         */
        $allActions = DB::table('application_module_actions')
            ->pluck('module_action_code', 'application_module_action_id');
            
            
            // return $allActions;

        /**
         * 3️⃣ USER OVERRIDE PERMISSIONS (Highest Priority)
         * key => action_id , value => permission_allowed
         */
        $overridePermissions = DB::table('application_user_permission_overrides')
            ->where('application_user_id', $applicationUserId)
            ->where('organization_id', $organizationId)
            ->pluck('permission_allowed', 'application_module_action_id');
            
            // return $overridePermissions;

        /**
         * 4️⃣ ROLE IDS ASSIGNED TO USER
         */
        $roleIds = DB::table('organization_user_role_assignments')
            ->where('organization_user_id', $organizationUserId)
            ->where('is_active', 1)
            ->pluck('application_user_role_id');

        /**
         * 5️⃣ ROLE BASED PERMISSIONS
         */
         
        //  return $roleIds;
        $rolePermissions = collect();

        if ($roleIds->isNotEmpty()) {
            $rolePermissions = DB::table('application_user_role_permissions')
                ->whereIn('application_user_role_id', $roleIds)
                ->where('organization_id', $organizationId)
                ->pluck('permission_allowed', 'application_module_action_id');
        }

        /**
         * 6️⃣ FINAL PERMISSION RESOLUTION
         * Override > Role
         */
        $finalPermissions = [];

        foreach ($allActions as $actionId => $actionCode) {

            if ($overridePermissions->has($actionId)) {
                // override exists → use it
                if ($overridePermissions[$actionId] == 1) {
                    $finalPermissions[] = $actionCode;
                }
            } elseif ($rolePermissions->has($actionId)) {
                // fallback to role
                if ($rolePermissions[$actionId] == 1) {
                    $finalPermissions[] = $actionCode;
                }
            }
        }

        return response()->json([
            'organization_user_id' => $organizationUserId,
            'application_user_id'  => $applicationUserId,
            'organization_id'      => $organizationId,
            'allowed_actions'      => array_values(array_unique($finalPermissions))
        ]);
    }
}
