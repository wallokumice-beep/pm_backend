<?php

namespace App\Http\Controllers\LearningController;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\LearningModels\LearningResourceFunctionalRole;
use App\Models\LearningModels\LearningResourceSkillElement;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LearningResourceSkillElementController extends Controller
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

            $filters = $request->input('filters', []);
            
            // Check if we have a resource_name or learning_resource filter - if so, use fallback query directly
            // since metadata engine might not handle joined fields correctly
            $hasResourceFilter = false;
            foreach ($filters as $filter) {
                $field = $filter['field'] ?? '';
                if ($field === 'resource_name' || 
                    $field === 'learning_resource' ||
                    stripos($field, 'resource') !== false) {
                    $hasResourceFilter = true;
                    break;
                }
            }

            $metadataRequest = new Request([
                'module_id'       => 'learning_resource_skill_elements',
                'organization_id' => $org_id,
                'filters'         => $filters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_learning_resource_skill_element_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'learning_resource_skill_elements');
            $metaData = json_decode($metadataResponse->getContent(), true);

            // If we have a resource_name filter, always use fallback query for accurate filtering
            if ($hasResourceFilter || !isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for learning_resource_skill_elements', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters and joins
                $query = DB::table('organization_learning_resource_skill_elements')
                    ->leftJoin('organization_learning_resources', 'organization_learning_resource_skill_elements.organization_learning_resource_id', '=', 'organization_learning_resources.organization_learning_resource_id')
                    ->leftJoin('organization_skill_elements', 'organization_learning_resource_skill_elements.organization_skill_element_id', '=', 'organization_skill_elements.organization_skill_element_id')
                    ->where('organization_learning_resource_skill_elements.organization_id', $org_id)
                    ->select(
                        'organization_learning_resource_skill_elements.*',
                        'organization_learning_resources.resource_title as resource_name',
                        'organization_skill_elements.skill_element_name as skill_element'
                    );

                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    // Handle resource name filter (from joined table)
                    // Map various field name variations to the correct column
                    if ($field === 'resource_name' || 
                        $field === 'learning_resource' ||
                        $field === 'resource_title' ||
                        (stripos($field, 'resource') !== false && 
                         stripos($field, 'skill') === false && 
                         stripos($field, 'element') === false)) {
                        $field = 'organization_learning_resources.resource_title';
                    } elseif ($field === 'skill_element' || 
                              $field === 'skill_element_name' ||
                              (stripos($field, 'skill_element') !== false || 
                               (stripos($field, 'skill') !== false && stripos($field, 'element') !== false))) {
                        $field = 'organization_skill_elements.skill_element_name';
                    } else {
                        $field = 'organization_learning_resource_skill_elements.' . $field;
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
                $total = $query->distinct()->count('organization_learning_resource_skill_elements.organization_learning_resource_skill_element_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $skillElements = $query->distinct()
                    ->select(
                        'organization_learning_resource_skill_elements.*',
                        'organization_learning_resources.resource_title as resource_name',
                        'organization_skill_elements.skill_element_name as skill_element'
                    )
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($skillElements)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch skill elements data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $skillElements = $metaData['data'] ?? [];
                
                // Ensure resource_name and skill_element are loaded from relationships if metadata engine succeeded
                // Check if we need to load these fields
                $needsResourceName = false;
                $needsSkillElement = false;
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    if ($field === 'resource_name' || $field === 'learning_resource' || stripos($field, 'resource') !== false) {
                        $needsResourceName = true;
                    }
                    if ($field === 'skill_element' || stripos($field, 'skill_element') !== false) {
                        $needsSkillElement = true;
                    }
                }
                
                // If resource_name or skill_element is not in the data but we need it, load it
                if (($needsResourceName || $needsSkillElement) && !empty($skillElements)) {
                    $skillElementIds = collect($skillElements)->pluck('organization_learning_resource_skill_element_id')->toArray();
                    $joinedData = DB::table('organization_learning_resource_skill_elements')
                        ->leftJoin('organization_learning_resources', 'organization_learning_resource_skill_elements.organization_learning_resource_id', '=', 'organization_learning_resources.organization_learning_resource_id')
                        ->leftJoin('organization_skill_elements', 'organization_learning_resource_skill_elements.organization_skill_element_id', '=', 'organization_skill_elements.organization_skill_element_id')
                        ->whereIn('organization_learning_resource_skill_elements.organization_learning_resource_skill_element_id', $skillElementIds)
                        ->select(
                            'organization_learning_resource_skill_elements.organization_learning_resource_skill_element_id',
                            'organization_learning_resources.resource_title as resource_name',
                            'organization_skill_elements.skill_element_name as skill_element'
                        )
                        ->get()
                        ->keyBy('organization_learning_resource_skill_element_id');
                    
                    $skillElements = collect($skillElements)->map(function ($skillElement) use ($joinedData) {
                        $skillElementArray = is_array($skillElement) ? $skillElement : (array) $skillElement;
                        $skillElementId = $skillElementArray['organization_learning_resource_skill_element_id'];
                        if (isset($joinedData[$skillElementId])) {
                            $skillElementArray['resource_name'] = $joinedData[$skillElementId]->resource_name ?? '';
                            $skillElementArray['skill_element'] = $joinedData[$skillElementId]->skill_element ?? '';
                        }
                        return $skillElementArray;
                    })->toArray();
                }
                
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($skillElements), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($skillElements)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedSkillElements = collect($skillElements)->map(function ($skillElement) {
                $skillElementArray = is_array($skillElement) ? $skillElement : (array) $skillElement;

                return [
                    'organization_learning_resource_skill_element_id' => $skillElementArray['organization_learning_resource_skill_element_id'],
                    'organization_id' => $skillElementArray['organization_id'] ?? null,
                    'resource_name' => $skillElementArray['resource_name'] ?? '',
                    'skill_element' => $skillElementArray['skill_element'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedSkillElements,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for learning_resource_skill_elements', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch skill elements data',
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

            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
             $query = LearningResourceSkillElement::with('Resources', 'SkillElement')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            if ($per !== 'all') {
                $query->orderBy('created_at', 'desc');
                $data = ($per === 'all')
                    ? $query->get()
                    : $query->paginate((int) $per);
            } else {
                $data = $query->orderBy('created_at', 'desc')->get();
            }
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
                return response()->json([
                    'message' => 'Unauthorized'
                ], 401);
            }

            $request->merge(['organization_id' => $org_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_learning_resource_id' => 'nullable|integer|exists:organization_learning_resources,organization_learning_resource_id',
                'organization_skill_element_id' => 'nullable|integer|exists:organization_skill_elements,organization_skill_element_id',

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->all();
            LearningResourceSkillElement::create($data);
            return response()->json([
                'message' => 'Learning resources Functional Role Added Successfully.',

            ], 201);
        } catch (\Exception $e) {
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
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_learning_resource_skill_element_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_resource_skill_element_id' => 'required|integer|exists:organization_learning_resource_skill_elements,organization_learning_resource_skill_element_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $learning = LearningResourceSkillElement::find($id);
            return response()->json([
                'learning' => $learning
            ], 200);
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
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge([
                'organization_id' => $org_id,
                'organization_learning_resource_skill_element_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_resource_skill_element_id' => 'required|integer|exists:organization_learning_resource_skill_elements,organization_learning_resource_skill_element_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_learning_resource_id' => 'nullable|integer|exists:organization_learning_resources,organization_learning_resource_id',
                'organization_skill_element_id' => 'nullable|integer|exists:organization_skill_elements,organization_skill_element_id',



            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $learning = LearningResourceSkillElement::find($id);
            $learning->update(attributes: $request->only([
                'organization_learning_resource_id',
                'organization_skill_element_id',

            ]));
            return response()->json([
                'learning' => $learning
            ], 201);
        } catch (\Exception $e) {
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
            $request->merge([
                'organization_id' => $org_id,
                'organization_learning_resource_skill_element_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_resource_skill_element_id' => 'required|integer|exists:organization_learning_resource_skill_elements,organization_learning_resource_skill_element_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $learning = LearningResourceSkillElement::findOrFail($id);
            $learning->delete();
            DB::commit();
            return response()->json([
                'message' => 'Learning Resources Skill Element deleted successfully!'
            ], 200);
        } catch (Exception $e) {

            DB::rollBack();

            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                return response()->json([
                    'error' => 'Cannot delete learning because it is linked with other records.'
                ], 409);
            }

            return response()->json([
                'error' => 'Failed to delete category.',
                'exception' => $e->getMessage()
            ], 500);
        }
    }
}
