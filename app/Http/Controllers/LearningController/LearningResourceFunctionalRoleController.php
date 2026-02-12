<?php

namespace App\Http\Controllers\LearningController;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\LearningModels\LearningProviderType;
use App\Models\LearningModels\LearningResourceFunctionalRole;
use App\Models\LearningModels\LearningResources;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LearningResourceFunctionalRoleController extends Controller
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

            // Get all learning resource functional roles with relationships
            $learningResourceRoles = LearningResourceFunctionalRole::where('organization_id', $org_id)
                ->with(['FunctionalRole', 'Specialization', 'Resources'])
                ->orderBy('organization_functional_role_id')
                ->orderBy('organization_functional_role_specialization_id')
                ->get();

            // Group by role and specialization
            $groupedRoles = $learningResourceRoles->groupBy(function ($item) {
                return $item->organization_functional_role_id . '_' . $item->organization_functional_role_specialization_id;
            })->map(function ($group) {
                $first = $group->first();

                return [
                    'id' => $first->organization_learning_resource_functional_role_id,
                    'organization_functional_role_id' => $first->organization_functional_role_id,
                    'organization_functional_role_specialization_id' => $first->organization_functional_role_specialization_id,
                    'functional_role' => $first->FunctionalRole->functional_role_name ?? 'N/A',
                    'specialization' => $first->Specialization->functional_role_specialization_name ?? 'N/A',
                    'resources_list' => $group->map(function ($item) {
                        return $item->Resources->resource_title ?? 'N/A';
                    })->filter()->implode(', '),
                    'resources' => $group->map(function ($item) {
                        return [
                            'organization_learning_resource_id' => $item->organization_learning_resource_id,
                            'resource_title' => $item->Resources->resource_title ?? 'N/A',
                            'importance_level' => $item->importance_level,
                        ];
                    })->values()->toArray(),
                    'created_at' => $first->created_at,
                    'updated_at' => $group->max('updated_at'),
                ];
            })->values();

            // Apply filters if provided
            $filters = $request->input('filters', []);
            if (!empty($filters)) {
                \Log::info('Applying filters to learning resource functional roles', [
                    'filters' => $filters,
                    'total_groups_before' => $groupedRoles->count()
                ]);
                
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;
                    
                    $requiresValue = !in_array($operator, ['is_null', 'is_not_null', 'is_empty', 'is_not_empty']);
                    if ($requiresValue && empty($value)) continue;
                    
                    $beforeCount = $groupedRoles->count();

                    $groupedRoles = $groupedRoles->filter(function ($item) use ($field, $operator, $value, $requiresValue) {
                        $fieldNormalized = strtolower(str_replace(['_', ' ', '-'], '', $field));
                        $fieldLower = strtolower($field);
                        
                        $itemValue = null;
                        // Handle functional_role field variations
                        if ($fieldNormalized === 'functionalrole' || 
                            $fieldNormalized === 'functionalrolename' ||
                            $fieldLower === 'functional role' ||
                            $fieldLower === 'functional_role' ||
                            $fieldLower === 'functional_role_name' ||
                            (stripos($fieldLower, 'functional') !== false && 
                             stripos($fieldLower, 'role') !== false && 
                             stripos($fieldLower, 'specialization') === false &&
                             stripos($fieldLower, 'resource') === false)) {
                            $itemValue = $item['functional_role'] ?? '';
                        } 
                        // Handle specialization field variations
                        elseif ($fieldNormalized === 'specialization' ||
                                $fieldNormalized === 'functionalrolespecialization' ||
                                $fieldLower === 'functional_role_specialization' ||
                                $fieldLower === 'functional_role_specialization_name' ||
                                stripos($fieldLower, 'specialization') !== false) {
                            $itemValue = $item['specialization'] ?? '';
                        } 
                        // Handle resources_list field variations
                        elseif ($field === 'resources_list' || 
                                $field === 'resources' ||
                                $fieldLower === 'resource' ||
                                (stripos($fieldLower, 'resource') !== false && 
                                 stripos($fieldLower, 'functional') === false)) {
                            $itemValue = $item['resources_list'] ?? '';
                        } else {
                            $itemValue = $item[$field] ?? '';
                        }
                        
                        if ($operator === 'is_null' || $operator === 'is_empty') {
                            return empty($itemValue);
                        } elseif ($operator === 'is_not_null' || $operator === 'is_not_empty') {
                            return !empty($itemValue);
                        }
                        
                        $itemValueStr = strtolower(trim((string)$itemValue));
                        
                        if (is_array($value)) {
                            $valueArray = array_map(function($v) {
                                return strtolower(trim((string)$v));
                            }, $value);
                            
                            if ($operator === 'contains' || $operator === 'like') {
                                foreach ($value as $val) {
                                    if (stripos((string)$itemValue, (string)$val) !== false) {
                                        return true;
                                    }
                                }
                                return false;
                            } elseif ($operator === 'equals' || $operator === '=') {
                                return in_array($itemValueStr, $valueArray);
                            } elseif ($operator === 'not_equals' || $operator === '!=') {
                                return !in_array($itemValueStr, $valueArray);
                            }
                        } else {
                            $valueStr = strtolower(trim((string)$value));
                            
                            if ($operator === 'contains' || $operator === 'like') {
                                return stripos($itemValueStr, $valueStr) !== false;
                            } elseif ($operator === 'equals' || $operator === '=') {
                                return $itemValueStr === $valueStr;
                            } elseif ($operator === 'not_equals' || $operator === '!=') {
                                return $itemValueStr !== $valueStr;
                            }
                        }
                        
                        return true;
                    });
                    
                    \Log::info('Filter applied', [
                        'field' => $field,
                        'operator' => $operator,
                        'value' => is_array($value) ? implode(',', $value) : $value,
                        'before_count' => $beforeCount,
                        'after_count' => $groupedRoles->count()
                    ]);
                }
            }

            // Pagination
            $page = $request->input('page', 1);
            $pageSize = $request->input('pageSize', 10);
            $total = $groupedRoles->count();
            $totalPages = ceil($total / $pageSize);
            $offset = ($page - 1) * $pageSize;

            $paginatedRoles = $groupedRoles->slice($offset, $pageSize)->values();

            return response()->json([
                'success' => true,
                'data' => $paginatedRoles,
                'pagination' => [
                    'page' => $page,
                    'limit' => $pageSize,
                    'total' => $total,
                    'totalPages' => $totalPages,
                    'hasPrev' => $page > 1,
                    'hasNext' => $page < $totalPages
                ],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for learning_resource_functional_roles', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch learning resource functional roles data',
                'error' => $e->getMessage()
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

            // Validate organization
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_functional_role_id' => 'nullable|integer|exists:organization_functional_roles,organization_functional_role_id',
                'organization_functional_role_specialization_id' => 'nullable|integer|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Base query
            $query = LearningResourceFunctionalRole::with('Specialization', 'Resources', 'FunctionalRole')->where('organization_id', $org_id);

            // Optional exact match filters
            if ($request->filled('organization_functional_role_id')) {
                $query->where('organization_functional_role_id', $request->organization_functional_role_id);
            }

            if ($request->filled('organization_functional_role_specialization_id')) {
                $query->where(
                    'organization_functional_role_specialization_id',
                    $request->organization_functional_role_specialization_id
                );
            }

            // ⚡ RETURN ALL — NO PAGINATION
            $data = $query->orderBy('created_at', 'desc')->get();

            return response()->json([
                'message' => 'OK',
                'learning' => $data,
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
                return response()->json(['message' => 'Unauthorized'], 401);
            }

            $request->merge(['organization_id' => $org_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_resource_id' => 'required|integer|exists:organization_learning_resources,organization_learning_resource_id',
                'organization_functional_role_id' => 'required|integer|exists:organization_functional_roles,organization_functional_role_id',
                'organization_functional_role_specialization_id' => 'required|integer|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',
                'importance_level' => 'required|in:recommended,mandatory,optional',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // 🚫 CHECK FOR DUPLICATE ENTRY
            $duplicate = LearningResourceFunctionalRole::where([
                'organization_id' => $org_id,
                'organization_learning_resource_id' => $request->organization_learning_resource_id,
                'organization_functional_role_id' => $request->organization_functional_role_id,
                'organization_functional_role_specialization_id' => $request->organization_functional_role_specialization_id,
            ])->first();

            if ($duplicate) {
                return response()->json([
                    'errors' => [
                        'duplicate' => ['This learning resource is already assigned to this functional role & specialization.']
                    ]
                ], 422);
            }

            // Insert new row
            $data = $request->all();
            $record = LearningResourceFunctionalRole::create($data);

            return response()->json([
                'message' => 'Learning Resource Functional Role Added Successfully',
                'data' => $record
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $id)
    {
        try {
            // Auth check
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['message' => 'Unauthorized'], 401);
            }

            // Get the selected record
            $record = LearningResourceFunctionalRole::with(['FunctionalRole', 'Specialization'])
                ->findOrFail($id);

            // Get all resources for same role + specialization
            $allResources = LearningResourceFunctionalRole::with('Resources')
                ->where('organization_id', $org_id)
                ->where('organization_functional_role_id', $record->organization_functional_role_id)
                ->where('organization_functional_role_specialization_id', $record->organization_functional_role_specialization_id)
                ->get();

            $resources_list = $allResources->map(function ($item) {
                return [
                    'organization_learning_resource_id' => $item->organization_learning_resource_id,
                    'title' => $item->Resources->resource_title ?? '',
                    'importance_level' => $item->importance_level
                ];
            });

            return response()->json([
                'learning' => [
                    'organization_functional_role_id' => $record->organization_functional_role_id,
                    'functional_role_name' => $record->FunctionalRole->functional_role_name ?? '',
                    'organization_functional_role_specialization_id' => $record->organization_functional_role_specialization_id,
                    'functional_role_specialization_name' => $record->Specialization->functional_role_specialization_name ?? '',
                    'resources' => $resources_list
                ]
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['message' => 'Unauthorized'], 401);
            }

            $request->merge([
                'organization_id' => $org_id,
                'organization_learning_resource_functional_role_id' => $id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_resource_functional_role_id' =>
                'required|integer|exists:organization_learning_resource_functional_roles,organization_learning_resource_functional_role_id',

                'organization_learning_resource_id' => 'required|integer|exists:organization_learning_resources,organization_learning_resource_id',
                'organization_functional_role_id' => 'required|integer|exists:organization_functional_roles,organization_functional_role_id',
                'organization_functional_role_specialization_id' => 'required|integer|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',

                'importance_level' => 'required|in:recommended,optional,mandatory',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $learning = LearningResourceFunctionalRole::find($id);

            $learning->update($request->only([
                'organization_learning_resource_id',
                'organization_functional_role_id',
                'organization_functional_role_specialization_id',
                'importance_level',
            ]));

            return response()->json([
                'message' => 'Functional Role Updated Successfully',
                'learning' => $learning
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['message' => 'Unauthorized'], 401);
            }

            $record = LearningResourceFunctionalRole::findOrFail($id);

            // Begin transaction
            DB::beginTransaction();

            // Delete all resources with same role + specialization
            LearningResourceFunctionalRole::where('organization_id', $org_id)
                ->where('organization_functional_role_id', $record->organization_functional_role_id)
                ->where('organization_functional_role_specialization_id', $record->organization_functional_role_specialization_id)
                ->delete();

            DB::commit();

            return response()->json([
                'message' => 'Learning Functional Role and its resources deleted successfully!'
            ], 200);
        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();
            if ($e->errorInfo[1] == 1451) {
                return response()->json([
                    'error' => 'Cannot delete because it is linked with other records.'
                ], 409);
            }
            return response()->json(['error' => $e->getMessage()], 500);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
