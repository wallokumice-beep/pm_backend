<?php
namespace App\Http\Controllers\LearningController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\LearningModels\LearningProvider;
use App\Models\LearningModels\LearningProviderType;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LearningProvideController extends Controller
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

            $metadataRequest = new Request([
                'module_id'       => 'learning_providers',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_learning_provider_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'learning_providers');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for learning_providers', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters and joins
                $query = DB::table('organization_learning_providers')
                    ->leftJoin('organization_learning_provider_types', 'organization_learning_providers.organization_learning_provider_type_id', '=', 'organization_learning_provider_types.organization_learning_provider_type_id')
                    ->where('organization_learning_providers.organization_id', $org_id)
                    ->select(
                        'organization_learning_providers.*',
                        'organization_learning_provider_types.provider_type_name'
                    );

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    // Handle provider type name filter (from joined table)
                    if ($field === 'provider_type_name' || stripos($field, 'provider_type') !== false) {
                        $field = 'organization_learning_provider_types.provider_type_name';
                    } elseif ($field === 'provider_name') {
                        $field = 'organization_learning_providers.provider_name';
                    } elseif ($field === 'website_url') {
                        $field = 'organization_learning_providers.website_url';
                    } elseif ($field === 'description') {
                        $field = 'organization_learning_providers.description';
                    } else {
                        $field = 'organization_learning_providers.' . $field;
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
                $total = $query->distinct()->count('organization_learning_providers.organization_learning_provider_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $providers = $query->distinct()
                    ->select(
                        'organization_learning_providers.*',
                        'organization_learning_provider_types.provider_type_name'
                    )
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($providers)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch providers data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $providers = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($providers), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($providers)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedProviders = collect($providers)->map(function ($provider) {
                $providerArray = is_array($provider) ? $provider : (array) $provider;

                return [
                    'organization_learning_provider_id' => $providerArray['organization_learning_provider_id'],
                    'organization_id' => $providerArray['organization_id'] ?? null,
                    'provider_name' => $providerArray['provider_name'] ?? '',
                    'provider_type_name' => $providerArray['provider_type_name'] ?? '',
                    'website_url' => $providerArray['website_url'] ?? '',
                    'description' => $providerArray['description'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedProviders,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for learning_providers', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch providers data',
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

            $query = LearningProvider::with('SkillProviderType')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('provider_name', 'like', "%{$search}%");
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

                  'organization_learning_provider_type_id' => 'nullable|integer|exists:organization_learning_provider_types,organization_learning_provider_type_id',


                'provider_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = LearningProvider::where('organization_id', $org_id)
                            ->where('provider_name', $value)
                            ->exists();

                        if ($exists) {
                            $fail('provider name already exists.');
                        }
                    }
                ],

                'provider_short_name' => [
                    'nullable',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = LearningProvider::where('organization_id', $org_id)
                            ->where('provider_short_name', $value)
                            ->exists();
                        if ($exists) {
                            $fail('provider short name already exists.');
                        }
                    }
                ],

                'website_url'=>'nullable|string|max:255',

                'description' => 'nullable|string',

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->all();
          LearningProvider::create($data);
            return response()->json([
                'message' => 'Learning Provider Added Successfully.',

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
            $request->merge(['organization_id' => $org_id, 'organization_learning_provider_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_provider_id' => 'required|integer|exists:organization_learning_providers,organization_learning_provider_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $learning = LearningProvider::find($id);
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
                'organization_learning_provider_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_provider_id' => 'required|integer|exists:organization_learning_providers,organization_learning_provider_id',
                'organization_learning_provider_type_id' => 'required|integer|exists:organization_learning_provider_types,organization_learning_provider_type_id',
                'provider_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = LearningProvider::where('organization_id', $org_id)
                            ->where('provider_name', $value)
                            ->where('organization_learning_provider_id', '!=', $id)
                            ->exists();

                        if ($exists) {
                            $fail('provider name already exists.');
                        }
                    }
                ],
                'provider_short_name' => [
                    'nullable',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = LearningProvider::where('organization_id', $org_id)
                            ->where('provider_short_name', $value)
                            ->where('organization_learning_provider_id', '!=', $id)
                            ->exists();

                        if ($exists) {
                            $fail('learning provider short name already exists.');
                        }
                    }
                ],
                'website_url'=>'nullable|string',
                'description' => 'nullable|string',


            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $learning = LearningProvider::find($id);
            $learning->update(attributes: $request->only([
                'provider_name',
                'provider_short_name',
                'website_url',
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
                'organization_learning_provider_id' => $id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_learning_provider_id' => 'required|integer|exists:organization_learning_providers,organization_learning_provider_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Fetch the category
            $learning = LearningProvider::findOrFail($id);
            $learning->delete();

            DB::commit();

            return response()->json([
                'message' => 'Learning Provider deleted successfully!'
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
