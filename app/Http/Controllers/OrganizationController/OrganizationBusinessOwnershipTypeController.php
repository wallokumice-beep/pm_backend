<?php

namespace App\Http\Controllers\OrganizationController;

use App\Models\OrganizationModel\OrganizationBusinessOwnnershipType;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OrganizationBusinessOwnershipTypeController extends Controller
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
                'module_id'       => 'business_ownership_types',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_business_ownership_type_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'business_ownership_types');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for business_ownership_types', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters
                $query = DB::table('organization_business_ownership_types')
                    ->leftJoin('general_business_ownership_type_categories', 'organization_business_ownership_types.general_business_ownership_type_category_id', '=', 'general_business_ownership_type_categories.general_business_ownership_type_category_id')
                    ->where('organization_business_ownership_types.organization_id', $org_id)
                    ->select(
                        'organization_business_ownership_types.*',
                        'general_business_ownership_type_categories.business_ownership_type_category_name',
                        'general_business_ownership_type_categories.general_business_ownership_type_category_id'
                    );

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    // Handle category filtering - map to category name column
                    if (stripos($field, 'category') !== false) {
                        // Map any category-related field to the category name column
                        $field = 'general_business_ownership_type_categories.business_ownership_type_category_name';
                    } elseif ($field === 'organization_business_ownership_type_name' || (stripos($field, 'name') !== false && stripos($field, 'category') === false)) {
                        $field = 'organization_business_ownership_types.organization_business_ownership_type_name';
                    } else {
                        $field = 'organization_business_ownership_types.' . $field;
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
                $total = $query->distinct()->count('organization_business_ownership_types.organization_business_ownership_type_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $types = $query->distinct()
                    ->select(
                        'organization_business_ownership_types.*',
                        'general_business_ownership_type_categories.business_ownership_type_category_name',
                        'general_business_ownership_type_categories.general_business_ownership_type_category_id'
                    )
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($types)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch business ownership types data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $types = $metaData['data'] ?? [];
                
                // If metadata engine returns data, ensure category relationship is loaded
                if (!empty($types)) {
                    $typeIds = collect($types)->pluck('organization_business_ownership_type_id')->toArray();
                    $categoriesMap = DB::table('organization_business_ownership_types')
                        ->leftJoin('general_business_ownership_type_categories', 'organization_business_ownership_types.general_business_ownership_type_category_id', '=', 'general_business_ownership_type_categories.general_business_ownership_type_category_id')
                        ->whereIn('organization_business_ownership_types.organization_business_ownership_type_id', $typeIds)
                        ->select(
                            'organization_business_ownership_types.organization_business_ownership_type_id',
                            'general_business_ownership_type_categories.business_ownership_type_category_name',
                            'general_business_ownership_type_categories.general_business_ownership_type_category_id'
                        )
                        ->get()
                        ->keyBy('organization_business_ownership_type_id')
                        ->toArray();
                    
                    // Merge category data into types
                    foreach ($types as &$type) {
                        $typeArray = is_array($type) ? $type : (array) $type;
                        $typeId = $typeArray['organization_business_ownership_type_id'] ?? null;
                        if ($typeId && isset($categoriesMap[$typeId])) {
                            $categoryData = (array) $categoriesMap[$typeId];
                            $type['business_ownership_type_category_name'] = $categoryData['business_ownership_type_category_name'] ?? null;
                            $type['general_business_ownership_type_category_id'] = $categoryData['general_business_ownership_type_category_id'] ?? null;
                        }
                    }
                    unset($type);
                }
                
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($types), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($types)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedTypes = collect($types)->map(function ($type) {
                $typeArray = is_array($type) ? $type : (array) $type;

                return [
                    'organization_business_ownership_type_id' => $typeArray['organization_business_ownership_type_id'],
                    'organization_id' => $typeArray['organization_id'] ?? null,
                    'organization_business_ownership_type_name' => $typeArray['organization_business_ownership_type_name'] ?? '',
                    'general_business_ownership_type_category_id' => $typeArray['general_business_ownership_type_category_id'] ?? null,
                    'business_ownership_type_category_name' => $typeArray['business_ownership_type_category_name'] ?? null,
                    'business_ownership_type_category' => $typeArray['business_ownership_type_category_name'] ?? null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedTypes,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for business_ownership_types', [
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
                    'messages' => 'Unauthenticated'
                ], 401);
            }

            // Merge org_id from route into request for validation
            $request->merge(['organization_id' => $org_id,]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
           $query = OrganizationBusinessOwnnershipType::with('generalownershipCategory')->where('organization_id', $org_id);
           
            $search = $request->input('search');
             if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('organization_business_ownership_type_name', 'like', "%{$search}%");
                });
            }
             $data = $query->orderBy('created_at', 'desc')->get();
            return response()->json([
                'message' => 'OK',
                'businessownershiptype' => $data,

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

            // Check if the user has access to this organization
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthorized'
                ], 401);
            }

            // Merge org ID into request so validation rules can use it
            $request->merge(['organization_id' => $org_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_business_ownership_type_name' => [
                    'required',
                    'string',
                    'max:100',
                    Rule::unique('organization_business_ownership_types', 'organization_business_ownership_type_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],

                'general_business_ownership_type_category_id' => 'required|integer|exists:general_business_ownership_type_categories,general_business_ownership_type_category_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->only([
                'organization_id',
                'organization_business_ownership_type_name',
                'general_business_ownership_type_category_id',
            ]);

            $ownershipType = OrganizationBusinessOwnnershipType::create($data);

            return response()->json([
                'message' => 'Business Ownership Type Added Successfully.',
                'businessOwnershipType' => $ownershipType
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $ownership_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }

            $request->merge(['organization_id' => $org_id, 'organization_business_ownership_type_id' => $ownership_type_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_business_ownership_type_id' => 'required|integer|exists:organization_business_ownership_types,organization_business_ownership_type_id',


            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $businessownershiptype = OrganizationBusinessOwnnershipType::find($ownership_type_id);
            //   $businessownershiptype->load('generalownershipCategory');
            return response()->json([
                'message' => 'Organization Business Ownership Type',
                'businessownershiptype' => $businessownershiptype
            ], status: 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    // update the orgaization 
    public function update(Request $request, $org_id, $ownership_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_business_ownership_type_id' => $ownership_type_id]);

            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_business_ownership_type_id' => 'required|integer|exists:organization_business_ownership_types,organization_business_ownership_type_id',
                'organization_business_ownership_type_name' => [
                    'sometimes',
                    'string',
                    'max:100',
                    Rule::unique('organization_business_ownership_types', 'organization_business_ownership_type_name')
                        ->ignore($ownership_type_id, 'organization_business_ownership_type_id') // allow updating own name
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'general_business_ownership_type_category_id' => 'required|integer|exists:general_business_ownership_type_categories,general_business_ownership_type_category_id',

            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $businessownership = OrganizationBusinessOwnnershipType::find($ownership_type_id);
            $businessownership->update($request->only([
                'organization_business_ownership_type_name',
                'general_business_ownership_type_category_id',
            ]));

            return response()->json([
                'message' => 'Business Ownership Type updated successfully.',
                'businessownership' => $businessownership
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    // delete the orgaization  
    public function destroy(Request $request, $org_id, $ownership_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_business_ownership_type_id' => $ownership_type_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                   'organization_business_ownership_type_id' => 'required|integer|exists:organization_business_ownership_types,organization_business_ownership_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $businessownership = OrganizationBusinessOwnnershipType::find($ownership_type_id);
            $businessownership->delete();
            return response()->json([
                'message' => 'Business Ownership Type Deleted Successfully'
            ], 200); // or just remove 200 — it's the default


        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

}
