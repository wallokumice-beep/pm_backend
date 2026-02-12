<?php

namespace App\Http\Controllers\OrganizationController;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationLeaveCategory;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OrganizationLeaveCategoryController extends Controller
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
                'module_id'       => 'leave_categories',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_leave_category_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'leave_categories');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for leave_categories', [
                    'response' => $metaData,
                    'request' => $metadataRequest->all()
                ]);

                // Fallback: manual query with basic filters
                $query = DB::table('organization_leave_categories')
                    ->where('organization_leave_categories.organization_id', $org_id)
                    ->select('organization_leave_categories.*');

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    if ($field === 'leave_category_name' || stripos($field, 'name') !== false) {
                        $field = 'organization_leave_categories.leave_category_name';
                    } elseif ($field === 'leave_category_code' || stripos($field, 'code') !== false) {
                        $field = 'organization_leave_categories.leave_category_code';
                    } elseif ($field === 'description') {
                        $field = 'organization_leave_categories.description';
                    } else {
                        $field = 'organization_leave_categories.' . $field;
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

                $page = (int) $request->input('page', 1);
                $pageSize = (int) $request->input('pageSize', 10);
                $total = $query->distinct()->count('organization_leave_categories.organization_leave_category_id');
                $totalPages = $pageSize > 0 ? (int) ceil($total / $pageSize) : 1;
                $offset = ($page - 1) * $pageSize;

                $categories = $query->distinct()
                    ->select('organization_leave_categories.*')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($categories)) {
                    return response()->json([
                        'success' => true,
                        'data' => [],
                        'pagination' => [
                            'page' => $page,
                            'limit' => $pageSize,
                            'total' => 0,
                            'totalPages' => 0,
                            'hasPrev' => false,
                            'hasNext' => false
                        ],
                        'filters' => $request->input('filters', [])
                    ], 200);
                }

                $metaData['pagination'] = [
                    'page' => $page,
                    'limit' => $pageSize,
                    'total' => $total,
                    'totalPages' => $totalPages,
                    'hasPrev' => $page > 1,
                    'hasNext' => $page < $totalPages
                ];
            } else {
                $categories = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = [
                        'page' => $request->input('page', 1),
                        'limit' => $request->input('pageSize', 10),
                        'total' => is_array($categories) ? count($categories) : 0,
                        'totalPages' => 1,
                        'hasPrev' => false,
                        'hasNext' => false
                    ];
                }
            }

            if (empty($categories)) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'pagination' => $metaData['pagination'],
                    'filters' => $request->input('filters', [])
                ], 200);
            }

            $formatted = collect($categories)->map(function ($item) {
                $row = is_array($item) ? $item : (array) $item;

                return [
                    'organization_leave_category_id' => $row['organization_leave_category_id'] ?? null,
                    'organization_id' => $row['organization_id'] ?? null,
                    'leave_category_name' => $row['leave_category_name'] ?? '',
                    'leave_category_code' => $row['leave_category_code'] ?? '',
                    'description' => $row['description'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for leave_categories', [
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
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            if($request->input('mode') == 2)
            {
                return $this->indexWithFilters($request, $org_id);
            }

            $query = OrganizationLeaveCategory::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('leave_category_name ', 'like', "%{$search}%")
                        ->orWhere('leave_category_code', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");

                });
            }
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);


            return response()->json([
                'message' => 'OK',
                'leavecategory' => $data,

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
            $organizationIds =
                $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' =>
                    'required|integer|exists:organizations,organization_id',



                'leave_category_name' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique(
                        'organization_leave_categories',
                        'leave_category_name'
                    )
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],


                'leave_category_code' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:50',
                    Rule::unique(
                        'organization_leave_categories',
                        'leave_category_code'
                    )
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],



                'description' => ['nullable', 'string', 'max:255'],
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' =>
                        $validator->errors()
                ], 422);
            }
            $data = $request->all();
            $leavecategory = OrganizationLeaveCategory::create($data);
            return response()->json([
                'message' => 'Organization Levae Category Added SuccessFully.',
                'leavecategory' => $leavecategory
            ], 201);

        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $leave_category_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_leave_category_id' => $leave_category_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_category_id' => 'required|integer|exists:organization_leave_categories,organization_leave_category_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $leavecategory = OrganizationLeaveCategory::find($leave_category_id);
            return response()->json([
                'message' => 'Organization Leave Category Found',
                'leavecategory' => $leavecategory
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $leave_category_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds =
                $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge([
                'organization_id' => $org_id,
                'organization_leave_category_id' => $leave_category_id
            ]);
            $rules = [
                'organization_id' =>
                    'required|integer|exists:organizations,organization_id',
                'organization_leave_category_id' =>
                    'required|integer|exists:organization_leave_categories,organization_leave_category_id',

                'leave_category_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique(
                        'organization_leave_categories',
                        'leave_category_name'
                    )
                        ->ignore(
                            $leave_category_id,
                            'organization_leave_category_id'
                        )
                        ->where(function ($query) use ($request) {
                            return $query->where(
                                'organization_id',
                                $request->organization_id
                            );
                        }),
                ],

                'leave_category_code' => [
                    'sometimes',
                    'string',
                    'max:100',
                    Rule::unique(
                        'organization_leave_categories',
                        'leave_category_code'
                    )
                        ->ignore(
                            $leave_category_id,
                            'organization_leave_category_id'
                        )
                        ->where(function ($query) use ($request) {
                            return $query->where(
                                'organization_id',
                                $request->organization_id
                            );
                        }),
                ],
                'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json([
                    'errors' =>
                        $validator->errors()
                ], 422);
            }
            $leavecategory =
                OrganizationLeaveCategory::find($leave_category_id);
            $leavecategory->update($request->only([
                'leave_category_code',
                'leave_category_name',
                'description',
            ]));

            return response()->json([
                'message' => 'Organization Leave Category updated
successfully.',
                'leavecategory' => $leavecategory
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function destroy(Request $request, $org_id, $leave_category_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_leave_category_id' => $leave_category_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_category_id' => 'required|integer|exists:organization_leave_categories,organization_leave_category_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $leavecategory = OrganizationLeaveCategory::find($leave_category_id);
            $leavecategory->delete();
            return response()->json([
                'message' => 'Organization Leave Category Deleted Successfully'
            ], 200); // or just remove 200 — it's the default


        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
