<?php

namespace App\Http\Controllers\ApplicationController;
use App\Models\ApplicationModels\ApplicationUserPermission;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;

class ApplicationUserPermissionController extends Controller
{
    
  public function storeOrUpdatePermissions(Request $request)
{
    $request->validate([
        'organization_id' => 'required|integer|exists:organizations,organization_id',
        'application_user_id' => 'required|integer|exists:application_users,application_user_id',
        'permissions' => 'required|array',
        'permissions.*.application_module_action_id' => 'required|integer|exists:application_module_actions,application_module_action_id',
        'permissions.*.permission_allowed' => 'required|boolean',
    ]);

    $organizationId = $request->organization_id; 
    $userId = $request->application_user_id;
    $submittedPermissions = collect($request->permissions);

    DB::beginTransaction();

    try {
        // Fetch existing permissions for this user in this organization
        $existingPermissions = ApplicationUserPermission::where([
            'organization_id' => $organizationId,
            'application_user_id' => $userId,
        ])->get();

        $existingByActionId = $existingPermissions->keyBy('application_module_action_id');
        $submittedActionIds = $submittedPermissions->pluck('application_module_action_id')->all();

        // Update or create permissions
        foreach ($submittedPermissions as $permission) {
            $actionId = $permission['application_module_action_id'];
            $allowed = $permission['permission_allowed'];

            if ($existingByActionId->has($actionId)) {
                // Update existing permission
                $perm = $existingByActionId[$actionId];
                $perm->permission_allowed = $allowed;
                $perm->save();
            } else {
                // Create new permission
                ApplicationUserPermission::create([
                    'organization_id' => $organizationId,
                    'application_user_id' => $userId,
                    'application_module_action_id' => $actionId,
                    'permission_allowed' => $allowed,
                ]);
            }
        }

        // Delete permissions that were removed
        $existingPermissions->each(function ($existing) use ($submittedActionIds) {
            if (!in_array($existing->application_module_action_id, $submittedActionIds)) {
                $existing->delete();
            }
        });

        DB::commit();

        return response()->json(['message' => 'User permissions updated successfully.'], 200);

    } catch (\Exception $e) {
        DB::rollBack();
        return response()->json([
            'error' => 'Something went wrong.',
            'details' => $e->getMessage()
        ], 500);
    }
}

    /**
     * Get all permissions for all users in an organization
     * GET /api/application/user-permissions?organization_id=X
     */
    public function getAllPermissionsForAllUsers(Request $request)
    {
        $request->validate([
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $organizationId = $request->organization_id;

        $permissions = ApplicationUserPermission::with([
            'applicationUser',
            'applicationModuleAction'
        ])
        ->where('organization_id', $organizationId)
        ->get();

        return response()->json(['permissions' => $permissions], 200);
    }

    /**
     * Get permissions by permission ID (single permission record)
     * GET /api/application/user-permissions/{permissionId}?organization_id=X
     */
    public function getUserPermissionById(Request $request, $permissionId)
    {
        $request->validate([
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $organizationId = $request->organization_id;

        $permission = ApplicationUserPermission::with(['applicationUser', 'applicationModuleAction'])
            ->where('application_user_permission_id', $permissionId)
            ->where('organization_id', $organizationId)
            ->first();

        if (!$permission) {
            return response()->json(['error' => 'Permission not found.'], 404);
        }

        $userId = $permission->application_user_id;

        // Fetch all permissions associated with the same user in this organization
        $allPermissions = ApplicationUserPermission::with('applicationModuleAction')
            ->where('application_user_id', $userId)
            ->where('organization_id', $organizationId)
            ->get();

        return response()->json([
            'application_user_id' => $userId,
            'user_name' => $permission->applicationUser->full_name ?? null,
            'permissions' => $allPermissions->map(function ($perm) {
                return [
                    'application_module_action_id' => $perm->application_module_action_id,
                    'permission_allowed' => $perm->permission_allowed,
                    'module_action' => $perm->applicationModuleAction->module_action_name ?? null,
                    'module_id' => $perm->applicationModuleAction->application_module_id ?? null,
                ];
            }),
        ]);
    }

    /**
     * Get permissions by user ID with category grouping (for edit mode)
     * GET /api/application/user-permissions/particularss/{userId}?organization_id=X
     */
    public function getPermissionsByPermissionIdData(Request $request, $userId)
    {
        $request->validate([
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $organizationId = $request->organization_id;

        $permissions = ApplicationUserPermission::where('application_user_id', $userId)
            ->where('organization_id', $organizationId)
            ->get(['application_user_id', 'application_module_action_id', 'permission_allowed']);

        if ($permissions->isEmpty()) {
            return response()->json(['error' => 'No permissions found'], 404);
        }

        return response()->json([
            'application_user_id' => $userId,
            'permissions' => $permissions
        ], 200);
    }

    /**
     * Get permissions by user ID (for view mode)
     * GET /api/application/user-permissions/particular/{userId}?organization_id=X
     */
    public function getPermissionsByPermissionId(Request $request, $userId)
    {
        $request->validate([
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $organizationId = $request->organization_id;

        $permissions = ApplicationUserPermission::with('applicationModuleAction', 'applicationUser')
            ->where('application_user_id', $userId)
            ->where('organization_id', $organizationId)
            ->get();

        if ($permissions->isEmpty()) {
            return response()->json(['error' => 'No permissions found'], 404);
        }

        $groupedPermissions = $permissions->groupBy(fn($perm) => $perm->applicationModuleAction->application_module_id)
            ->map(fn($modulePermissions, $moduleId) => [
                'module_id' => $moduleId,
                'module_name' => $modulePermissions->first()->applicationModuleAction->applicationModule->module_name ?? 'Unknown',
                'categories' => $modulePermissions->groupBy(fn($perm) => $perm->applicationModuleAction->category ?? 'Uncategorized')
                    ->map(fn($categoryPerms, $categoryName) => [
                        'category_name' => $categoryName,
                        'permissions' => $categoryPerms->map(fn($perm) => [
                            'application_module_action_id' => $perm->application_module_action_id,
                            'permission_allowed' => $perm->permission_allowed,
                            'module_action_name' => $perm->applicationModuleAction->module_action_name,
                            'module_action_code' => $perm->applicationModuleAction->module_action_code,
                        ])->values()
                    ])->values()
            ])->values();

        return response()->json([
            'application_user_id' => $userId,
            'user_name' => $permissions->first()->applicationUser->full_name,
            'modules' => $groupedPermissions
        ], 200);
    }

    /**
     * Delete all permissions for a specific user in an organization
     * DELETE /api/application/user-permissions/particular/{userId}?organization_id=X
     */
    public function deletePermissionsByUserId(Request $request, $userId)
    {
        $request->validate([
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $organizationId = $request->organization_id;

        try {
            $exists = ApplicationUserPermission::where('application_user_id', $userId)
                ->where('organization_id', $organizationId)
                ->exists();
                
            if (!$exists) {
                return response()->json(['error' => 'No permissions found for this user.'], 404);
            }
            
            ApplicationUserPermission::where('application_user_id', $userId)
                ->where('organization_id', $organizationId)
                ->delete();
                
            return response()->json([
                'message' => 'All permissions for the specified user have been deleted successfully.'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong while deleting permissions.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Delete a specific permission by permission ID in an organization
     * DELETE /api/application/user-permissions/{permissionId}?organization_id=X
     */
    public function deletePermissionById(Request $request, $permissionId)
    {
        $request->validate([
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $organizationId = $request->organization_id;

        try {
            $permission = ApplicationUserPermission::where('application_user_permission_id', $permissionId)
                ->where('organization_id', $organizationId)
                ->first();

            if (!$permission) {
                return response()->json(['error' => 'Permission not found.'], 404);
            }

            $permission->delete();

            return response()->json([
                'message' => 'Permission deleted successfully.'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong while deleting the permission.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}