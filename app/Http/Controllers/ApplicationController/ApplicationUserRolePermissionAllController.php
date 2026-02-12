<?php
namespace App\Http\Controllers\ApplicationController;
use App\Models\ApplicationModels\ApplicationUserRolePermisiion;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;

class ApplicationUserRolePermissionAllController extends Controller
{
    public function storeOrUpdatePermissions(Request $request)
    {
        $request->validate([
            'application_user_role_id' => 'required|integer|exists:application_user_roles,application_user_role_id',
            'permissions' => 'required|array',
            'permissions.*.application_module_action_id' => 'required|integer|exists:application_module_actions,application_module_action_id',
            'permissions.*.permission_allowed' => 'required|boolean',
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $roleId = $request->application_user_role_id;
        $organizationId = $request->organization_id;
        $submittedPermissions = collect($request->permissions);

        DB::beginTransaction();

        try {
            // Fetch existing permissions for this role AND organization
            $existingPermissions = ApplicationUserRolePermisiion::where('application_user_role_id', $roleId)
                ->where('organization_id', $organizationId)
                ->get();

            // Index them by module action ID for fast lookup
            $existingByActionId = $existingPermissions->keyBy('application_module_action_id');

            // Track action IDs from the request
            $submittedActionIds = $submittedPermissions->pluck('application_module_action_id')->all();

            // 1. Create or Update submitted permissions
            foreach ($submittedPermissions as $permission) {
                $actionId = $permission['application_module_action_id'];
                $allowed = $permission['permission_allowed'];

                if ($existingByActionId->has($actionId)) {
                    // Update existing
                    $perm = $existingByActionId[$actionId];
                    $perm->permission_allowed = $allowed;
                    $perm->save();
                } else {
                    // Create new with organization_id
                    ApplicationUserRolePermisiion::create([
                        'application_user_role_id' => $roleId,
                        'application_module_action_id' => $actionId,
                        'permission_allowed' => $allowed,
                        'organization_id' => $organizationId,
                    ]);
                }
            }

            // 2. Delete permissions that were not included in the current request
            $existingPermissions->each(function ($existing) use ($submittedActionIds) {
                if (!in_array($existing->application_module_action_id, $submittedActionIds)) {
                    $existing->delete();
                }
            });

            DB::commit();

            return response()->json(['message' => 'Permissions updated successfully.'], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Something went wrong.', 'details' => $e->getMessage()], 500);
        }
    }


    public function getAllPermissionsForAllRoles(Request $request)
    {
        $request->validate([
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $organizationId = $request->organization_id;

        $permissions = ApplicationUserRolePermisiion::with([
            'applicationUserRole',
            'applicationModuleAction'
        ])
        ->where('organization_id', $organizationId)
        ->get();

        return response()->json(['permissions' => $permissions], 200);
    }


    public function getPermissionsByPermissionId(Request $request, $permissionId)
    {
        $request->validate([
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $organizationId = $request->organization_id;

        // 1. Find the specific permission entry for this organization
        $permission = ApplicationUserRolePermisiion::with(['applicationUserRole', 'applicationModuleAction'])
            ->where('application_user_role_id', $permissionId)
            ->where('organization_id', $organizationId)
            ->first();

        if (!$permission) {
            return response()->json(['error' => 'Permission not found.'], 404);
        }

        $roleId = $permission->application_user_role_id;

        // 2. Fetch all permissions associated with the same role and organization
        $allPermissions = ApplicationUserRolePermisiion::with('applicationModuleAction')
            ->where('application_user_role_id', $roleId)
            ->where('organization_id', $organizationId)
            ->get();

        return response()->json([
            'application_user_role_id' => $roleId,
            'user_role_name' => $permission->applicationUserRole->user_role_name ?? null,
            'description' => $permission->applicationUserRole->description ?? null,
            'organization_id' => $organizationId,
            'permissions' => $allPermissions->map(function ($perm) {
                return [
                    'application_module_action_id' => $perm->application_module_action_id,
                    'permission_allowed' => (bool) $perm->permission_allowed,
                    'module_action_name' => $perm->applicationModuleAction->module_action_name ?? null,
                    'module_action_code' => $perm->applicationModuleAction->module_action_code ?? null,
                    'module_id' => $perm->applicationModuleAction->application_module_id ?? null,
                    'category' => $perm->applicationModuleAction->category ?? 'Uncategorized',
                ];
            }),
        ]);
    }


    public function deletePermissionsByRoleId(Request $request, $roleId)
    {
        $request->validate([
            'organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        $organizationId = $request->organization_id;

        try {
            // Validate that the role exists for this organization
            $exists = ApplicationUserRolePermisiion::where('application_user_role_id', $roleId)
                ->where('organization_id', $organizationId)
                ->exists();

            if (!$exists) {
                return response()->json(['error' => 'No permissions found for this role in your organization.'], 404);
            }

            // Delete all permissions for the role in this organization
            ApplicationUserRolePermisiion::where('application_user_role_id', $roleId)
                ->where('organization_id', $organizationId)
                ->delete();

            return response()->json([
                'message' => 'All permissions for the specified role have been deleted successfully.'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong while deleting permissions.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}