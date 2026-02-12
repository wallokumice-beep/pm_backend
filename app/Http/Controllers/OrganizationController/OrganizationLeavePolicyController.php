<?php

namespace App\Http\Controllers\OrganizationController;
use App\Models\OrganizationModel\OrganizationLeavePolicy;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;

class OrganizationLeavePolicyController extends Controller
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
                'module_id'       => 'leave_policies',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_leave_policy_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'leave_policies');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for leave_policies', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters and joins
                $query = DB::table('organization_leave_policies')
                    ->leftJoin('organization_leave_entitlements', 'organization_leave_policies.organization_leave_entitlement_id', '=', 'organization_leave_entitlements.organization_leave_entitlement_id')
                    ->leftJoin('organization_leave_types', 'organization_leave_entitlements.organization_leave_type_id', '=', 'organization_leave_types.organization_leave_type_id')
                    ->where('organization_leave_policies.organization_id', $org_id)
                    ->select('organization_leave_policies.*', 'organization_leave_types.leave_type_name');

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field) || empty($value)) continue;

                    // Map frontend field names to backend fields
                    if ($field === 'leave_entitlement' || $field === 'LeaveEntitlement') {
                        $field = 'organization_leave_types.leave_type_name';
                    } else {
                        $field = 'organization_leave_policies.' . $field;
                    }

                    if ($operator === 'contains') {
                        $query->where($field, 'like', '%' . $value . '%');
                    } elseif ($operator === 'equals') {
                        $query->where($field, '=', $value);
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $total = $query->count();
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $policies = $query->offset($offset)->limit($pageSize)->get()->toArray();

                if (empty($policies)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch leave policies data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $policies = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($policies), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($policies)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedPolicies = collect($policies)->map(function ($policy) {
                $policyArray = is_array($policy) ? $policy : (array) $policy;

                return [
                    'organization_leave_policy_id' => $policyArray['organization_leave_policy_id'],
                    'organization_id' => $policyArray['organization_id'] ?? null,
                    'policy_name' => $policyArray['policy_name'] ?? '',
                    'policy_description' => $policyArray['policy_description'] ?? '',
                    'usage_period' => $policyArray['usage_period'] ?? null,
                    'custom_period_days' => $policyArray['custom_period_days'] ?? null,
                    'max_leaves_per_period' => $policyArray['max_leaves_per_period'] ?? null,
                    'is_active' => $policyArray['is_active'] ?? 0,
                    'organization_leave_entitlement_id' => $policyArray['organization_leave_entitlement_id'] ?? null,
                    'leave_entitlement' => ($policyArray['leave_type_name']) ? [
                        'leavetype' => [
                            'leave_type_name' => $policyArray['leave_type_name']
                        ]
                    ] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedPolicies,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for leave_policies', [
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

            $request->merge(['organization_id' => $org_id]);
            $user = Auth::guard('applicationusers')->user();
            // Get all organization IDs linked to the user
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 401);
            }


            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $organizationId = $request->get('organization_id');


             if ($request->input('mode') == 1) {
                $policy = OrganizationLeavePolicy::with( 'LeaveEntitlement.leavetype')->where('organization_id', $org_id)->get();

                if ($policy->isEmpty()) {
                    return response()->json([
                        'message' => 'Policy not found.'
                    ], 404);
                }
                $mappedPolicy = $policy->map(function ($dep) {
                    return [
                        'leave_entitlement'=>$dep->LeaveEntitlement->leavetype->leave_type_name ?? '',
                        'policy_name' => $dep->policy_name ?? '',
                        'policy_description' => $dep->policy_description ?? '',
                        'usage_period' => $dep->usage_period ?? '',
                        'custom_period_days' => $dep->custom_period_days ?? '',
                        'max_leaves_per_period' => $dep->max_leaves_per_period ?? '',
                        'is_active' => $dep->is_active  ?? '',
                        
                    ];
                });
                return response()->json($mappedPolicy);
            }






            $query = OrganizationLeavePolicy::with('LeaveEntitlement.leavetype');
            if (!empty($organizationId)) {
                $query->where('organization_id', $organizationId);
            }
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('policy_name', 'like', '%' . $search . '%')
                        ->orWhere('policy_description', 'like', '%' . $search . '%');
                });
            }
            if ($perPage === 'all') {
                $statusTypes = $query->get();
            } elseif (!empty($perPage) && is_numeric($perPage)) {
                $perPage = (int) $perPage;
                $statusTypes = $query->paginate($perPage, ['*'], 'page', $page);
            } else {
                $statusTypes = $query->get();
            }
            return response()->json([
                'message' => 'Organization Leave policy fetched successfully',
                'Policydata' => $statusTypes
            ]);
        } catch (\Exception $e) {
            \Log::error('Error fetching leave policy: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to fetch leave policies'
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
                'organization_leave_entitlement_id' => 'required|integer|exists:organization_leave_entitlements,organization_leave_entitlement_id',
                'policy_name' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('organization_leave_policies', 'policy_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],
                'usage_period' => 'nullable|in:weekly,monthly,quarterly,annual,custom',
                'max_leaves_per_period' => 'nullable|integer|min:1',
                'custom_period_days' => 'nullable|integer|min:1',
                'policy_description' => 'nullable|string|max:255',
                'is_active' => 'nullable|boolean',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            OrganizationLeavePolicy::create($data);
            return response()->json([
                'message' => 'Organization Leave Policy added!.',
            ], 201);
        } catch (\Exception $e) {

            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function show(Request $request, $org_id, $policy_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_leave_policy_id' => $policy_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_policy_id' => 'required|integer|exists:organization_leave_policies,organization_leave_policy_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $policy = OrganizationLeavePolicy::find($policy_id);
            $policy->load('LeaveEntitlement.leavetype');
            return response()->json([
                'message' => "Orgaization Leave Policy Found",
                'policies' => $policy
            ], status: 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $policy_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            // Merge route parameters into the request for validation
            $request->merge(['organization_id' => $org_id, 'organization_leave_policy_id' => $policy_id]);

            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_policy_id' => 'required|integer|exists:organization_leave_policies,organization_leave_policy_id',
                'organization_leave_entitlement_id' => 'nullable|integer|exists:organization_leave_entitlements,organization_leave_entitlement_id',
               'policy_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_leave_policies', 'policy_name')
                        ->ignore($policy_id, 'organization_leave_policy_id')
                        ->where(function ($query) use ($request) {
                            return $query->where(
                                'organization_id',
                                $request->organization_id
                            );
                        }),
                ],
                'usage_period' => 'nullable|in:weekly,monthly,quarterly,annual,custom',
                'max_leaves_per_period' => 'nullable|integer|min:1',
                'custom_period_days' => 'nullable|integer|min:1',
                'policy_description' => 'nullable|string|max:255',
                'is_active' => 'nullable|boolean',
            ];

            // Run validation
            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'message' => $validator->errors()
                ], 422);
            }

            // Find the location
            $policy = OrganizationLeavePolicy::find($policy_id);

            $policy->update($request->only([
                'organization_id',
                'organization_entity_id',
                'organization_leave_entitlement_id',
                'policy_name',
                'policy_description',
                'usage_period',
                'custom_period_days',
                'max_leaves_per_period',
                'is_active'
            ]));
            return response()->json([
                'message' => 'Organization Eleave policy updated successfully.',

            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $policy_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_leave_policy_id' => $policy_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                  'organization_leave_policy_id' => 'required|integer|exists:organization_leave_policies,organization_leave_policy_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'message' => $validator->errors()
                ], 422);
            }
            $policy = OrganizationLeavePolicy::find($policy_id);
            $policy->delete();
            return response()->json([
                'message' => 'Organization Leave Policy Deleted Successfully'
            ], 200);
        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                return response()->json([
                    'error' => 'Cannot employment leave policy because it is linked with other records. Please delete dependent records first.'
                ], 409);
            }

            // For other exceptions
            return response()->json([
                'error' => 'Failed to delete Employement Increment type.',
                'exception' => $e->getMessage()
            ], 500);
        }
    }
}
