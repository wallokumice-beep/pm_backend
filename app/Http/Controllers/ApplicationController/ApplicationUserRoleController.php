<?php

namespace App\Http\Controllers\ApplicationController;

use App\Models\ApplicationModels\ApplicationUserRoles;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ApplicationUserRoleController extends Controller
{
    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
    }

    public function indexWithFilters(Request $request)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated. Please log in.'], 401);
            }

            $metadataRequest = new Request([
                'module_id'       => 'application_user_roles',
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'application_user_role_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'application_user_roles');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for application_user_roles', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters
                $query = DB::table('application_user_roles')
                    ->select('application_user_roles.*');

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    // Map field names
                    if ($field === 'name' || $field === 'user_role_name' || stripos($field, 'name') !== false) {
                        $field = 'application_user_roles.user_role_name';
                    } elseif ($field === 'description') {
                        $field = 'application_user_roles.description';
                    } else {
                        $field = 'application_user_roles.' . $field;
                    }

                    if ($operator === 'contains' || $operator === 'like') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value . '%');
                        }
                    } elseif ($operator === 'equals' || $operator === '=') {
                        if (!empty($value)) {
                            if (is_array($value)) {
                                $query->whereIn($field, $value);
                            } else {
                                $query->where($field, '=', $value);
                            }
                        }
                    } elseif ($operator === 'not_equals' || $operator === '!=') {
                        if (!empty($value)) {
                            if (is_array($value)) {
                                $query->whereNotIn($field, $value);
                            } else {
                                $query->where($field, '!=', $value);
                            }
                        }
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $total = $query->distinct()->count('application_user_roles.application_user_role_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $userRoles = $query->distinct()
                    ->select('application_user_roles.*')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($userRoles)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch user roles data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $userRoles = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($userRoles), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($userRoles)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedUserRoles = collect($userRoles)->map(function ($userRole) {
                $userRoleArray = is_array($userRole) ? $userRole : (array) $userRole;

                return [
                    'application_user_role_id' => $userRoleArray['application_user_role_id'],
                    'id' => $userRoleArray['application_user_role_id'],
                    'name' => $userRoleArray['user_role_name'] ?? '',
                    'user_role_name' => $userRoleArray['user_role_name'] ?? '',
                    'description' => $userRoleArray['description'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedUserRoles,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for application_user_roles', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch user roles data',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function index(Request $request)
    {
        try {
            // Check if mode=2 is requested (for PersonalizeDataGrid)
            $mode = $request->input('mode');
            if ($mode == 2) {
                // Delegate to indexWithFilters for filtered data
                return $this->indexWithFilters($request);
            }

            if ($request->input('mode') == 1) {
                $role =  ApplicationUserRoles::all();

                if ($role->isEmpty()) {
                    return response()->json([
                        'message' => 'workshift not found.'
                    ], 404);
                }
                $mappedRole = $role->map(function ($dep) {
                    return [
                        'user_role_name'=>$dep->user_role_name ,
                        'description' => $dep->description ?? '',
                    ];
                });
                return response()->json($mappedRole);
            }

            $userroles = ApplicationUserRoles::all();
            return response()->json([
                'message' => 'Application User Roles',
                'userroles' => $userroles
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }

    }

    public function store(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'user_role_name' => 'required|string|max:30|unique:application_user_roles,user_role_name',
                'description' => 'nullable|string|max:255',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $userroles = ApplicationUserRoles::create($data);
            return response()->json([
                'message' => 'Application User Role Added SuccessFully.',
                'userroles' => $userroles
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $user_role_id)
    {
        try {
            $request->merge(['application_user_role_id' => $user_role_id]);
            $validator = Validator::make($request->all(), [
                'application_user_role_id' => 'required|integer|exists:application_user_roles,application_user_role_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $userroles = ApplicationUserRoles::find($user_role_id);
            return response()->json([
                'message' => "Application User Role Found",
                'userroles' => $userroles
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $user_role_id)
    {
        try {
            $request->merge([
                'application_user_role_id' => $user_role_id
            ]);
            $rules = [
                'application_user_role_id' => 'required|integer|exists:application_user_roles,application_user_role_id',
                'user_role_name' => [
                    'sometimes',
                    'string',
                    'max:30',
                    Rule::unique('application_user_roles', 'user_role_name')->ignore($user_role_id, 'application_user_role_id')
                ],
                  'description ' => 'nullable|string|max:255',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $userroles = ApplicationUserRoles::find($user_role_id);
            $userroles->update($request->only([
                'description',
                'user_role_name'
            ]));

            return response()->json([
                'message' => 'Application User Role updated successfully.',
                'userroles' => $userroles
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $user_role_id)
    {
        try {
            $request->merge([
                'application_user_role_id' => $user_role_id
            ]);
            $validator = Validator::make($request->all(), [
                'application_user_role_id' => 'required|integer|exists:application_user_roles,application_user_role_id',
              
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $userroles = ApplicationUserRoles::find($user_role_id);
            $userroles->delete();
            return response()->json([
                'message' => 'Application User Role Deleted Successfully'
            ], 200); 
        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete Application Role  because it is linked with other records. Please delete dependent records first.'
                ], 409); // 409 Conflict
            }
            return response()->json([
                'error' => 'Failed to delete Application Role.',
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }
}
