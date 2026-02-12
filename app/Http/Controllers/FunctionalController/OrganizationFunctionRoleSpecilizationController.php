<?php

namespace App\Http\Controllers\FunctionalController;

use App\Models\FunctionalModels\EmployeeFunctionRole;
use App\Models\FunctionalModels\FunctionalRoleSpecifization;
use App\Models\InterModel\InternFunctionRole;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;

class OrganizationFunctionRoleSpecilizationController extends Controller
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
                
                // Check for specialization-specific fields FIRST (before generic functional_role fields)
                if ($field === 'functional_role_specialization_name' || $field === 'FunctionalRoleSpecializationName' || 
                    stripos($field, 'specialization_name') !== false) {
                    $field = 'functional_role_specialization_name';
                    $transformedFilters[] = array_merge($filter, ['field' => $field]);
                } elseif ($field === 'functional_role_specialization_code' || $field === 'FunctionalRoleSpecializationCode' ||
                    stripos($field, 'specialization_code') !== false) {
                    $field = 'functional_role_specialization_code';
                    $transformedFilters[] = array_merge($filter, ['field' => $field]);
                } else {
                    // Handle functional role-related fields - check if field name suggests functional role ID but value is a name (not ID)
                    $isFunctionalRoleField = stripos($field, 'functional_role') !== false || stripos($field, 'function_role') !== false;
                    $isFunctionalRoleIdField = stripos($field, 'functional_role_id') !== false || stripos($field, 'function_role_id') !== false || stripos($field, 'functional role id') !== false;
                    $isNumericValue = is_numeric($value);
                    
                    // If field is functional_role_id but value is not numeric (it's a name), change to functional role name filter
                    if ($isFunctionalRoleIdField && !$isNumericValue && !empty($value)) {
                        $field = 'functional_role'; // Use functional_role field_key for name-based filtering
                        $transformedFilters[] = array_merge($filter, ['field' => $field]);
                    } elseif ($isFunctionalRoleField && !$isFunctionalRoleIdField && stripos($field, 'specialization') === false) {
                        // Map frontend field names to backend metadata field_key values
                        // Make sure we don't match specialization fields here
                        if ($field === 'FunctionalRole' || $field === 'functional_role' || $field === 'functionRole') {
                            $field = 'functional_role'; // Expected field_key in metadata
                        }
                        $transformedFilters[] = array_merge($filter, ['field' => $field]);
                    } else {
                        $transformedFilters[] = $filter; // Keep original filter
                    }
                }
            }

            \Log::info('Functional role specializations filters', [
                'original_filters' => $filters,
                'transformed_filters' => $transformedFilters,
                'org_id' => $org_id
            ]);

            $metadataRequest = new Request([
                'module_id'       => 'functional_role_specializations',
                'organization_id' => $org_id,
                'filters'         => $transformedFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_functional_role_specialization_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'functional_role_specializations');
            $metaData = json_decode($metadataResponse->getContent(), true);

            \Log::info('Metadata engine response for functional_role_specializations', [
                'success' => $metaData['success'] ?? false,
                'data_count' => isset($metaData['data']) ? count($metaData['data']) : 0,
                'has_pagination' => isset($metaData['pagination']),
                'error' => $metaData['error'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for functional_role_specializations', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters and joins
                $query = DB::table('organization_functional_role_specializations')
                    ->leftJoin('organization_functional_roles', 'organization_functional_role_specializations.organization_functional_role_id', '=', 'organization_functional_roles.organization_functional_role_id')
                    ->where('organization_functional_role_specializations.organization_id', $org_id)
                    ->select('organization_functional_role_specializations.*', 'organization_functional_roles.functional_role_name');

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    // Check for specialization-specific fields FIRST (before generic functional_role fields)
                    if ($field === 'functional_role_specialization_name' || $field === 'FunctionalRoleSpecializationName' ||
                        stripos($field, 'specialization_name') !== false) {
                        $field = 'organization_functional_role_specializations.functional_role_specialization_name';
                    } elseif ($field === 'functional_role_specialization_code' || $field === 'FunctionalRoleSpecializationCode' ||
                        stripos($field, 'specialization_code') !== false) {
                        $field = 'organization_functional_role_specializations.functional_role_specialization_code';
                    } elseif ($field === 'is_active' || $field === 'IsActive') {
                        $field = 'organization_functional_role_specializations.is_active';
                    } elseif ($field === 'description' || $field === 'Description') {
                        $field = 'organization_functional_role_specializations.description';
                    } else {
                        // Handle functional role-related fields - check if field name suggests functional role ID but value is a name (not ID)
                        $isFunctionalRoleField = stripos($field, 'functional_role') !== false || stripos($field, 'function_role') !== false;
                        $isFunctionalRoleIdField = stripos($field, 'functional_role_id') !== false || stripos($field, 'function_role_id') !== false || stripos($field, 'functional role id') !== false;
                        $isNumericValue = is_numeric($value);
                        
                        // If field is functional_role_id but value is not numeric (it's a name), filter by functional role name instead
                        if ($isFunctionalRoleIdField && !$isNumericValue && !empty($value)) {
                            $field = 'organization_functional_roles.functional_role_name';
                        } elseif ($isFunctionalRoleField && !$isFunctionalRoleIdField && stripos($field, 'specialization') === false) {
                            // Map frontend field names to backend fields for functional role name
                            // Make sure we don't match specialization fields here
                            if ($field === 'functional_role' || $field === 'FunctionalRole' || $field === 'functionRole') {
                                $field = 'organization_functional_roles.functional_role_name';
                            } else {
                                $field = 'organization_functional_roles.functional_role_name';
                            }
                        } elseif ($isFunctionalRoleIdField && $isNumericValue) {
                            // If it's actually a functional role ID (numeric), filter by ID
                            $field = 'organization_functional_role_specializations.organization_functional_role_id';
                        } else {
                            $field = 'organization_functional_role_specializations.' . $field;
                        }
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
                $total = $totalQuery->distinct()->count('organization_functional_role_specializations.organization_functional_role_specialization_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $specializations = $query->distinct()
                    ->select('organization_functional_role_specializations.*', 'organization_functional_roles.functional_role_name')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($specializations)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch functional role specializations data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $specializations = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($specializations), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($specializations)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedSpecializations = collect($specializations)->map(function ($specialization) {
                $specArray = is_array($specialization) ? $specialization : (array) $specialization;

                return [
                    'organization_functional_role_specialization_id' => $specArray['organization_functional_role_specialization_id'],
                    'organization_id' => $specArray['organization_id'] ?? null,
                    'functional_role_specialization_name' => $specArray['functional_role_specialization_name'] ?? '',
                    'functional_role_specialization_code' => $specArray['functional_role_specialization_code'] ?? '',
                    'description' => $specArray['description'] ?? '',
                    'is_active' => $specArray['is_active'] ?? 0,
                    'organization_functional_role_id' => $specArray['organization_functional_role_id'] ?? null,
                    'function_role' => ($specArray['functional_role_name']) ? [
                        'functional_role_name' => $specArray['functional_role_name']
                    ] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedSpecializations,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for functional_role_specializations', [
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
                $role = FunctionalRoleSpecifization::with('functionRole')->where('organization_id', $org_id)->get();

                if ($role->isEmpty()) {
                    return response()->json([
                        'message' => 'Role not found.'
                    ], 404);
                }
                $mappedRole = $role->map(function ($dep) {
                    return [
                        'functional_role' => $dep->functionRole->organization_functional_role_name ?? '',
                        'functional_role_specialization_name' => $dep->functional_role_specialization_name ?? '',
                        'functional_role_specialization_code' => $dep->functional_role_specialization_code ?? '',
                        'description' => $dep->description ?? '',
                        'is_active' => $dep->is_active ?? '',
                        'work_duration_minutes' => $dep->work_duration_minutes ?? '',
                        'location' => $dep->location->location_name ?? '',
                        'work_shift_type' => $dep->shiftType->work_shift_type_name ?? '',
                    ];
                });
                return response()->json($mappedRole);
            }

            $query = FunctionalRoleSpecifization::with('functionRole')->where('organization_id', $org_id);
            $per = $request->input('per_page', 999);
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
                'organization_functional_role_id' => 'nullable|exists:organization_functional_roles,organization_functional_role_id',
                'functional_role_specialization_name'  => 'nullable|string|max:255',
                'functional_role_specialization_code'  => 'nullable|string|max:255',
                'description' => 'nullable|string|max:255'

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->all();
            $functional = FunctionalRoleSpecifization::create($data);
            return response()->json([
                'message' => 'Role Specfizations Added Successfully.',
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
            $request->merge(['organization_id' => $org_id, 'organization_functional_role_specialization_id' => $role_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_functional_role_specialization_id' => 'required|integer|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $functional = FunctionalRoleSpecifization::find($role_id);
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
                'organization_functional_role_specialization_id' => 'required|integer|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $functional = FunctionalRoleSpecifization::find($role_id);
            $functional->update($request->only([
                'organization_functional_role_id',
                'organization_id',
                'functional_role_specialization_code',
                'functional_role_specialization_name',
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
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_functional_role_specialization_id' => $role_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_functional_role_specialization_id' => 'required|integer|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $functional = FunctionalRoleSpecifization::find($role_id);



            $assignedEmployee = EmployeeFunctionRole::where('organization_id', $org_id)
                ->where('organization_functional_role_id', $role_id)
                ->exists();

            if ($assignedEmployee) {
                return response()->json([
                    'message' => 'This Functional Role Specialization is already assigned to an Employee and cannot be deleted.'
                ], 400);
            }

            $assignedIntern = InternFunctionRole::where('organization_id', $org_id)
                ->where('organization_functional_role_id', $role_id)
                ->exists();

            if ($assignedIntern) {
                return response()->json([
                    'message' => 'This Functional Role Specialization is already assigned to an Intern and cannot be deleted.'
                ], 400);
            }





            $functional->delete();
            return response()->json([
                'message' => 'Functional Role Specifications Deleted SuccessFully !'
            ], 200); // or just remove 200 — it's the default

        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete Business Unit type because it is linked with other records. Please delete dependent records first.'
                ], 409); // 409 Conflict
            }

            // For other exceptions
            return response()->json([
                'error' => 'Failed to delete ownership type.',
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }



    public function getByRole(Request $request, $org_id, $role_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_functional_role_id'=>$role_id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_functional_role_id' => 'required|integer|exists:organization_functional_roles,organization_functional_role_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $data = FunctionalRoleSpecifization::where('organization_id', $org_id)
                ->where('organization_functional_role_id', $request->role_id)
                ->orderBy('functional_role_specialization_name')
                ->get();

            return response()->json([
                'message' => 'OK',
                'functional' => $data
            ]);
        } catch (Exception $e) {
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
