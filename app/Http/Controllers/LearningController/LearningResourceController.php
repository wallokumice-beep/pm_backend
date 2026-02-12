<?php

namespace App\Http\Controllers\LearningController;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\LearningModels\LearningProviderType;
use App\Models\LearningModels\LearningResources;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LearningResourceController extends Controller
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
            
            // Check if we have a provider_name filter - if so, use fallback query directly
            // since metadata engine might not handle joined fields correctly
            $hasProviderFilter = false;
            foreach ($filters as $filter) {
                $field = $filter['field'] ?? '';
                if ($field === 'provider_name' || stripos($field, 'provider') !== false) {
                    $hasProviderFilter = true;
                    break;
                }
            }

            $metadataRequest = new Request([
                'module_id'       => 'learning_resources',
                'organization_id' => $org_id,
                'filters'         => $filters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_learning_resource_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'learning_resources');
            $metaData = json_decode($metadataResponse->getContent(), true);

            // If we have a provider_name filter, always use fallback query for accurate filtering
            if ($hasProviderFilter || !isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for learning_resources', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters and joins
                $query = DB::table('organization_learning_resources')
                    ->leftJoin('organization_learning_providers', 'organization_learning_resources.organization_learning_provider_id', '=', 'organization_learning_providers.organization_learning_provider_id')
                    ->where('organization_learning_resources.organization_id', $org_id)
                    ->select(
                        'organization_learning_resources.*',
                        'organization_learning_providers.provider_name'
                    );

                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    // Handle provider name filter (from joined table)
                    if ($field === 'provider_name' || stripos($field, 'provider') !== false) {
                        $field = 'organization_learning_providers.provider_name';
                    } elseif ($field === 'resource_title') {
                        $field = 'organization_learning_resources.resource_title';
                    } elseif ($field === 'resource_type') {
                        $field = 'organization_learning_resources.resource_type';
                    } elseif ($field === 'resource_url') {
                        $field = 'organization_learning_resources.resource_url';
                    } elseif ($field === 'duration_minutes') {
                        $field = 'organization_learning_resources.duration_minutes';
                    } else {
                        $field = 'organization_learning_resources.' . $field;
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
                $total = $query->distinct()->count('organization_learning_resources.organization_learning_resource_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $resources = $query->distinct()
                    ->select(
                        'organization_learning_resources.*',
                        'organization_learning_providers.provider_name'
                    )
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($resources)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch resources data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $resources = $metaData['data'] ?? [];
                
                // Ensure provider_name is loaded from relationship if metadata engine succeeded
                // Check if we need to load provider names
                $needsProviderName = false;
                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    if ($field === 'provider_name' || stripos($field, 'provider') !== false) {
                        $needsProviderName = true;
                        break;
                    }
                }
                
                // If provider_name is not in the data but we need it, load it
                if ($needsProviderName && !empty($resources)) {
                    $resourceIds = collect($resources)->pluck('organization_learning_resource_id')->toArray();
                    $providers = DB::table('organization_learning_resources')
                        ->leftJoin('organization_learning_providers', 'organization_learning_resources.organization_learning_provider_id', '=', 'organization_learning_providers.organization_learning_provider_id')
                        ->whereIn('organization_learning_resources.organization_learning_resource_id', $resourceIds)
                        ->select(
                            'organization_learning_resources.organization_learning_resource_id',
                            'organization_learning_providers.provider_name'
                        )
                        ->get()
                        ->keyBy('organization_learning_resource_id');
                    
                    $resources = collect($resources)->map(function ($resource) use ($providers) {
                        $resourceArray = is_array($resource) ? $resource : (array) $resource;
                        $resourceId = $resourceArray['organization_learning_resource_id'];
                        if (isset($providers[$resourceId])) {
                            $resourceArray['provider_name'] = $providers[$resourceId]->provider_name ?? '';
                        }
                        return $resourceArray;
                    })->toArray();
                }
                
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($resources), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($resources)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedResources = collect($resources)->map(function ($resource) {
                $resourceArray = is_array($resource) ? $resource : (array) $resource;

                return [
                    'organization_learning_resource_id' => $resourceArray['organization_learning_resource_id'],
                    'organization_id' => $resourceArray['organization_id'] ?? null,
                    'provider_name' => $resourceArray['provider_name'] ?? '',
                    'resource_title' => $resourceArray['resource_title'] ?? '',
                    'resource_type' => $resourceArray['resource_type'] ?? '',
                    'resource_url' => $resourceArray['resource_url'] ?? '',
                    'duration_minutes' => $resourceArray['duration_minutes'] ?? null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedResources,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for learning_resources', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch resources data',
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

            $query = LearningResources::with('Provider')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('resource_short_name', 'like', "%{$search}%");
                });
            }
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

                'organization_learning_provider_id' => 'nullable|integer|exists:organization_learning_providers,organization_learning_provider_id',

                'resource_title' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = LearningResources::where('organization_id', $org_id)
                            ->where('resource_title', $value)
                            ->exists();

                        if ($exists) {
                            $fail('title already exists.');
                        }
                    }
                ],

                'resource_short_name' => [
                    'nullable',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = LearningResources::where('organization_id', $org_id)
                            ->where('resource_short_name', $value)
                            ->exists();

                        if ($exists) {
                            $fail('title already exists.');
                        }
                    }
                ],

                'difficulty_level' => 'nullable|in:Beginner,Intermediate,Advanced,Expert',
                'resource_type' => 'nullable|in:course,video,playlist,article,document,classroom_training,certification_prep',
                'resource_url' => 'nullable|string|max:500|url',
                'duration_minutes' => 'nullable|numeric|min:0|max:999999.99',
                'resource_cost_type' => 'required|in:free,paid',
                'cost' => 'nullable|required_if:resource_cost_type,paid|numeric|min:0|max:99999999.99',
                'certification_available' => 'nullable|boolean',
                'tags' => 'nullable|string|max:255',
                'description' => 'nullable|string|max:255',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->all();
            LearningResources::create($data);
            return response()->json([
                'message' => 'Learning resources Added Successfully.',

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
            $request->merge(['organization_id' => $org_id, 'organization_learning_resource_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_resource_id' => 'required|integer|exists:organization_learning_resources,organization_learning_resource_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $learning = LearningResources::find($id);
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
                'organization_learning_resource_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_resource_id' => 'required|integer|exists:organization_learning_resources,organization_learning_resource_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',

                'organization_learning_provider_id' => 'nullable|integer|exists:organization_learning_providers,organization_learning_provider_id',

                'resource_title' => [
                    'nullable',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = LearningResources::where('organization_id', $org_id)
                            ->where('resource_title', $value)
                            ->where('organization_learning_resource_id', '!=', $id) // ← IMPORTANT
                            ->exists();

                        if ($exists) {
                            $fail('title already exists.');
                        }
                    }
                ],

                'resource_short_name' => [
                    'nullable',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = LearningResources::where('organization_id', $org_id)
                            ->where('resource_short_name', $value)
                            ->where('organization_learning_resource_id', '!=', $id) // ← IMPORTANT
                            ->exists();

                        if ($exists) {
                            $fail('title already exists.');
                        }
                    }
                ],


                'difficulty_level' => 'nullable|in:Beginner,Intermediate,Advanced,Expert',
                'resource_type' => 'nullable|in:course,video,playlist,article,document,classroom_training,certification_prep',
                'resource_url' => 'nullable|string|max:500|url',
                'duration_minutes' => 'nullable|numeric|min:0|max:999999.99',
                'resource_cost_type' => 'required|in:free,paid',
                'cost' => 'nullable|required_if:resource_cost_type,paid|numeric|min:0|max:99999999.99',
                'certification_available' => 'nullable|boolean',
                'tags' => 'nullable|string|max:255',
                'description' => 'nullable|string|max:255',


            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $learning = LearningResources::find($id);
            $learning->update(attributes: $request->only([
                'organization_learning_provider_id',
                'resource_title',
                'resource_short_name',
                'resource_type',
                'difficulty_level',
                'resource_url',
                'duration_minutes',
                'resource_cost_type',
                'cost',
                'certification_available',
                'tags',
                'description'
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
                'organization_learning_resource_id' => $id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_resource_id' => 'required|integer|exists:organization_learning_resources,organization_learning_resource_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Fetch the category
            $learning = LearningResources::findOrFail($id);
            $learning->delete();

            DB::commit();

            return response()->json([
                'message' => 'Learning Resources deleted successfully!'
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
