<?php

namespace App\Http\Controllers\OrganizationController;
use App\Models\OrganizationModel\OrganizationLeaveEntitlement;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OrganizationLeaveEntitlmentController extends Controller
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
            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['success' => false, 'messages' => 'Unauthenticated - Invalid organization access'], 401);
            }

            $metadataRequest = new Request([
                'module_id'       => 'organization_leave_entitlements',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_leave_entitlement_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_leave_entitlements');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for leave entitlements', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $entitlements = OrganizationLeaveEntitlement::with(['workshift','empstatus','emptype','location','workshifttype','leavetype','department','designation'])
                    ->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($entitlements)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch leave entitlements data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($entitlements), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $entitlements = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($entitlements), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($entitlements)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            // Fetch related data for formatting
            $locationIds = collect($entitlements)->pluck('organization_location_id')->filter()->unique()->toArray();
            $departmentIds = collect($entitlements)->pluck('organization_department_id')->filter()->unique()->toArray();
            $designationIds = collect($entitlements)->pluck('organization_designation_id')->filter()->unique()->toArray();
            $leaveTypeIds = collect($entitlements)->pluck('organization_leave_type_id')->filter()->unique()->toArray();
            $workShiftIds = collect($entitlements)->pluck('organization_work_shift_id')->filter()->unique()->toArray();
            $workShiftTypeIds = collect($entitlements)->pluck('organization_work_shift_type_id')->filter()->unique()->toArray();
            $empTypeIds = collect($entitlements)->pluck('organization_employment_type_id')->filter()->unique()->toArray();
            $empStatusIds = collect($entitlements)->pluck('organization_employment_status_id')->filter()->unique()->toArray();
            
            $locationMap = [];
            $departmentMap = [];
            $designationMap = [];
            $leaveTypeMap = [];
            $workShiftMap = [];
            $workShiftTypeMap = [];
            $empTypeMap = [];
            $empStatusMap = [];
            
            if (!empty($locationIds)) {
                $locationData = DB::table('organization_locations')
                    ->whereIn('organization_location_id', $locationIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_location_id', 'location_name')
                    ->get()
                    ->keyBy('organization_location_id');
                $locationMap = $locationData->toArray();
            }
            
            if (!empty($departmentIds)) {
                $departmentData = DB::table('organization_departments')
                    ->whereIn('organization_department_id', $departmentIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_department_id', 'department_name')
                    ->get()
                    ->keyBy('organization_department_id');
                $departmentMap = $departmentData->toArray();
            }
            
            if (!empty($designationIds)) {
                $designationData = DB::table('organization_designations')
                    ->whereIn('organization_designation_id', $designationIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_designation_id', 'designation_name')
                    ->get()
                    ->keyBy('organization_designation_id');
                $designationMap = $designationData->toArray();
            }
            
            if (!empty($leaveTypeIds)) {
                $leaveTypeData = DB::table('organization_leave_types')
                    ->whereIn('organization_leave_type_id', $leaveTypeIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_leave_type_id', 'leave_type_name')
                    ->get()
                    ->keyBy('organization_leave_type_id');
                $leaveTypeMap = $leaveTypeData->toArray();
            }
            
            if (!empty($workShiftIds)) {
                $workShiftData = DB::table('organization_work_shifts')
                    ->whereIn('organization_work_shift_id', $workShiftIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_work_shift_id', 'work_shift_name')
                    ->get()
                    ->keyBy('organization_work_shift_id');
                $workShiftMap = $workShiftData->toArray();
            }
            
            if (!empty($workShiftTypeIds)) {
                $workShiftTypeData = DB::table('organization_work_shift_types')
                    ->whereIn('organization_work_shift_type_id', $workShiftTypeIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_work_shift_type_id', 'work_shift_type_name')
                    ->get()
                    ->keyBy('organization_work_shift_type_id');
                $workShiftTypeMap = $workShiftTypeData->toArray();
            }
            
            if (!empty($empTypeIds)) {
                $empTypeData = DB::table('organization_employment_types')
                    ->whereIn('organization_employment_type_id', $empTypeIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_employment_type_id', 'employment_type_name')
                    ->get()
                    ->keyBy('organization_employment_type_id');
                $empTypeMap = $empTypeData->toArray();
            }
            
            if (!empty($empStatusIds)) {
                $empStatusData = DB::table('organization_employment_statuses')
                    ->whereIn('organization_employment_status_id', $empStatusIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_employment_status_id', 'employment_status_name')
                    ->get()
                    ->keyBy('organization_employment_status_id');
                $empStatusMap = $empStatusData->toArray();
            }

            $formattedEntitlements = collect($entitlements)->map(function ($entitlement) use ($locationMap, $departmentMap, $designationMap, $leaveTypeMap, $workShiftMap, $workShiftTypeMap, $empTypeMap, $empStatusMap) {
                $entitlementArray = is_array($entitlement) ? $entitlement : (array) $entitlement;
                
                $locationId = $entitlementArray['organization_location_id'] ?? null;
                $departmentId = $entitlementArray['organization_department_id'] ?? null;
                $designationId = $entitlementArray['organization_designation_id'] ?? null;
                $leaveTypeId = $entitlementArray['organization_leave_type_id'] ?? null;
                $workShiftId = $entitlementArray['organization_work_shift_id'] ?? null;
                $workShiftTypeId = $entitlementArray['organization_work_shift_type_id'] ?? null;
                $empTypeId = $entitlementArray['organization_employment_type_id'] ?? null;
                $empStatusId = $entitlementArray['organization_employment_status_id'] ?? null;
                
                $location = $locationId && isset($locationMap[$locationId]) ? (object)$locationMap[$locationId] : null;
                $department = $departmentId && isset($departmentMap[$departmentId]) ? (object)$departmentMap[$departmentId] : null;
                $designation = $designationId && isset($designationMap[$designationId]) ? (object)$designationMap[$designationId] : null;
                $leaveType = $leaveTypeId && isset($leaveTypeMap[$leaveTypeId]) ? (object)$leaveTypeMap[$leaveTypeId] : null;
                $workShift = $workShiftId && isset($workShiftMap[$workShiftId]) ? (object)$workShiftMap[$workShiftId] : null;
                $workShiftType = $workShiftTypeId && isset($workShiftTypeMap[$workShiftTypeId]) ? (object)$workShiftTypeMap[$workShiftTypeId] : null;
                $empType = $empTypeId && isset($empTypeMap[$empTypeId]) ? (object)$empTypeMap[$empTypeId] : null;
                $empStatus = $empStatusId && isset($empStatusMap[$empStatusId]) ? (object)$empStatusMap[$empStatusId] : null;

                return [
                    'organization_leave_entitlement_id' => $entitlementArray['organization_leave_entitlement_id'],
                    'organization_location_id' => $locationId,
                    'organization_department_id' => $departmentId,
                    'organization_designation_id' => $designationId,
                    'organization_leave_type_id' => $leaveTypeId,
                    'organization_work_shift_id' => $workShiftId,
                    'organization_work_shift_type_id' => $workShiftTypeId,
                    'organization_employment_type_id' => $empTypeId,
                    'organization_employment_status_id' => $empStatusId,
                    'entitled_days' => $entitlementArray['entitled_days'] ?? '',
                    'entitlement_period' => $entitlementArray['entitlement_period'] ?? '',
                    'carry_forward_days' => $entitlementArray['carry_forward_days'] ?? '',
                    'max_accumulated_days' => $entitlementArray['max_accumulated_days'] ?? '',
                    'encashment_allowed' => $entitlementArray['encashment_allowed'] ?? false,
                    'requires_approval' => $entitlementArray['requires_approval'] ?? false,
                    'is_active' => $entitlementArray['is_active'] ?? false,
                    'priority_level' => $entitlementArray['priority_level'] ?? null,
                    'location' => $location ? ['location_name' => $location->location_name] : null,
                    'department' => $department ? ['department_name' => $department->department_name] : null,
                    'designation' => $designation ? ['designation_name' => $designation->designation_name] : null,
                    'leavetype' => $leaveType ? ['leave_type_name' => $leaveType->leave_type_name] : null,
                    'workshift' => $workShift ? ['work_shift_name' => $workShift->work_shift_name] : null,
                    'workshifttype' => $workShiftType ? ['work_shift_type_name' => $workShiftType->work_shift_type_name] : null,
                    'emptype' => $empType ? ['employment_type_name' => $empType->employment_type_name] : null,
                    'empstatus' => $empStatus ? ['employment_status_name' => $empStatus->employment_status_name] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedEntitlements,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for leave entitlements', [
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
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            if ($request->input('mode') == 1) {
                $leave = OrganizationLeaveEntitlement::with('workshift','empstatus','emptype','location','workshifttype','leavetype','department','designation')->where('organization_id', $org_id)->get();

                if ($leave->isEmpty()) {
                    return response()->json([
                        'message' => 'workshift not found.'
                    ], 404);
                }
                $mappedLeave = $leave->map(function ($dep) {
                    return [
                        'location'=>$dep->location->location_name ?? '',
                        'department' => $dep->department->department_name?? '',
                        'designation' => $dep->designation->designation_name ?? '',
                        'employment_type' => $dep->emptype->employment_type_name ?? '',
                        'work_shift' => $dep->workshift->work_shift_name ?? '',
                        'employment_status' => $dep->empstatus->employment_status_name  ?? '',
                        'work_shift_type' => $dep->workshifttype->work_shift_type_name  ?? '',
                        'leave_type' => $dep->leavetype->leave_type_name  ?? '',
                        'entitled_days' => $dep->entitled_days  ?? '',
                        'entitlement_period' => $dep->entitlement_period  ?? '',
                        'carry_forward_days' => $dep->carry_forward_days  ?? '',
                        'max_accumulated_days' => $dep->max_accumulated_days  ?? '',
                        'encashment_allowed' => $dep->encashment_allowed ?? '',
                        'requires_approval' => $dep->requires_approval ?? '',
                        'is_active' => $dep->is_active ?? '',
                    ];
                });
                return response()->json($mappedLeave);
            }

            $query = OrganizationLeaveEntitlement::with('workshift','location','workshifttype','leavetype','department')->where('organization_id', $org_id);
            $per = $request->input('per_page', null); // null means "get all" unless specified
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('leave_duration_type', 'like', "%{$search}%");
                });
            }
            if ($per) {
                $query->orderBy('created_at', 'desc');
                $data = ($per === 'all')
                    ? $query->get()
                    : $query->paginate((int) $per);
            } else {
                $data = $query->orderBy('created_at', 'desc')->get();
            }
            return response()->json([
                'message' => 'OK',
                'orgleaveEntitle' => $data,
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
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_location_id' => 'nullable|integer|exists:organization_locations,organization_location_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_department_id' => 'nullable|integer|exists:organization_departments,organization_department_id',
                'organization_designation_id' => 'nullable|integer|exists:organization_designations,organization_designation_id',
                'organization_employment_type_id' => 'nullable|integer|exists:organization_employment_types,organization_employment_type_id',
                'organization_employment_status_id' => 'nullable|integer|exists:organization_employment_statuses,organization_employment_status_id',
                'organization_work_shift_id' => 'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
                'organization_work_shift_type_id' => 'nullable|integer|exists:organization_work_shift_types,organization_work_shift_type_id',
                'organization_business_registration_type_id' => 'nullable|integer|exists:organization_business_registration_types,organization_business_registration_type_id',
                'organization_business_ownership_type_id' => 'nullable|integer|exists:organization_business_ownership_types,organization_business_ownership_type_id',
                'organization_leave_type_id' => 'nullable|integer|exists:organization_leave_types,organization_leave_type_id',
                'entitled_days' => 'required|numeric|min:0|max:999.99',
                'entitlement_period' => 'nullable|in:annual,monthly,quarterly,custom',
                'carry_forward_days' => 'nullable|numeric|min:0|max:999.99',
                'max_accumulated_days' => 'nullable|numeric|min:0|max:999.99',
                'encashment_allowed' => 'nullable|boolean',
                'requires_approval' => 'nullable|boolean',
                'priority_level' => 'nullable|integer|min:0',
                'is_active' => 'nullable|boolean',
                'created_by' => 'nullable|in:template,user',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $leaveEntitle = OrganizationLeaveEntitlement::create(array_merge($data));
            return response()->json([
                'message' => 'Employee Leave Entitle Added SuccessFully.',
                'leaveEntitle' => $leaveEntitle
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
    public function show(Request $request, $org_id, $entitle_id)
    {
        try {
            $request->merge(['organization_id' => $org_id, 'organization_leave_entitlement_id' => $entitle_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_entitlement_id' => 'required|integer|exists:organization_leave_entitlements,organization_leave_entitlement_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $leaveEntitle = OrganizationLeaveEntitlement::find($entitle_id);
           // $leaveEntitle->load('workshift','location','workshifttype','leavetype','department');
            if (!$leaveEntitle) {
                return response()->json(['error' => 'Employee leave Entitle not found.'], 404);
            }

            return response()->json([
                'message' => 'Employee Leave Found',
                'leaveEntitle' => $leaveEntitle
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
    public function update(Request $request, $org_id, $entitle_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_leave_entitlement_id' => $entitle_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_entitlement_id' => 'required|integer|exists:organization_leave_entitlements,organization_leave_entitlement_id',
                'organization_location_id' => 'nullable|integer|exists:organization_locations,organization_location_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_department_id' => 'nullable|integer|exists:organization_departments,organization_department_id',
                'organization_designation_id' => 'nullable|integer|exists:organization_designations,organization_designation_id',
                'organization_employment_type_id' => 'nullable|integer|exists:organization_employment_types,organization_employment_type_id',
                'organization_employment_status_id' => 'nullable|integer|exists:organization_employment_statuses,organization_employment_status_id',
                'organization_work_shift_id' => 'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
                'organization_work_shift_type_id' => 'nullable|integer|exists:organization_work_shift_types,organization_work_shift_type_id',
                'organization_business_registration_type_id' => 'nullable|integer|exists:organization_business_registration_types,organization_business_registration_type_id',
                'organization_business_ownership_type_id' => 'nullable|integer|exists:organization_business_ownership_types,organization_business_ownership_type_id',
                'organization_leave_type_id' => 'required|integer|exists:organization_leave_types,organization_leave_type_id',
                'entitled_days' => 'nullable|numeric|min:0|max:999.99',
                'entitlement_period' => 'nullable|in:annual,monthly,quarterly,custom',
                'carry_forward_days' => 'nullable|numeric|min:0|max:999.99',
                'max_accumulated_days' => 'nullable|numeric|min:0|max:999.99',
                'encashment_allowed' => 'nullable|boolean',
                'requires_approval' => 'nullable|boolean',
                'priority_level' => 'nullable|integer|min:0',
                'is_active' => 'nullable|boolean',
                'created_by' => 'nullable|in:template,user',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $leaveEntitle = OrganizationLeaveEntitlement::find($entitle_id);
            $leaveEntitle->update($request->only([
                'organization_location_id',
                'organization_entity_id',
                'organization_department_id',
                'organization_designation_id',
                'organization_employment_type_id',
                'organization_employment_status_id',
                'organization_work_shift_id',
                'organization_work_shift_type_id',
                'organization_business_registration_type_id',
                'organization_business_ownership_type_id',
                'organization_leave_type_id',
                'entitled_days',
                'entitlement_period',
                'carry_forward_days',
                'max_accumulated_days',
                'encashment_allowed',
                'requires_approval',
                'priority_level',
                'is_active',
                'created_by',
            ]));

            return response()->json([
                'message' => 'Oraganization Leave Entitlement  Updated Successfully.',
                'leaveEntitle' => $leaveEntitle
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
    public function destroy(Request $request, $org_id, $entitle_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_leave_entitlement_id' => $entitle_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_leave_entitlement_id' => 'required|integer|exists:organization_leave_entitlements,organization_leave_entitlement_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $leaveEntitle = OrganizationLeaveEntitlement::find($entitle_id);
            $leaveEntitle->delete();
            return response()->json([
                'message' => 'Employee Leave Entitlement Deleted Successfully'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
