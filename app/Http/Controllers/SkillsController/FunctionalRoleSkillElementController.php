<?php

namespace App\Http\Controllers\SkillsController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\SkillModels\FunctionRoleSkillElement;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FunctionalRoleSkillElementController extends Controller
{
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

            $functionalRoleSkills = FunctionRoleSkillElement::where('organization_id', $org_id)
                ->with(['Role', 'RoleSpec', 'SkillElement'])
                ->orderBy('organization_functional_role_id')
                ->orderBy('organization_functional_role_specialization_id')
                ->get();

            // Group by role and specialization
            $groupedSkills = $functionalRoleSkills->groupBy(function ($item) {
                return $item->organization_functional_role_id . '_' . $item->organization_functional_role_specialization_id;
            })->map(function ($group) {
                $first = $group->first();

                return [
                    'organization_functional_role_skill_element_id' => $first->organization_functional_role_skill_element_id,
                    'organization_functional_role_id' => $first->organization_functional_role_id,
                    'organization_functional_role_specialization_id' => $first->organization_functional_role_specialization_id,
                    'functional_role_name' => $first->Role->functional_role_name ?? 'N/A',
                    'functional_role_specialization_name' => $first->RoleSpec->functional_role_specialization_name ?? 'N/A',
                    'total_skills' => $group->count(),
                    'skills' => $group->map(function ($skill) {
                        return [
                            'organization_skill_element_id' => $skill->organization_skill_element_id,
                            'skill_name' => $skill->SkillElement->skill_element_name ?? 'N/A',
                            'proficiency_level_required' => $skill->proficiency_level_required,
                            'requirement_type' => $skill->requirement_type ?? 'N/A',
                        ];
                    })->values()->toArray(),
                    'created_at' => $first->created_at,
                    'updated_at' => $group->max('updated_at'),
                ];
            })->values();

            // Apply filters if provided
            $filters = $request->input('filters', []);
            if (!empty($filters)) {
                \Log::info('Applying filters to functional role skill elements', [
                    'filters' => $filters,
                    'total_groups_before' => $groupedSkills->count()
                ]);
                
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;
                    
                    // Handle operators that don't require values
                    $requiresValue = !in_array($operator, ['is_null', 'is_not_null', 'is_empty', 'is_not_empty']);
                    if ($requiresValue && empty($value)) continue;
                    
                    $beforeCount = $groupedSkills->count();

                    $groupedSkills = $groupedSkills->filter(function ($item) use ($field, $operator, $value, $requiresValue) {
                        // Normalize field name for matching (remove spaces, underscores, and convert to lowercase)
                        $fieldNormalized = strtolower(str_replace(['_', ' ', '-'], '', $field));
                        $fieldLower = strtolower($field);
                        
                        // Map field names to actual item keys
                        $itemValue = null;
                        // Handle functional_role_name variations (including "Functional Role", "functional_role", etc.)
                        if ($fieldNormalized === 'functionalrolename' || 
                            $fieldNormalized === 'functionalrole' ||
                            $fieldLower === 'functional role' ||
                            $fieldLower === 'functional_role' ||
                            (stripos($fieldLower, 'functional') !== false && 
                             stripos($fieldLower, 'role') !== false && 
                             stripos($fieldLower, 'specialization') === false &&
                             stripos($fieldLower, 'skill') === false)) {
                            $itemValue = $item['functional_role_name'] ?? '';
                        } 
                        // Handle functional_role_specialization_name variations
                        elseif ($fieldNormalized === 'functionalrolespecializationname' || 
                                $fieldNormalized === 'functionalrolespecialization' ||
                                $fieldLower === 'functional role specialization' ||
                                $fieldLower === 'functional_role_specialization' ||
                                stripos($fieldLower, 'specialization') !== false ||
                                stripos($fieldLower, 'rolespec') !== false ||
                                (stripos($fieldLower, 'functional') !== false && 
                                 stripos($fieldLower, 'role') !== false && 
                                 stripos($fieldLower, 'specialization') !== false)) {
                            $itemValue = $item['functional_role_specialization_name'] ?? '';
                        } 
                        elseif ($fieldNormalized === 'totalskills' || stripos($field, 'total_skills') !== false || stripos($field, 'total_skill_elements') !== false) {
                            $itemValue = $item['total_skills'] ?? 0;
                        } 
                        elseif ($field === 'skills' || $field === 'skill_elements' || 
                                (stripos($field, 'skill') !== false && stripos($field, 'element') !== false) ||
                                (stripos($field, 'skill') !== false && stripos($field, 'role') === false && stripos($field, 'total') === false)) {
                            // Filter by skill element names within the skills array
                            $skills = $item['skills'] ?? [];
                            $skillNames = array_column($skills, 'skill_name');
                            $skillNamesStr = implode(' ', $skillNames);
                            
                            if ($operator === 'contains' || $operator === 'like') {
                                return stripos($skillNamesStr, $value) !== false;
                            } elseif ($operator === 'equals' || $operator === '=') {
                                if (is_array($value)) {
                                    return !empty(array_intersect(array_map('strtolower', $skillNames), array_map('strtolower', $value)));
                                }
                                return in_array(strtolower($value), array_map('strtolower', $skillNames));
                            } elseif ($operator === 'not_equals' || $operator === '!=') {
                                if (is_array($value)) {
                                    return empty(array_intersect(array_map('strtolower', $skillNames), array_map('strtolower', $value)));
                                }
                                return !in_array(strtolower($value), array_map('strtolower', $skillNames));
                            }
                            return false;
                        } else {
                            // Try direct field access
                            $itemValue = $item[$field] ?? '';
                        }
                        
                        // Handle null/empty checks
                        if ($operator === 'is_null' || $operator === 'is_empty') {
                            return empty($itemValue);
                        } elseif ($operator === 'is_not_null' || $operator === 'is_not_empty') {
                            return !empty($itemValue);
                        }
                        
                        // Normalize item value for comparison
                        $itemValueStr = strtolower(trim((string)$itemValue));
                        
                        // Convert value to array if needed for equals/not_equals
                        if (is_array($value)) {
                            // Frontend sends array for equals/not_equals operators (already lowercased)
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
                            // Single value comparison - normalize both sides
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
                        'after_count' => $groupedSkills->count()
                    ]);
                }
                
                \Log::info('All filters applied', [
                    'total_groups_after' => $groupedSkills->count()
                ]);
            }

            // Apply pagination
            $page = $request->input('page', 1);
            $pageSize = $request->input('pageSize', 10);
            $total = $groupedSkills->count();
            $totalPages = ceil($total / $pageSize);
            $offset = ($page - 1) * $pageSize;

            $paginatedSkills = $groupedSkills->slice($offset, $pageSize)->values();

            return response()->json([
                'success' => true,
                'data' => $paginatedSkills,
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
            \Log::error('Error in indexWithFilters for functional_role_skill_elements', [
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

            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthorized'
                ], 401);
            }

          
            $functionalRoleSkills = FunctionRoleSkillElement::where('organization_id', $org_id)
                ->with(['Role', 'RoleSpec', 'SkillElement'])
                ->orderBy('organization_functional_role_id')
                ->orderBy('organization_functional_role_specialization_id')
                ->get();

            // Group by role and specialization
            $groupedSkills = $functionalRoleSkills->groupBy(function ($item) {
                return $item->organization_functional_role_id . '_' . $item->organization_functional_role_specialization_id;
            })->map(function ($group) {
                $first = $group->first();

                return [
                    'organization_functional_role_skill_element_id' => $first->organization_functional_role_skill_element_id,
                    'organization_functional_role_id' => $first->organization_functional_role_id,
                    'organization_functional_role_specialization_id' => $first->organization_functional_role_specialization_id,
                    'functional_role_name' => $first->Role->functional_role_name ?? 'N/A',
                    'functional_role_specialization_name' => $first->RoleSpec->functional_role_specialization_name ?? 'N/A',
                    'total_skills' => $group->count(),
                    'skills' => $group->map(function ($skill) {
                        return [
                            'organization_skill_element_id' => $skill->organization_skill_element_id,
                            'skill_name' => $skill->SkillElement->skill_element_name ?? 'N/A',
                            'proficiency_level_required' => $skill->proficiency_level_required,
                            'requirement_type' => $skill->requirement_type ?? 'N/A',
                        ];
                    })->values()->toArray(),
                    'created_at' => $first->created_at,
                    'updated_at' => $group->max('updated_at'),
                ];
            })->values();

            return response()->json([
                'message' => 'Functional Role Skill Elements retrieved successfully.',
                'data' => $groupedSkills,
                'total' => $groupedSkills->count()
            ], 200);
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

            // Validate the main request structure
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_functional_role_id' => 'required|integer|exists:organization_functional_roles,organization_functional_role_id',
                'organization_functional_role_specialization_id' => 'required|integer|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',
                'skills' => 'required|array|min:1',
                'skills.*.organization_skill_element_id' => 'required|integer|exists:organization_skill_elements,organization_skill_element_id',
                'skills.*.proficiency_level_required' => 'required|in:Beginner,Intermediate,Advanced,Expert',

                'skills.*.requirement_type' => 'required|in:must_have,preferred,optional',
            ], [
                'skills.required' => 'At least one skill must be selected.',
                'skills.*.organization_skill_element_id.required' => 'Skill Element is required for each entry.',
                'skills.*.organization_skill_element_id.exists' => 'Selected skill Element does not exist.',
                'skills.*.proficiency_level_required.required' => 'Proficiency level is required for each skill.',
                'skills.*.proficiency_level_required.in' => 'Invalid proficiency level selected.',
                'skills.*.requirement_type.required' => 'Requirement Type is required for each skill.',
                'skills.*.requirement_type.in' => 'Invalid Requirement level selected.',

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            // Start database transaction
            DB::beginTransaction();

            $createdSkills = [];
            $skills = $request->input('skills');

            foreach ($skills as $index => $skillData) {
                // Check for duplicate skill assignment to same role
                $existingSkill = FunctionRoleSkillElement::where([
                    'organization_id' => $org_id,
                    'organization_functional_role_id' => $request->organization_functional_role_id,
                    'organization_functional_role_specialization_id' => $request->organization_functional_role_specialization_id,
                    'organization_skill_element_id' => $skillData['organization_skill_element_id']
                ])->first();

                if ($existingSkill) {
                    DB::rollBack();
                    return response()->json([
                        'errors' => [
                            "skills.{$index}.organization_skill_element_id" => [
                                "This skill element is already assigned to the selected role and specialization."
                            ]
                        ]
                    ], 422);
                }

                // Prepare data for creation
                $data = [
                    'organization_id' => $org_id,
                    'organization_entity_id' => $request->organization_entity_id,
                    'organization_functional_role_id' => $request->organization_functional_role_id,
                    'organization_functional_role_specialization_id' => $request->organization_functional_role_specialization_id,
                    'organization_skill_element_id' => $skillData['organization_skill_element_id'],
                    'proficiency_level_required' => $skillData['proficiency_level_required'],
                    'requirement_type' => $skillData['requirement_type'],
                ];

                $createdSkill = FunctionRoleSkillElement::create($data);
                $createdSkills[] = $createdSkill;
            }

            // Commit transaction
            DB::commit();

            return response()->json([
                'message' => count($createdSkills) > 1
                    ? count($createdSkills) . ' skills elements assigned to role successfully.'
                    : 'Skill element assigned to role successfully.',
                'data' => $createdSkills
            ], 201);
        } catch (\Exception $e) {
            // Rollback transaction on error
            DB::rollBack();

            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }



    public function show(Request $request, $org_id, $id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthorized'
                ], 401);
            }

            // Find the main skill record
            $functionalRoleSkill = FunctionRoleSkillElement::where('organization_id', $org_id)
                ->where('organization_functional_role_skill_element_id', $id)
                ->with(['Role', 'RoleSpec', 'SkillElement'])
                ->firstOrFail();

            // Get all skills for the same role and specialization
            $allSkills = FunctionRoleSkillElement::where('organization_id', $org_id)
                ->where('organization_functional_role_id', $functionalRoleSkill->organization_functional_role_id)
                ->where('organization_functional_role_specialization_id', $functionalRoleSkill->organization_functional_role_specialization_id)
                ->with('SkillElement')
                ->get();

            // Format the response to match frontend structure
            $formattedData = [
                'organization_functional_role_id' => $functionalRoleSkill->organization_functional_role_id,
                'organization_functional_role_specialization_id' => $functionalRoleSkill->organization_functional_role_specialization_id,
                'organization_entity_id' => $functionalRoleSkill->organization_entity_id,
                'skills' => $allSkills->map(function ($skill) {
                    return [
                        'organization_skill_element_id' => $skill->organization_skill_element_id,
                        'proficiency_level_required' => $skill->proficiency_level_required,
                        'requirement_type' => $skill->requirement_type,
                        'skill_element_name' => $skill->SkillElement->skill_element_name ?? null,
                    ];
                })->toArray(),
                'functional_role' => [
                    'organization_functional_role_id' => $functionalRoleSkill->Role->organization_functional_role_id ?? null,
                    'functional_role_name' => $functionalRoleSkill->Role->functional_role_name ?? null,
                ],
                'functional_role_specialization' => [
                    'organization_functional_role_specialization_id' => $functionalRoleSkill->RoleSpec->organization_functional_role_specialization_id ?? null,
                    'functional_role_specialization_name' => $functionalRoleSkill->RoleSpec->functional_role_specialization_name ?? null,
                ],
            ];

            return response()->json([
                'message' => 'Functional Role Skills retrieved successfully.',
                'skill' => $formattedData
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'error' => 'Functional Role Skill not found.'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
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
                return response()->json([
                    'message' => 'Unauthorized'
                ], 401);
            }

            // Find the main record to get role and specialization info
            $mainRecord = FunctionRoleSkillElement::where('organization_id', $org_id)
                ->where('organization_functional_role_skill_element_id', $id)
                ->firstOrFail();

            $request->merge(['organization_id' => $org_id]);

            // Validate the main request structure
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_functional_role_id' => 'required|integer|exists:organization_functional_roles,organization_functional_role_id',
                'organization_functional_role_specialization_id' => 'required|integer|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',
                'skills' => 'required|array|min:1',
                'skills.*.organization_skill_element_id' => 'required|integer|exists:organization_skill_elements,organization_skill_element_id',
                'skills.*.proficiency_level_required' => 'required|in:Beginner,Intermediate,Advanced,Expert',
                'skills.*.requirement_type' => 'required|in:must_have,preferred,optional',
            ], [
                'skills.required' => 'At least one skill must be selected.',
                'skills.*.organization_skill_element_id.required' => 'Skill element is required for each entry.',
                'skills.*.organization_skill_element_id.exists' => 'Selected skill element does not exist.',
                'skills.*.proficiency_level_required.required' => 'Proficiency level is required for each skill.',
                'skills.*.proficiency_level_required.in' => 'Invalid proficiency level selected.',
                 'skills.*.requirement_type.required' => 'requirement Type is required for each skill.',
                'skills.*.requirement_type.in' => 'Invalid requirement type  selected.',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            // Start database transaction
            DB::beginTransaction();

            $skills = $request->input('skills');

            // Check for duplicate skills in the same request
            $skillIds = array_column($skills, 'organization_skill_element_id');
            if (count($skillIds) !== count(array_unique($skillIds))) {
                DB::rollBack();
                return response()->json([
                    'errors' => [
                        'skills' => ['Duplicate skills elements detected. Each skill can only be added once.']
                    ]
                ], 422);
            }

            // Delete existing skills for this role and specialization
            FunctionRoleSkillElement::where([
                'organization_id' => $org_id,
                'organization_functional_role_id' => $request->organization_functional_role_id,
                'organization_functional_role_specialization_id' => $request->organization_functional_role_specialization_id,
            ])->delete();

            $createdSkills = [];

            foreach ($skills as $index => $skillData) {
                // Prepare data for creation
                $data = [
                    'organization_id' => $org_id,
                    'organization_entity_id' => $request->organization_entity_id,
                    'organization_functional_role_id' => $request->organization_functional_role_id,
                    'organization_functional_role_specialization_id' => $request->organization_functional_role_specialization_id,
                    'organization_skill_element_id' => $skillData['organization_skill_element_id'],
                    'proficiency_level_required' => $skillData['proficiency_level_required'],
                    'requirement_type' => $skillData['requirement_type'],
                  
                   
                ];

                $createdSkill = FunctionRoleSkillElement::create($data);
                $createdSkills[] = $createdSkill->load('SkillElement', 'Role', 'RoleSpec');
            }

            // Commit transaction
            DB::commit();

            return response()->json([
                'message' => count($createdSkills) > 1
                    ? count($createdSkills) . ' skills element updated successfully.'
                    : 'Skill element updated successfully.',
                'data' => $createdSkills
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'error' => ' Skill Element not found.'
            ], 404);
        } catch (\Exception $e) {
            // Rollback transaction on error
            DB::rollBack();

            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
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
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_functional_role_skill_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_functional_role_skill_element_id' => 'required|integer|exists:organization_functional_role_skill_elements,organization_functional_role_skill_element_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $category = FunctionRoleSkillElement::find($id);
            $category->delete();
            return response()->json([
                'message' => 'Functional Role Skill Element  Deleted SuccessFully !'
            ], 200);
        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete Functional Role Skill because it is linked with other records. Please delete dependent records first.'
                ], 409); // 409 Conflict
            }

            // For other exceptions
            return response()->json([
                'error' => 'Failed to delete ownership type.',
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }
}
