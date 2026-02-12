<?php

namespace App\Http\Controllers\OrganizationController;

use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationEmployementExistReason;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OrganizationEmploymentExitReasonController extends Controller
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
                'module_id'       => 'exit_reasons',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_employment_exit_reason_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'exit_reasons');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for exit_reasons', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                $query = DB::table('organization_employment_exit_reasons')
                    ->leftJoin('organization_employment_exit_reason_types', 'organization_employment_exit_reasons.organization_employment_exit_reason_type_id', '=', 'organization_employment_exit_reason_types.organization_employment_exit_reason_type_id')
                    ->where('organization_employment_exit_reasons.organization_id', $org_id)
                    ->select('organization_employment_exit_reasons.*', 'organization_employment_exit_reason_types.employment_exit_reason_type_name');

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    if ($field === 'employment_exit_reason_name' || stripos($field, 'name') !== false) {
                        $field = 'organization_employment_exit_reasons.employment_exit_reason_name';
                    } elseif ($field === 'description') {
                        $field = 'organization_employment_exit_reasons.description';
                    } elseif ($field === 'exit_reason_type' || stripos($field, 'type') !== false) {
                        $field = 'organization_employment_exit_reason_types.employment_exit_reason_type_name';
                    } else {
                        $field = 'organization_employment_exit_reasons.' . $field;
                    }

                    if ($operator === 'contains' || $operator === 'like') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value . '%');
                        }
                    } elseif ($operator === 'equals' || $operator === '=') {
                        if (!empty($value)) {
                            $query->where($field, '=', $value);
                        }
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $total = $query->distinct()->count('organization_employment_exit_reasons.organization_employment_exit_reason_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $reasons = $query->distinct()
                    ->select('organization_employment_exit_reasons.*', 'organization_employment_exit_reason_types.employment_exit_reason_type_name')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($reasons)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch exit reasons data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $reasons = $metaData['data'] ?? [];
                
                // If metadata engine returns data, ensure exit reason type relationship is loaded
                if (!empty($reasons)) {
                    $reasonIds = collect($reasons)->pluck('organization_employment_exit_reason_id')->toArray();
                    $typesMap = DB::table('organization_employment_exit_reasons')
                        ->leftJoin('organization_employment_exit_reason_types', 'organization_employment_exit_reasons.organization_employment_exit_reason_type_id', '=', 'organization_employment_exit_reason_types.organization_employment_exit_reason_type_id')
                        ->whereIn('organization_employment_exit_reasons.organization_employment_exit_reason_id', $reasonIds)
                        ->select(
                            'organization_employment_exit_reasons.organization_employment_exit_reason_id',
                            'organization_employment_exit_reason_types.employment_exit_reason_type_name',
                            'organization_employment_exit_reason_types.organization_employment_exit_reason_type_id'
                        )
                        ->get()
                        ->keyBy('organization_employment_exit_reason_id')
                        ->toArray();
                    
                    // Merge exit reason type data into reasons
                    foreach ($reasons as &$reason) {
                        $reasonArray = is_array($reason) ? $reason : (array) $reason;
                        $reasonId = $reasonArray['organization_employment_exit_reason_id'] ?? null;
                        if ($reasonId && isset($typesMap[$reasonId])) {
                            $typeData = (array) $typesMap[$reasonId];
                            $reason['employment_exit_reason_type_name'] = $typeData['employment_exit_reason_type_name'] ?? null;
                            $reason['organization_employment_exit_reason_type_id'] = $typeData['organization_employment_exit_reason_type_id'] ?? null;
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
                    'organization_employment_exit_reason_id' => $reasonArray['organization_employment_exit_reason_id'],
                    'organization_id' => $reasonArray['organization_id'] ?? null,
                    'employment_exit_reason_name' => $reasonArray['employment_exit_reason_name'] ?? '',
                    'description' => $reasonArray['description'] ?? '',
                    'organization_employment_exit_reason_type_id' => $reasonArray['organization_employment_exit_reason_type_id'] ?? null,
                    'employment_exit_reason_type_name' => $reasonArray['employment_exit_reason_type_name'] ?? null,
                    'exit_reason_type' => $reasonArray['employment_exit_reason_type_name'] ?? null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedReasons,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for exit_reasons', [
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


    public function index1(Request $request, $org_id, $exitreasonType_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_employment_exit_reason_type_id' => $exitreasonType_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_employment_exit_reason_type_id' => 'required|integer|exists:organization_employment_exit_reason_types,organization_employment_exit_reason_type_id'
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $query = OrganizationEmployementExistReason::where('organization_id', $org_id)
                ->where('organization_employment_exit_reason_type_id', $exitreasonType_id);


            $data = $query->orderBy('created_at', 'desc')->get();
            return response()->json([
                'message' => 'OK',
                'exitreason' => $data,

            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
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

            $query = OrganizationEmployementExistReason::with('ExitReasonType')->where('organization_id', $org_id);
            $per = $request->input('per_page', 45);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('employment_exit_reason_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");

                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'exitreason' => $data,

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
                'employment_exit_reason_name' => 'required|string|max:255|unique:organization_employment_exit_reasons,employment_exit_reason_name',
                'organization_employment_exit_reason_type_id' => 'required|integer|exists:organization_employment_exit_reason_types,organization_employment_exit_reason_type_id',
                'description' => 'required|string|max:2005',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $exitreason = OrganizationEmployementExistReason::create($data);
            return response()->json([
                'message' => 'Organization employment Exit Reason  Added SuccessFully.',
                'exitreason' => $exitreason
            ], 201);
        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    // display specific organization 
    public function show(Request $request, $org_id, $exit_reason_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_employment_exit_reason_id' => $exit_reason_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_employment_exit_reason_id' => 'required|integer|exists:organization_employment_exit_reasons,organization_employment_exit_reason_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $exitreason = OrganizationEmployementExistReason::find($exit_reason_id);
           $exitreason->load('ExitReasonType');
            return response()->json([
                'message' => "Employment Exit Reason  Found",
                'exitreason' => $exitreason
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    // update the orgaization 
    public function update(Request $request, $org_id, $exit_reason_id)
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
                'organization_employment_exit_reason_id' => $exit_reason_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_employment_exit_reason_id' => 'required|integer|exists:organization_employment_exit_reasons,organization_employment_exit_reason_id',
                   'organization_employment_exit_reason_type_id' => 'nullable|integer|exists:organization_employment_exit_reason_types,organization_employment_exit_reason_type_id',
                'employment_exit_reason_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_employment_exit_reasons', 'employment_exit_reason_name')->ignore($exit_reason_id, 'organization_employment_exit_reason_id')
                ],

                'description' => 'sometimes|string|max:2005',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $exitreason = OrganizationEmployementExistReason::find($exit_reason_id);
            $exitreason->update($request->only([
                'employment_exit_reason_name',
                'description',
                'organization_employment_exit_reason_type_id'
            ]));
            return response()->json([
                'message' => 'Employment Exit Reason Updated Successfully.',
                'exitreason' => $exitreason
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    // delete the orgaization  
    public function destroy(Request $request, $org_id, $exit_reason_id)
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
                'organization_employment_exit_reason_id' => $exit_reason_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_employment_exit_reason_id' => 'required|integer|exists:organization_employment_exit_reasons,organization_employment_exit_reason_id',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $exitreason = OrganizationEmployementExistReason::find($exit_reason_id);
            $exitreason->delete();
            return response()->json([
                'message' => 'Organization Employment Exit Reason  Deleted Successfully'
            ], 200); // or just remove 200 — it's the default
        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete Business Unit type because it is linked with other records. Please delete dependent records first.'
                ], 409); // 409 Conflict
            }
            return response()->json([
                'error' => 'Failed to delete ownership type.',
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }
}
