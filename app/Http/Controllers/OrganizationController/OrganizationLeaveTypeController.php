<?php

namespace App\Http\Controllers\OrganizationController;

use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationLeaveType;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OrganizationLeaveTypeController extends Controller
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
                'module_id'       => 'leave_types',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_leave_type_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'leave_types');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for leave_types', [
                    'response' => $metaData,
                    'request' => $metadataRequest->all()
                ]);

                // Fallback: manual query with basic filters
                $query = DB::table('organization_leave_types')
                    ->where('organization_leave_types.organization_id', $org_id)
                    ->select('organization_leave_types.*');

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    if ($field === 'leave_type_name' || stripos($field, 'name') !== false) {
                        $field = 'organization_leave_types.leave_type_name';
                    } elseif ($field === 'leave_type_code' || stripos($field, 'code') !== false) {
                        $field = 'organization_leave_types.leave_type_code';
                    } elseif ($field === 'description') {
                        $field = 'organization_leave_types.description';
                    } else {
                        $field = 'organization_leave_types.' . $field;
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
                $total = $query->distinct()->count('organization_leave_types.organization_leave_type_id');
                $totalPages = $pageSize > 0 ? (int) ceil($total / $pageSize) : 1;
                $offset = ($page - 1) * $pageSize;

                $types = $query->distinct()
                    ->select('organization_leave_types.*')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($types)) {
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
                $types = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = [
                        'page' => $request->input('page', 1),
                        'limit' => $request->input('pageSize', 10),
                        'total' => is_array($types) ? count($types) : 0,
                        'totalPages' => 1,
                        'hasPrev' => false,
                        'hasNext' => false
                    ];
                }
            }

            if (empty($types)) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'pagination' => $metaData['pagination'],
                    'filters' => $request->input('filters', [])
                ], 200);
            }

            $formatted = collect($types)->map(function ($item) {
                $row = is_array($item) ? $item : (array) $item;

                return [
                    'organization_leave_type_id' => $row['organization_leave_type_id'] ?? null,
                    'organization_id' => $row['organization_id'] ?? null,
                    'leave_type_name' => $row['leave_type_name'] ?? '',
                    'leave_type_code' => $row['leave_type_code'] ?? '',
                    'description' => $row['description'] ?? '',
                    'max_days_allowed' => $row['max_days_allowed'] ?? null,
                    'carry_forward' => $row['carry_forward'] ?? null,
                    'requires_approval' => $row['requires_approval'] ?? null,
                    'is_active' => $row['is_active'] ?? null,
                    'leave_compensation_type' => $row['leave_compensation_type'] ?? null,
                    'compensation_code' => $row['compensation_code'] ?? null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formatted,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for leave_types', [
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
            if ($request->input('mode') == 2) {
                return $this->indexWithFilters($request, $org_id);
            }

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


            $query = OrganizationLeaveType::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('leave_type_name', 'like', "%{$search}%")
                        ->orWhere('leave_type_code ', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");

                });
            }
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);


            return response()->json([
                'message' => 'OK',
                'leavetypes' => $data,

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

                'leave_type_name' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('organization_leave_types', 'leave_type_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],

                'business_unit_short_name' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:100',
                    Rule::unique(
                        'organization_leave_types',
                        'business_unit_short_name'
                    )
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],

                 'compensation_code'=> ['nullable','string','max:4'],
                'description' => ['nullable', 'string', 'max:255'],
                'max_days_allowed' => ['nullable', 'integer', 'min:1'],
                'carry_forward' => ['nullable', 'boolean'],
                'requires_approval' => ['nullable', 'boolean'],
                'is_active' => ['nullable', 'boolean'],
               'leave_compensation_type'=> ['nullable', 'in:paid,unpaid,any']
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' =>
                        $validator->errors()
                ], 422);
            }
            $data = $request->all();
            $leavetypes = OrganizationLeaveType::create($data);
            return response()->json([
                'message' => 'Organization Leave Type Added SuccessFully.',
                'leavetypes' => $leavetypes
            ], 201);

        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $leave_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_leave_type_id' => $leave_type_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_type_id' => 'required|integer|exists:organization_leave_types,organization_leave_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $leavetypes = OrganizationLeaveType::find($leave_type_id);
            return response()->json([
                'message' => 'Organization Leave Type Found',
                'leavetypes' => $leavetypes
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function update(Request $request, $org_id, $leave_type_id)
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
                'organization_leave_type_id' => $leave_type_id
            ]);
            $rules = [
                'organization_id' =>
                    'required|integer|exists:organizations,organization_id',
                'organization_leave_type_id' =>
                    'required|integer|exists:organization_leave_types,organization_leave_type_id',
                'leave_type_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_leave_types', 'leave_type_name')
                        ->ignore($leave_type_id, 'organization_leave_type_id')
                        ->where(function ($query) use ($request) {
                            return $query->where(
                                'organization_id',
                                $request->organization_id
                            );
                        }),
                ],

                 'leave_compensation_type'=> ['nullable', 'in:paid,unpaid,any'],

                'leave_type_code' => [
                    'sometimes',
                    'string',
                    'max:100',
                    Rule::unique('organization_leave_types', 'leave_type_code')
                        ->ignore($leave_type_id, 'organization_leave_type_id')
                        ->where(function ($query) use ($request) {
                            return $query->where(
                                'organization_id',
                                $request->organization_id
                            );
                        }),
                ],
                'compensation_code'=> ['nullable','string','max:4'],
                'description' => ['sometimes', 'nullable', 'string', 'max:255'],
                'max_days_allowed' => [
                    'sometimes',
                    'nullable',
                    'integer',
                    'min:0'
                ],
                'carry_forward' => ['sometimes', 'nullable', 'boolean'],
                'requires_approval' => ['sometimes', 'nullable', 'boolean'],
                'is_active' => ['nullable', 'sometimes', 'boolean'],

            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json([
                    'errors' =>
                        $validator->errors()
                ], 422);
            }
            $leavetype = OrganizationLeaveType::find($leave_type_id);
            $leavetype->update($request->only([
                'leave_type_name',
                'description',
                'max_days_allowed',
                'carry_forward',
                'requires_approval',
                'is_active',
                'leave_type_code',
                'leave_compensation_type',
                'compensation_code'
            ]));

            return response()->json([
                'message' => 'Organization Leave Type updated successfully.',
                'leavetype' => $leavetype
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function destroy(Request $request, $org_id, $leave_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_leave_type_id' => $leave_type_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_type_id' => 'required|integer|exists:organization_leave_types,organization_leave_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $leavetypes = OrganizationLeaveType::find($leave_type_id);
            $leavetypes->delete();
            return response()->json([
                'message' => 'Organization Leave Type Deleted Successfully'
            ], 200); // or just remove 200 — it's the default


        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
