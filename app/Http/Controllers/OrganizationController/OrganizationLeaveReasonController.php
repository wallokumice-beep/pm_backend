<?php

namespace App\Http\Controllers\OrganizationController;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationLeaveReason;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OrganizationLeaveReasonController extends Controller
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
                'module_id'       => 'leave_reasons',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_leave_reason_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'leave_reasons');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for leave_reasons', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters
                $query = DB::table('organization_leave_reasons')
                    ->leftJoin('organization_leave_reason_types', 'organization_leave_reasons.organization_leave_reason_type_id', '=', 'organization_leave_reason_types.organization_leave_reason_type_id')
                    ->where('organization_leave_reasons.organization_id', $org_id)
                    ->select(
                        'organization_leave_reasons.*',
                        'organization_leave_reason_types.leave_reason_type_name',
                        'organization_leave_reason_types.organization_leave_reason_type_id'
                    );

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    // Handle leave reason type filtering - map to type name column
                    if (stripos($field, 'type') !== false && (stripos($field, 'reason') !== false || stripos($field, 'leave') !== false)) {
                        // Filter by leave reason type name
                        $field = 'organization_leave_reason_types.leave_reason_type_name';
                    } elseif ($field === 'leavereasontype' || $field === 'leave_reason_type') {
                        // Direct match for common field names
                        $field = 'organization_leave_reason_types.leave_reason_type_name';
                    } elseif ($field === 'leave_reason_name' || (stripos($field, 'name') !== false && stripos($field, 'type') === false && stripos($field, 'reason') !== false)) {
                        $field = 'organization_leave_reasons.leave_reason_name';
                    } elseif ($field === 'description') {
                        $field = 'organization_leave_reasons.description';
                    } else {
                        $field = 'organization_leave_reasons.' . $field;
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
                $total = $query->distinct()->count('organization_leave_reasons.organization_leave_reason_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $reasons = $query->distinct()
                    ->select(
                        'organization_leave_reasons.*',
                        'organization_leave_reason_types.leave_reason_type_name',
                        'organization_leave_reason_types.organization_leave_reason_type_id'
                    )
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($reasons)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch leave reasons data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $reasons = $metaData['data'] ?? [];
                
                // If metadata engine returns data, ensure leave reason type relationship is loaded
                if (!empty($reasons)) {
                    $reasonIds = collect($reasons)->pluck('organization_leave_reason_id')->toArray();
                    $typesMap = DB::table('organization_leave_reasons')
                        ->leftJoin('organization_leave_reason_types', 'organization_leave_reasons.organization_leave_reason_type_id', '=', 'organization_leave_reason_types.organization_leave_reason_type_id')
                        ->whereIn('organization_leave_reasons.organization_leave_reason_id', $reasonIds)
                        ->select(
                            'organization_leave_reasons.organization_leave_reason_id',
                            'organization_leave_reason_types.leave_reason_type_name',
                            'organization_leave_reason_types.organization_leave_reason_type_id'
                        )
                        ->get()
                        ->keyBy('organization_leave_reason_id')
                        ->toArray();
                    
                    // Merge leave reason type data into reasons
                    foreach ($reasons as &$reason) {
                        $reasonArray = is_array($reason) ? $reason : (array) $reason;
                        $reasonId = $reasonArray['organization_leave_reason_id'] ?? null;
                        if ($reasonId && isset($typesMap[$reasonId])) {
                            $typeData = (array) $typesMap[$reasonId];
                            $reason['leave_reason_type_name'] = $typeData['leave_reason_type_name'] ?? null;
                            $reason['organization_leave_reason_type_id'] = $typeData['organization_leave_reason_type_id'] ?? null;
                        }
                    }
                    unset($reason);
                }
                
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($reasons), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($reasons)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedReasons = collect($reasons)->map(function ($reason) {
                $reasonArray = is_array($reason) ? $reason : (array) $reason;

                return [
                    'organization_leave_reason_id' => $reasonArray['organization_leave_reason_id'],
                    'organization_id' => $reasonArray['organization_id'] ?? null,
                    'leave_reason_name' => $reasonArray['leave_reason_name'] ?? '',
                    'description' => $reasonArray['description'] ?? '',
                    'organization_leave_reason_type_id' => $reasonArray['organization_leave_reason_type_id'] ?? null,
                    'leave_reason_type_name' => $reasonArray['leave_reason_type_name'] ?? null,
                    'leavereasontype' => $reasonArray['leave_reason_type_name'] ?? null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedReasons,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for leave_reasons', [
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


   

    public function index(Request $request, $org_id, )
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
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id,]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }


            $query = OrganizationLeaveReason::with('leavereasontype')->where('organization_id', $org_id);
            $per = $request->input('per_page', 200);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('leave_reason_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");

                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'leavereasons' => $data,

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
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_reason_type_id' => 'required|integer|exists:organization_leave_reason_types,organization_leave_reason_type_id',
                'leave_reason_name' => [
                    'required',
                    'string',
                    'max:100',
                    Rule::unique('organization_leave_reasons', 'leave_reason_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        })
                ],
                'description' => ['nullable', 'string', 'max:255'],
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $leavereason = OrganizationLeaveReason::create($data);
            return response()->json([
                'message' => 'Organization leave reason added successfullly.',
                'leavereason' => $leavereason
            ], 201);
        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function show(Request $request, $org_id, $leave_reason_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_leave_reason_id' => $leave_reason_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_reason_id' => 'required|integer|exists:organization_leave_reasons,organization_leave_reason_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $leavereason = OrganizationLeaveReason::find($leave_reason_id);
            $leavereason->load('leavereasontype');

            return response()->json([
                'message' => "Orgaization leave reason  found",
                'leavereason' => $leavereason
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function update(Request $request, $org_id, $leave_reason_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_leave_reason_id' => $leave_reason_id]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_reason_type_id' => 'nullable|required|integer|exists:organization_leave_reason_types,organization_leave_reason_type_id',
                'organization_leave_reason_id' => 'required|integer|exists:organization_leave_reasons,organization_leave_reason_id',
                'leave_reason_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_leave_reasons')
                        ->where(fn($query) => $query->where('organization_id', $org_id))
                        ->ignore($leave_reason_id, 'organization_leave_reason_id'),
                ],

                'description' => ['nullable', 'sometimes', 'string', 'max:255'],
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $leavereason = OrganizationLeaveReason::find($leave_reason_id);
            $leavereason->update($request->only([
                'leave_reason_name',
                'description',
                'organization_leave_reason_type_id'
            ]));
            return response()->json([
                'message' => 'Organization leave Reason updated successfully.',
                'leavereason' => $leavereason
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $leave_reason_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_leave_reason_id' => $leave_reason_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',

                'organization_leave_reason_id' => 'required|integer|exists:organization_leave_reasons,organization_leave_reason_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $leavereason = OrganizationLeaveReason::find($leave_reason_id);
            $leavereason->delete();
            return response()->json([
                'message' => 'Organization leave reason Deleted Successfully'
            ], 200);


        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete Business Unit type because it is linked with other records. Please delete dependent records first.'
                ], 409); // 409 Conflict
            }

            // For other exceptions
            return response()->json([
                'error' => 'Failed to delete Address Type type.',
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }



    public function getByType(Request $request, $org_id, $type_id)
    {
        try {
            $validator = Validator::make([
                'organization_id' => $org_id,
                'organization_leave_reason_type_id' => $type_id,
            ], [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_reason_type_id' => 'required|integer|exists:organization_leave_reason_types,organization_leave_reason_type_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Just fetch all leave reasons for this type and org
            $data = OrganizationLeaveReason::where('organization_id', $org_id)
                ->where('organization_leave_reason_type_id', $type_id)
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'message' => 'OK',
                'leavereasons' => $data,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


}
