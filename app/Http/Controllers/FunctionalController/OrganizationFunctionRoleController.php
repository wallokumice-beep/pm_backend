<?php
namespace App\Http\Controllers\FunctionalController;
use App\Models\FunctionalModels\EmployeeFunctionRole;
use App\Models\FunctionalModels\OrganizationFunctionalRoles;
use App\Models\InterModel\InternFunctionRole;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrganizationFunctionRoleController extends Controller
{
    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
    }

    public function indexWithFilters(Request $request, $org_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated. Please log in.'], 401);
            }
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json(['success' => false, 'messages' => 'Unauthenticated - Invalid organization access'], 401);
            }

            // Transform filter field names to match metadata field_key values
            $filters = $request->input('filters', []);
            $transformedFilters = [];
            foreach ($filters as $filter) {
                $field = $filter['field'] ?? '';
                $value = $filter['value'] ?? '';
                
                // Handle department-related fields - check if field name suggests department but value is a name (not ID)
                $isDepartmentField = stripos($field, 'department') !== false;
                $isDepartmentIdField = stripos($field, 'department_id') !== false || stripos($field, 'department id') !== false;
                $isNumericValue = is_numeric($value);
                
                // If field is department_id but value is not numeric (it's a name), change to department name filter
                if ($isDepartmentIdField && !$isNumericValue && !empty($value)) {
                    $field = 'department'; // Use department field_key for name-based filtering
                    $transformedFilters[] = array_merge($filter, ['field' => $field]);
                } elseif ($isDepartmentField && !$isDepartmentIdField) {
                    // Map frontend field names to backend metadata field_key values
                    if ($field === 'Department' || $field === 'departmentName' || $field === 'department_name' || 
                        stripos($field, 'department') !== false) {
                        $field = 'department'; // Expected field_key in metadata
                    }
                    $transformedFilters[] = array_merge($filter, ['field' => $field]);
                } elseif ($field === 'FunctionalRoleName' || $field === 'functional_role_name') {
                    $field = 'functional_role_name';
                    $transformedFilters[] = array_merge($filter, ['field' => $field]);
                } elseif ($field === 'FunctionalRoleCode' || $field === 'functional_role_code') {
                    $field = 'functional_role_code';
                    $transformedFilters[] = array_merge($filter, ['field' => $field]);
                } else {
                    $transformedFilters[] = $filter; // Keep original filter
                }
            }

            \Log::info('Functional roles filters', [
                'original_filters' => $filters,
                'transformed_filters' => $transformedFilters,
                'org_id' => $org_id
            ]);

            $metadataRequest = new Request([
                'module_id'       => 'functional_roles',
                'organization_id' => $org_id,
                'filters'         => $transformedFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_functional_role_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'functional_roles');
            $metaData = json_decode($metadataResponse->getContent(), true);

            \Log::info('Metadata engine response for functional_roles', [
                'success' => $metaData['success'] ?? false,
                'data_count' => isset($metaData['data']) ? count($metaData['data']) : 0,
                'has_pagination' => isset($metaData['pagination']),
                'error' => $metaData['error'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for functional_roles', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters and joins
                $query = DB::table('organization_functional_roles')
                    ->leftJoin('organization_departments', 'organization_functional_roles.organization_department_id', '=', 'organization_departments.organization_department_id')
                    ->where('organization_functional_roles.organization_id', $org_id)
                    ->select('organization_functional_roles.*', 'organization_departments.department_name');

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    // Handle department-related fields - check if field name suggests department but value is a name (not ID)
                    $isDepartmentField = stripos($field, 'department') !== false;
                    $isDepartmentIdField = stripos($field, 'department_id') !== false || stripos($field, 'department id') !== false;
                    $isNumericValue = is_numeric($value);
                    
                    // If field is department_id but value is not numeric (it's a name), filter by department name instead
                    if ($isDepartmentIdField && !$isNumericValue && !empty($value)) {
                        $field = 'organization_departments.department_name';
                    } elseif ($isDepartmentField && !$isDepartmentIdField) {
                        // Map frontend field names to backend fields for department name
                        $field = 'organization_departments.department_name';
                    } elseif ($field === 'department' || $field === 'Department') {
                        // Handle when metadata engine uses 'department' as field_key
                        $field = 'organization_departments.department_name';
                    } elseif ($field === 'functional_role_name' || $field === 'FunctionalRoleName') {
                        $field = 'organization_functional_roles.functional_role_name';
                    } elseif ($field === 'functional_role_code' || $field === 'FunctionalRoleCode') {
                        $field = 'organization_functional_roles.functional_role_code';
                    } elseif ($field === 'is_active' || $field === 'IsActive') {
                        $field = 'organization_functional_roles.is_active';
                    } elseif ($field === 'description' || $field === 'Description') {
                        $field = 'organization_functional_roles.description';
                    } elseif ($isDepartmentIdField && $isNumericValue) {
                        // If it's actually a department ID (numeric), filter by ID
                        $field = 'organization_functional_roles.organization_department_id';
                    } else {
                        $field = 'organization_functional_roles.' . $field;
                    }

                    // Handle different operators
                    if ($operator === 'contains' || $operator === 'like') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value . '%');
                        }
                    } elseif ($operator === 'equals' || $operator === '=') {
                        if (!empty($value)) {
                            $query->where($field, '=', $value);
                        }
                    } elseif ($operator === 'not_equals' || $operator === '!=') {
                        if (!empty($value)) {
                            $query->where($field, '!=', $value);
                        }
                    } elseif ($operator === 'starts_with') {
                        if (!empty($value)) {
                            $query->where($field, 'like', $value . '%');
                        }
                    } elseif ($operator === 'ends_with') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value);
                        }
                    } elseif ($operator === 'is_empty' || $operator === 'is_null') {
                        $query->whereNull($field);
                    } elseif ($operator === 'is_not_empty' || $operator === 'is_not_null') {
                        $query->whereNotNull($field);
                    } elseif ($operator === 'greater_than' || $operator === '>') {
                        if (!empty($value)) {
                            $query->where($field, '>', $value);
                        }
                    } elseif ($operator === 'less_than' || $operator === '<') {
                        if (!empty($value)) {
                            $query->where($field, '<', $value);
                        }
                    } elseif ($operator === 'greater_than_or_equal' || $operator === '>=') {
                        if (!empty($value)) {
                            $query->where($field, '>=', $value);
                        }
                    } elseif ($operator === 'less_than_or_equal' || $operator === '<=') {
                        if (!empty($value)) {
                            $query->where($field, '<=', $value);
                        }
                    } elseif ($operator === 'between') {
                        if (is_array($value) && count($value) === 2) {
                            $query->whereBetween($field, $value);
                        }
                    } elseif ($operator === 'not_between') {
                        if (is_array($value) && count($value) === 2) {
                            $query->whereNotBetween($field, $value);
                        }
                    } elseif ($operator === 'in') {
                        if (is_array($value) && !empty($value)) {
                            $query->whereIn($field, $value);
                        }
                    } elseif ($operator === 'not_in') {
                        if (is_array($value) && !empty($value)) {
                            $query->whereNotIn($field, $value);
                        }
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                
                // Get total count before pagination
                $totalQuery = clone $query;
                $total = $totalQuery->distinct()->count('organization_functional_roles.organization_functional_role_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $roles = $query->distinct()
                    ->select('organization_functional_roles.*', 'organization_departments.department_name')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($roles)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch functional roles data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $roles = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($roles), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($roles)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedRoles = collect($roles)->map(function ($role) {
                $roleArray = is_array($role) ? $role : (array) $role;

                return [
                    'organization_functional_role_id' => $roleArray['organization_functional_role_id'],
                    'organization_id' => $roleArray['organization_id'] ?? null,
                    'functional_role_name' => $roleArray['functional_role_name'] ?? '',
                    'functional_role_code' => $roleArray['functional_role_code'] ?? '',
                    'description' => $roleArray['description'] ?? '',
                    'is_active' => $roleArray['is_active'] ?? 0,
                    'organization_department_id' => $roleArray['organization_department_id'] ?? null,
                    'department' => ($roleArray['department_name']) ? [
                        'organization_department_name' => $roleArray['department_name']
                    ] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedRoles,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for functional_roles', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'org_id' => $org_id
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Server Error',
                'error' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }

    public function index(Request $request, $org_id)
    {
        try {
            // Check if mode=2 is requested (for PersonalizeDataGrid)
            $mode = $request->input('mode');
            if ($mode == 2) {
                // Delegate to indexWithFilters for filtered data
                return $this->indexWithFilters($request, $org_id);
            }

            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }


            if ($request->input('mode') == 1) {
                $role = OrganizationFunctionalRoles::with('department')->where('organization_id', $org_id)->get();

                if ($role->isEmpty()) {
                    return response()->json([
                        'message' => 'Functional role not found.'
                    ], 404);
                }
                $mappedRole = $role->map(function ($dep) {
                    return [
                        'department' => $dep->department->organization_department_name ?? '',
                        'functional_role_name' => $dep->functional_role_name ?? '',
                        'functional_role_code' => $dep->functional_role_code ?? '',
                        'is_active' => $dep->is_active ?? '',
                        'description' => $dep->description ?? '',

                    ];
                });
                return response()->json($mappedRole);
            }


            $query = OrganizationFunctionalRoles::with(relations: 'department')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('internship_type_name', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'functional' => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }

    }


    public function store(Request $request, $org_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthorized'
                ], 401);
            }

            $request->merge(['organization_id' => $org_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_department_id' => 'nullable|exists:organization_departments,organization_department_id',

                'functional_role_name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_functional_roles', 'functional_role_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'functional_role_code' => [
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('organization_functional_roles', 'functional_role_code')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],



                'description' => 'nullable|string|max:255'

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->all();
            $functional = OrganizationFunctionalRoles::create($data);
            return response()->json([
                'message' => 'Intership Record Added Successfully.',
                'functional' => $functional
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $role_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_functional_role_id' => $role_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_functional_role_id' => 'required|integer|exists:organization_functional_roles,organization_functional_role_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $functional = OrganizationFunctionalRoles::find($role_id);
            return response()->json([
                'functional' => $functional
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $role_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge([
                'organization_id' => $org_id,
                'organization_functional_role_id' => $role_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_functional_role_id' => 'required|integer|exists:organization_functional_roles,organization_functional_role_id',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $functional = OrganizationFunctionalRoles::find($role_id);
            $functional->update($request->only([
                'organization_department_id',
                'organization_id',
                'functional_role_code',
                'functional_role_name',
                'description',
                'is_active',
            ]));
            return response()->json([
                'functional' => $functional
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $role_id)
    {
        try {
            // 🔹 1. Auth check
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthorized access.'
                ], 401);
            }

            $request->merge([
                'organization_id' => $org_id,
                'organization_functional_role_id' => $role_id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_functional_role_id' => 'required|integer|exists:organization_functional_roles,organization_functional_role_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $functional = OrganizationFunctionalRoles::find($role_id);
            if (!$functional) {
                return response()->json([
                    'message' => 'Functional role not found.'
                ], 404);
            }

            $assignedEmployee = EmployeeFunctionRole::where('organization_id', $org_id)
                ->where('organization_functional_role_id', $role_id)
                ->exists();

            if ($assignedEmployee) {
                return response()->json([
                    'message' => 'This Functional Role is already assigned to an Employee and cannot be deleted.'
                ], 400);
            }

            $assignedIntern = InternFunctionRole::where('organization_id', $org_id)
                ->where('organization_functional_role_id', $role_id)
                ->exists();

            if ($assignedIntern) {
                return response()->json([
                    'message' => 'This Functional Role is already assigned to an Intern and cannot be deleted.'
                ], 400);
            }

            // 🔹 6. Safe to delete
            $functional->delete();

            return response()->json([
                'message' => 'Functional Role deleted successfully.'
            ], 200);

        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->errorInfo[1] == 1451) {
                return response()->json([
                    'error' => 'Cannot delete Functional Role because it is linked to other records.'
                ], 409);
            }

            return response()->json([
                'error' => 'Database error occurred.',
                'details' => $e->getMessage()
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

}
