<?php

namespace App\Http\Controllers\EmployeeController;
use App\Models\PersonModel\OrganizationPersonLeaves;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use App\Models\PersonModel\OrganizationPerson;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationLeaveType;
use App\Models\OrganizationModel\OrganizationLeaveReason;
use App\Models\OrganizationModel\OrganizationLeaveReasonType;
use App\Models\OrganizationModel\OrganizationLeaveCategory;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class EmployeeLeaveController extends Controller
{

    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
    }



    public function index(Request $request, $org_id)
    {
        try {
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }



             if ($request->input('mode') == 2) {
                // Delegate to indexWithFilters for filtered data, but without actual filters
                $metadataRequest = new Request([
                    'module_id'       => 'employee_leaves',
                    'organization_id' => $org_id,
                    'filters'         => [], // No
                    'page'            => 1,
                    'limit'           => 9999, // Fetch 
                    'sort' => [
                        'field'     => 'organization_person_leave_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'employee_leaves');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? [
                            'page' => 1,
                            'limit' => 9999,
                            'total' => count($metaData['data'] ?? []),
                            'totalPages' => 1,
                            'hasPrev' => false,
                            'hasNext' => false
                        ]
                    ], 200);
                } else {
                
                    $leaves = OrganizationPersonLeaves::with([
                        'organizationPerson.Person',
                        'leaveReasonType',
                        'leaveReason',
                        'leaveType',
                        'leaveCategory',
                        'ApprovedBy.Person',
                        'RejectedBy.Person',
                    ])
                    ->where('organization_id', $org_id)
                    ->get();
                
                    return response()->json([
                        'success' => true,
                        'data' => $leaves,
                        'pagination' => [
                            'page' => 1,
                            'limit' => 9999,
                            'total' => $leaves->count(),
                            'totalPages' => 1,
                            'hasPrev' => false,
                            'hasNext' => false
                        ]
                    ], 200);
                }
                
            }



            if ($request->input('mode') == 1) {
                $leaves = OrganizationPersonLeaves::with([
                     'organizationPerson.Person',
                    'leaveReasonType',
                    'leaveReason', 
                    'leaveType', 
                    'leaveCategory', 
                    'ApprovedBy' => function($q) {
                        $q->with('Person');
                    },
                    'RejectedBy' => function($q) {
                        $q->with('Person');
                    }
                ])->where('organization_id', $org_id)
                ->whereHas('organizationPerson', function($q) {
                    $q->where('person_type_id', 1); // Filter for employees only
                })->get();


                // return response()->json($leaves);

                if ($leaves->isEmpty()) {
                    return response()->json([
                        'message' => 'Employee Leaves not found.'
                    ], 404);
                }
                $mappedLeaves = $leaves->map(function ($dep) {
                    // Get person name from nested relationship: organizationPerson -> Person
                    $person = $dep->organizationPerson?->Person;
                    $personFirstName = $person->first_name ?? '';
                    $personMiddleName = $person->middle_name ?? '';
                    $personLastName = $person->last_name ?? '';
                    $personName = trim($personFirstName . ' ' . $personMiddleName . ' ' . $personLastName);
                    
                    // Get approved by name from nested relationship
                    $approvedByPerson = $dep->ApprovedBy?->Person;
                    $approvedByFirstName = $approvedByPerson->first_name ?? '';
                    $approvedByMiddleName = $approvedByPerson->middle_name ?? '';
                    $approvedByLastName = $approvedByPerson->last_name ?? '';
                    $approvedByName = trim($approvedByFirstName . ' ' . $approvedByMiddleName . ' ' . $approvedByLastName);
                    
                    // Get rejected by name from nested relationship
                    $rejectedByPerson = $dep->RejectedBy?->Person;
                    $rejectedByFirstName = $rejectedByPerson->first_name ?? '';
                    $rejectedByMiddleName = $rejectedByPerson->middle_name ?? '';
                    $rejectedByLastName = $rejectedByPerson->last_name ?? '';
                    $rejectedByName = trim($rejectedByFirstName . ' ' . $rejectedByMiddleName . ' ' . $rejectedByLastName);
                    
                    return [
                        'employee_name' => $personName,
                        'employee_code' => $person->employee_code ?? '',
                        'leave_type'=>$dep->leaveType->leave_type_name ?? '',
                        'leave_type_id' => $dep->leaveType->leave_type_id ?? '',
                        'leave_category' => $dep->leaveCategory->leave_category_name ?? '',
                        'leave_reason' => $dep->leaveReason->leave_reason_name?? '',
                        'leave_duration_type' => $dep->leave_duration_type?? '',
                        'leave_start_date' => $dep->leave_start_date?? '',
                        'leave_end_date' => $dep->leave_end_date?? '',
                        'total_leave_hours' => $dep->total_leave_hours?? '',
                        'person_remarks' => $dep->person_remarks?? '',
                        'leave_start_time' => $dep->leave_start_time?? '',
                        'leave_end_time' => $dep->leave_end_time?? '',
                        'leave_status' => $dep->leave_status?? '',
                        'approved_by' => $approvedByName,
                        'approval_date' => $dep->approval_date?? '',
                        'rejected_by' => $rejectedByName,
                        'rejection_date' => $dep->rejection_date?? '',
                        'leave_rejection_reason' => $dep->leaveReason->leave_reason_name?? '',
                        'leave_reason_type' => $dep->leaveReasonType->leave_reason_type_name?? '',
                    ];
                });
                return response()->json($mappedLeaves);
            }

            $query = OrganizationPersonLeaves::with([
                'organizationPerson.Person',
                'leaveReason', 
                'leaveType', 
                'leaveCategory', 
                'ApprovedBy' => function($q) {
                    $q->with('Person');
                },
                'RejectedBy' => function($q) {
                    $q->with('Person');
                }
            ])->where('organization_id', $org_id)
            ->whereHas('organizationPerson', function($q) {
                $q->where('person_type_id', 1); // Filter for employees only
            });
            $per = $request->input('per_page', 10000);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('leave_duration_type', 'like', "%{$search}%");
                });
            }
            $data = $query->orderBy('created_at', 'desc')->paginate($per);
            
            // Debug: Check if organizationPerson relationship is loaded
            if ($data->count() > 0) {
                $firstLeave = $data->first();
                $orgPersonId = $firstLeave->organization_person_id;
                
                \Log::info('EmployeeLeave Index - Employee relationship check:', [
                    'leave_id' => $firstLeave->employee_leave_id,
                    'organization_person_id' => $orgPersonId,
                    'organization_id' => $org_id,
                    'employee_loaded' => $firstLeave->relationLoaded('employee'),
                    'employee_exists' => $firstLeave->employee !== null,
                ]);
            }
            
            return response()->json([
                'message' => 'OK',
                'data' => $data,

            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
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

            $originalFilters = $request->input('filters', []);

            $metadataRequest = new Request([
                'module_id'       => 'employee_leaves',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_person_leave_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            Log::info('Employee leaves filters request', [
                'filters' => $request->input('filters', []),
                'org_id' => $org_id
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'employee_leaves');
            $metaData = json_decode($metadataResponse->getContent(), true);

            Log::info('Employee leaves metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {

                Log::error('Metadata engine failed for employee leaves', [
                    'response' => $metaData,
                    'request'  => $metadataRequest->all()
                ]);
            
                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $total = OrganizationPersonLeaves::where('organization_id', $org_id)->count();
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $leaves = OrganizationPersonLeaves::with([
                    'organizationPerson.Person',
                    'leaveReason',
                    'leaveType',
                    'leaveCategory',
                    'ApprovedBy.Person',
                    'RejectedBy.Person',
                ])
                ->where('organization_id', $org_id)
                ->offset($offset)
                ->limit($pageSize)
                ->get()
                ->toArray();
            
                if (empty($leaves)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch employee leaves data',
                        'error'   => $metaData['error'] ?? 'Unknown error',
                        'data'    => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            
            } else {
            
                $leaves = $metaData['data'] ?? [];
            
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($leaves), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }
            

            Log::info('Employee leaves before formatting', [
                'total_leaves' => count($leaves),
                'org_id' => $org_id
            ]);

            if (empty($leaves)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
            }

            // Get employee and cycle IDs to load relationships
            $personIds = collect($leaves)->pluck('organization_person_id')->filter()->unique()->toArray();
            $leaveTypeIds = collect($leaves)->pluck('organization_leave_type_id')->filter()->unique()->toArray();
            $leaveCategoryIds = collect($leaves)->pluck('organization_leave_category_id')->filter()->unique()->toArray();
            $leaveReasonIds = collect($leaves)->pluck('organization_leave_reason_id')->filter()->unique()->toArray();
            $leaveReasonTypeIds = collect($leaves)->pluck('organization_leave_reason_type_id')->filter()->unique()->toArray();
            
            $persons = [];
            if (!empty($personIds)) {
                $employees = OrganizationPerson::whereIn('organization_person_id', $personIds)
                    ->with(['Person'])
                    ->get();
                    
                foreach ($employees as $employee) {
                    $employeeName = '';
                    $employeeCode = $employee->person_code ?? '';
                    if ($employee->Person) {
                        $person = $employee->Person;
                        $employeeName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    $persons[$employee->organization_person_id] = [
                        'employee_name' => $employeeName,
                        'employee_code' => $employeeCode
                    ];
                }
            }
            
            $leaveTypes = [];
            $leaveCategories = [];
            $leaveReasons = [];
            $leaveReasonTypes = [];
            
            if (!empty($leaveTypeIds)) {
                $leaveTypes = OrganizationLeaveType::whereIn('organization_leave_type_id', $leaveTypeIds)
                    ->pluck('leave_type_name', 'organization_leave_type_id')
                    ->toArray();
            }
            
            if (!empty($leaveCategoryIds)) {
                $leaveCategories = OrganizationLeaveCategory::whereIn('organization_leave_category_id', $leaveCategoryIds)
                    ->pluck('leave_category_name', 'organization_leave_category_id')
                    ->toArray();
            }
            
            if (!empty($leaveReasonIds)) {
                $leaveReasons = OrganizationLeaveReason::whereIn('organization_leave_reason_id', $leaveReasonIds)
                    ->pluck('leave_reason_name', 'organization_leave_reason_id')
                    ->toArray();
            }
            
            if (!empty($leaveReasonTypeIds)) {
                $leaveReasonTypes = OrganizationLeaveReasonType::whereIn('organization_leave_reason_type_id', $leaveReasonTypeIds)
                    ->pluck('leave_reason_type_name', 'organization_leave_reason_type_id')
                    ->toArray();
            }
            
            $formattedLeaves = collect($leaves)->map(function ($leave) use ($persons, $leaveTypes, $leaveCategories, $leaveReasons, $leaveReasonTypes) {
                $leaveArray = is_array($leave) ? $leave : (array) $leave;
                $personId = $leaveArray['organization_person_id'] ?? null;
                $leaveTypeId = $leaveArray['organization_leave_type_id'] ?? null;
                $leaveCategoryId = $leaveArray['organization_leave_category_id'] ?? null;
                $leaveReasonId = $leaveArray['organization_leave_reason_id'] ?? null;
                $leaveReasonTypeId = $leaveArray['organization_leave_reason_type_id'] ?? null;
                return [
                    'organization_person_leave_id' => $leaveArray['organization_person_leave_id'] ?? null,
                    'organization_person_id' => $personId,
                    'employee_name' => $persons[$personId]['employee_name'] ?? '',
                    'employee_code' => $persons[$personId]['employee_code'] ?? '',
                    'leave_type' => $leaveTypes[$leaveTypeId] ?? '',
                    'leave_type_id' => $leaveTypeId,
                    'leave_category' => $leaveCategories[$leaveCategoryId] ?? '',
                    'leave_category_id' => $leaveCategoryId,
                    'leave_reason' => $leaveReasons[$leaveReasonId] ?? '',
                    'leave_reason_id' => $leaveReasonId,
                    'leave_reason_type' => $leaveReasonTypes[$leaveReasonTypeId] ?? '',
                    'leave_reason_type_id' => $leaveReasonTypeId,
                    'leave_duration_type' => $leaveArray['leave_duration_type'] ?? '',
                    'total_leave_days' => $leaveArray['total_leave_days'] ?? '',
                    'leave_start_date' => $leaveArray['leave_start_date'] ?? '',
                    'leave_end_date' => $leaveArray['leave_end_date'] ?? '',
                    'total_leave_hours' => $leaveArray['total_leave_hours'] ?? '',
                    'person_remarks' => $leaveArray['person_remarks'] ?? '',
                    'leave_start_time' => $leaveArray['leave_start_time'] ?? '',
                    'leave_end_time' => $leaveArray['leave_end_time'] ?? '',
                    'leave_status' => $leaveArray['leave_status'] ?? '',
                    'approved_by' => $leaveArray['approved_by'] ?? '',
                    'approval_date' => $leaveArray['approval_date'] ?? '',
                    'rejected_by' => $leaveArray['rejected_by'] ?? '',
                    'rejection_date' => $leaveArray['rejection_date'] ?? '',
                    'leave_rejection_reason' => $leaveArray['leave_rejection_reason'] ?? '',
                    'supporting_document_url' => $leaveArray['supporting_document_url'] ?? '',
                ];
            });
            
            return response()->json([
                'success' => true,
                'data' => $formattedLeaves,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters
            ], 200);
            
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
                'organization_person_id' => 'required|integer|exists:organization_persons,organization_person_id',
                'organization_leave_type_id' => 'nullable|integer|exists:organization_leave_types,organization_leave_type_id',
                'organization_leave_reason_type_id' => 'nullable|integer|exists:organization_leave_reason_types,organization_leave_reason_type_id',
                'organization_leave_category_id' => 'nullable|integer|exists:organization_leave_categories,organization_leave_category_id',
                'organization_leave_reason_id' => 'nullable|integer|exists:organization_leave_reasons,organization_leave_reason_id',
                'leave_duration_type' => 'nullable|in:full_day,half_day,short_leave',
                'total_leave_days' => 'nullable|numeric|min:0',
                'leave_start_date' => 'nullable|date',
                'leave_end_date' => 'nullable|date|after_or_equal:leave_start_date',
                'total_leave_hours' => 'nullable|numeric|min:0',
                'person_remarks' => 'nullable|string|max:512',
                'leave_start_time' => 'nullable|date_format:H:i',
                'leave_end_time' => 'nullable|date_format:H:i',
                'leave_status' => 'nullable|in:Pending,Approved,Rejected',
                'approved_by' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'rejected_by' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'approval_date' => 'nullable|date',
                'rejection_date' => 'nullable|date',
                'supporting_document_url' => 'nullable|url|max:512',
                'leave_rejection_reason' => 'nullable|string|max:512',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            
            // Double-check organization_person_id is present and valid
            if (!$request->has('organization_person_id') || empty($request->organization_person_id)) {
                return response()->json([
                    'error' => 'organization_person_id is missing or empty in request',
                    'request_keys' => array_keys($request->all()),
                    'request_data' => $request->all()
                ], 422);
            }
            
            // Get organization_person_id FIRST and validate it
            $organizationPersonId = $request->input('organization_person_id');
            
            // Validate that organization_person_id is not empty BEFORE casting
            if (empty($organizationPersonId) || !is_numeric($organizationPersonId) || (int)$organizationPersonId <= 0) {
                return response()->json([
                    'error' => 'organization_person_id is required and must be a valid integer',
                    'received_value' => $organizationPersonId,
                    'request_all_keys' => array_keys($request->all()),
                    'request_all' => $request->all()
                ], 422);
            }
            
            // Build data array manually to ensure organization_person_id is included
            $data = [
                'organization_person_id' => (int) $organizationPersonId,
                'organization_id' => (int) $org_id,
                'organization_leave_type_id' => $request->input('organization_leave_type_id'),
                'organization_leave_category_id' => $request->input('organization_leave_category_id'),
                'organization_leave_reason_id' => $request->input('organization_leave_reason_id') ?: null,
                'organization_leave_reason_type_id' => $request->input('organization_leave_reason_type_id') ?: null,
                'leave_duration_type' => $request->input('leave_duration_type'),
                'total_leave_days' => $request->input('total_leave_days'),
                'leave_start_date' => $request->input('leave_start_date'),
                'leave_end_date' => $request->input('leave_end_date'),
                'total_leave_hours' => $request->input('total_leave_hours') ?: null,
                'person_remarks' => $request->input('person_remarks') ?: null,
                'leave_start_time' => $request->input('leave_start_time') ?: null,
                'leave_end_time' => $request->input('leave_end_time') ?: null,
                'leave_status' => $request->input('leave_status'),
                'approved_by' => $request->input('approved_by') ? (int) $request->input('approved_by') : null,
                'approval_date' => $request->input('approval_date') ?: null,
                'rejection_date' => $request->input('rejection_date') ?: null,
                'rejected_by' => $request->input('rejected_by') ? (int) $request->input('rejected_by') : null,
                'supporting_document_url' => $request->input('supporting_document_url') ?: null,
                'leave_rejection_reason' => $request->input('leave_rejection_reason') ?: null,
            ];
            
            // Filter out empty strings but PRESERVE organization_person_id and organization_id
            $filteredData = [];
            foreach ($data as $key => $value) {
                // Always include organization_person_id and organization_id, even if empty
                if ($key === 'organization_person_id' || $key === 'organization_id') {
                    $filteredData[$key] = $value;
                } elseif ($value !== '' && $value !== null) {
                    // For other fields, only include if not empty
                    $filteredData[$key] = $value;
                }
            }
            
            // CRITICAL: Ensure organization_person_id and organization_id are ALWAYS set (override any issues)
            $filteredData['organization_person_id'] = (int) $organizationPersonId;
            $filteredData['organization_id'] = (int) $org_id;
            
            $data = $filteredData;
            
            // Debug logging BEFORE create
            \Log::info('EmployeeLeave Store - BEFORE CREATE:', [
                'organization_person_id_from_request' => $request->organization_person_id,
                'organization_person_id_in_data' => $data['organization_person_id'] ?? 'MISSING',
                'organization_id' => $data['organization_id'] ?? 'MISSING',
                'all_request_data' => $request->all(),
                'data_to_create' => $data,
                'data_keys' => array_keys($data),
                'has_organization_person_id' => isset($data['organization_person_id']),
                'organization_person_id_type' => gettype($data['organization_person_id'] ?? null),
                'organization_person_id_value' => $data['organization_person_id'] ?? 'NULL'
            ]);
            
            // Create the record - use fill() and save() to ensure all attributes are set
            $employeeleave = new OrganizationPersonLeaves();
            $employeeleave->fill($data);
            
            // Force set organization_person_id one more time before saving
            $employeeleave->organization_person_id = (int) $organizationPersonId;
            $employeeleave->organization_id = (int) $org_id;
            
            \Log::info('EmployeeLeave Store - BEFORE SAVE:', [
                'organization_person_id' => $employeeleave->organization_person_id,
                'organization_id' => $employeeleave->organization_id,
                'attributes' => $employeeleave->getAttributes()
            ]);
            
            $employeeleave->save();
            
            // Refresh to get the actual saved data
            $employeeleave->refresh();
            
            // Log after creation
            \Log::info('OrganizationPersonLeave Created:', [
                'organization_person_leave_id' => $employeeleave->organization_person_leave_id,
                'organization_person_id' => $employeeleave->organization_person_id,
                'organization_id' => $employeeleave->organization_id
            ]);
            return response()->json([
                'message' => 'Employee Leave  Added SuccessFully.',
                'employeeleave' => $employeeleave->toArray() // Use toArray() to ensure all attributes are included
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $leave_id)
    {
        try {
            $request->merge(['organization_id' => $org_id, 'organization_person_leave_id' => $leave_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_leave_id' => 'required|integer|exists:organization_person_leaves,organization_person_leave_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $employeeleave = OrganizationPersonLeaves::with([
                'organizationPerson.Person',
                'leaveReason', 
                'leaveType', 
                'leaveCategory', 
                'ApprovedBy' => function($q) {
                    $q->with('Person');
                },
                'RejectedBy' => function($q) {
                    $q->with('Person');
                }
            ])->find($leave_id);
            if (!$employeeleave) {
                return response()->json(['error' => 'Employee leave not found.'], 404);
            }

            $leaveData = $employeeleave->toArray();
            $leaveData['leave_start_date'] = $employeeleave->leave_start_date ? Carbon::parse($employeeleave->leave_start_date)->format('Y-m-d') : null;
            $leaveData['leave_end_date'] = $employeeleave->leave_end_date ? Carbon::parse($employeeleave->leave_end_date)->format('Y-m-d') : null;
            $leaveData['approval_date'] = $employeeleave->approval_date ? Carbon::parse($employeeleave->approval_date)->format('Y-m-d') : null;
            $leaveData['rejection_date'] = $employeeleave->rejection_date ? Carbon::parse($employeeleave->rejection_date)->format('Y-m-d') : null;

            return response()->json([
                'message' => 'Employee Leave Found',
                'employeeleave' => $leaveData
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $leave_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_person_leave_id' => $leave_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'sometimes|integer|exists:organization_persons,organization_person_id',
                'organization_person_leave_id' => 'required|integer|exists:organization_person_leaves,organization_person_leave_id',
                'organization_leave_type_id' => 'sometimes|integer|exists:organization_leave_types,organization_leave_type_id',
                'organization_leave_category_id' => 'nullable|integer|exists:organization_leave_categories,organization_leave_category_id',
                'organization_leave_reason_type_id' => 'nullable|integer|exists:organization_leave_reason_types,organization_leave_reason_type_id',
                'organization_leave_reason_id' => 'sometimes|integer|exists:organization_leave_reasons,organization_leave_reason_id',
                'leave_duration_type' => 'nullable|in:full_day,half_day,short_leave',
                'total_leave_days' => 'nullable|numeric|min:0',
                'leave_start_date' => 'nullable|date',
                'leave_end_date' => 'date|after_or_equal:leave_start_date',
                'total_leave_hours' => 'nullable|numeric|min:0',
                'person_remarks' => 'nullable|string|max:512',
                'leave_start_time' => 'nullable|date_format:H:i:s',
                'leave_end_time' => 'nullable|date_format:H:i:s',
                'leave_status' => 'nullable|in:Pending,Approved,Rejected',
                'approved_by' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'approval_date' => 'nullable|date',
                'rejection_date' => 'nullable|date',
                'rejected_by' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'supporting_document_url' => 'nullable|url|max:512',
                'leave_rejection_reason' => 'nullable|string|max:512',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $employeeleave = OrganizationPersonLeaves::find($leave_id);
            $employeeleave->update($request->only([
                'leave_duration_type',
                'total_leave_days',
                'leave_start_date',
                'leave_end_date',
                'total_leave_hours',
                'person_remarks',
                'leave_start_time',
                'rejected_by',
                'leave_end_time',
                'leave_status',
                'approved_by',
                'approval_date',
                'supporting_document_url',
                'leave_rejection_reason',
                'organization_person_id',
                'rejection_date',
                'organization_leave_type_id',
                'organization_leave_category_id',
                'organization_leave_reason_id',
                'organization_leave_reason_type_id'
            ]));

            return response()->json([
                'message' => 'Employee Leave  Updated Successfully.',
                'employeeleave' => $employeeleave
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $leave_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_person_leave_id' => $leave_id
            ]);
            
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_leave_id' => 'required|integer|exists:organization_person_leaves,organization_person_leave_id',
            ]);
            
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Get the leave record before deleting (observer needs the data)
            $employeeleave = OrganizationPersonLeaves::find($leave_id);
            
            if (!$employeeleave) {
                return response()->json([
                    'error' => 'Leave not found.'
                ], 404);
            }

            // Verify the leave belongs to the organization
            if ($employeeleave->organization_id != $org_id) {
                return response()->json([
                    'error' => 'Leave does not belong to this organization.'
                ], 403);
            }

            // Store leave data for observer (observer will handle balance and summary updates)
            $organizationPersonId = $employeeleave->organization_person_id;
            $organizationLeaveTypeId = $employeeleave->organization_leave_type_id;
            $leaveStartDate = $employeeleave->leave_start_date;
            
            // Delete the leave - the observer will automatically:
            // 1. Recalculate the monthly summary (and delete if no leaves remain)
            // 2. Update the leave balance
            $employeeleave->delete();
            
            return response()->json([
                'message' => 'Employee Leave Deleted Successfully'
            ], 200);
            
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function AllLeaves(Request $request, $org_id)
    {
        try {
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $query = OrganizationPersonLeaves::with([
                'organizationPerson.Person',
                'leaveReason', 
                'leaveType', 
                'leaveCategory', 
                'ApprovedBy' => function($q) {
                    $q->with('Person');
                },
                'RejectedBy' => function($q) {
                    $q->with('Person');
                }
            ])->where('organization_id', $org_id)
            ->whereHas('organizationPerson', function($q) {
                $q->where('person_type_id', 1); // Filter for employees only
            });
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('leave_duration_type', 'like', "%{$search}%");
                });
            }
            $data = $query->orderBy('created_at', 'desc')->paginate($per);
            return response()->json([$data]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }





//     public function indexWithFilters(Request $request, $org_id)
// {
//     try {
//         /* ================= AUTH ================= */
//         $user = Auth::guard('applicationusers')->user();
//         if (!$user) {
//             return response()->json([
//                 'success' => false,
//                 'message' => 'Unauthenticated. Please log in.'
//             ], 401);
//         }

//         $organizationIds = $user->Client->Organization
//             ->pluck('organization_id')
//             ->toArray();

//         if (!in_array((int) $org_id, $organizationIds)) {
//             return response()->json([
//                 'success' => false,
//                 'message' => 'Unauthenticated - Invalid organization access'
//             ], 401);
//         }

//         /* ================= METADATA REQUEST ================= */
//         $originalFilters = $request->input('filters', []);

//         $metadataRequest = new Request([
//             'module_id'       => 'employee_leaves',
//             'organization_id' => $org_id,
//             'filters'         => $originalFilters,
//             'page'            => $request->input('page', 1),
//             'limit'           => $request->input('pageSize', 10),
//             'sort' => [
//                 'field'     => $request->input('sort.field', 'organization_person_leave_id'),
//                 'direction' => $request->input('sort.direction', 'desc'),
//             ],
//         ]);

//         $metadataResponse = $this->metadataController
//             ->getFilteredData($metadataRequest, 'employee_leaves');

//         $metaData = json_decode($metadataResponse->getContent(), true);

//         /* ================= FALLBACK ================= */
//         if (!isset($metaData['success']) || $metaData['success'] === false) {

//             Log::error('Metadata engine failed for employee leaves', [
//                 'response' => $metaData,
//                 'request'  => $metadataRequest->all()
//             ]);

//             $leaves = OrganizationPersonLeaves::with([
//                 'organizationPerson',
//                 'organizationPerson.Person',
//                 'leaveReason',
//                 'leaveType',
//                 'leaveCategory',
//                 'ApprovedBy.Person',
//                 'RejectedBy.Person',
//             ])
//             ->where('organization_id', $org_id)
//             ->limit($request->input('pageSize', 10))
//             ->get()
//             ->toArray();

//             $metaData['pagination'] = [
//                 'page' => $request->input('page', 1),
//                 'limit' => $request->input('pageSize', 10),
//                 'total' => count($leaves),
//                 'totalPages' => 1,
//                 'hasPrev' => false,
//                 'hasNext' => false
//             ];

//         } else {
//             $leaves = $metaData['data'] ?? [];

//             if (!isset($metaData['pagination'])) {
//                 $metaData['pagination'] = [
//                     'page' => $request->input('page', 1),
//                     'limit' => $request->input('pageSize', 10),
//                     'total' => count($leaves),
//                     'totalPages' => 1,
//                     'hasPrev' => false,
//                     'hasNext' => false
//                 ];
//             }
//         }

//         if (empty($leaves)) {
//             return response()->json([
//                 'success' => true,
//                 'data' => [],
//                 'pagination' => $metaData['pagination'],
//                 'filters' => $originalFilters
//             ]);
//         }

//         /* ================= ID COLLECTION ================= */
//         $leaves = collect($leaves)->map(fn($l) => (array) $l);

//         $personIds = $leaves->pluck('organization_person_id')->filter()->unique()->toArray();
//         $leaveTypeIds = $leaves->pluck('organization_leave_type_id')->filter()->unique()->toArray();
//         $leaveCategoryIds = $leaves->pluck('organization_leave_category_id')->filter()->unique()->toArray();
//         $leaveReasonIds = $leaves->pluck('organization_leave_reason_id')->filter()->unique()->toArray();
//         $leaveReasonTypeIds = $leaves->pluck('organization_leave_reason_type_id')->filter()->unique()->toArray();

//         /* ================= EMPLOYEES ================= */
//         $persons = [];
//         if (!empty($personIds)) {
//             $persons = OrganizationPerson::whereIn('organization_person_id', $personIds)
//                 ->with('Person')
//                 ->get()
//                 ->mapWithKeys(function ($orgPerson) {
//                     $p = $orgPerson->Person;
//                     return [
//                         $orgPerson->organization_person_id => [
//                             'employee_name' => trim(
//                                 ($p->first_name ?? '') . ' ' .
//                                 ($p->middle_name ?? '') . ' ' .
//                                 ($p->last_name ?? '')
//                             ),
//                             'employee_code' => $orgPerson->employee_code ?? ''
//                         ]
//                     ];
//                 })
//                 ->toArray();
//         }

//         /* ================= MASTER DATA ================= */
//         $leaveTypes = OrganizationLeaveType::whereIn('organization_leave_type_id', $leaveTypeIds)
//             ->pluck('leave_type_name', 'organization_leave_type_id')
//             ->toArray();

//         $leaveCategories = OrganizationLeaveCategory::whereIn('organization_leave_category_id', $leaveCategoryIds)
//             ->pluck('leave_category_name', 'organization_leave_category_id')
//             ->toArray();

//         $leaveReasons = OrganizationLeaveReason::whereIn('organization_leave_reason_id', $leaveReasonIds)
//             ->pluck('leave_reason_name', 'organization_leave_reason_id')
//             ->toArray();

//         $leaveReasonTypes = OrganizationLeaveReasonType::whereIn('organization_leave_reason_type_id', $leaveReasonTypeIds)
//             ->pluck('leave_reason_type_name', 'organization_leave_reason_type_id')
//             ->toArray();

//         /* ================= FORMAT ================= */
//         $formattedLeaves = $leaves->map(function ($leave) use (
//             $persons,
//             $leaveTypes,
//             $leaveCategories,
//             $leaveReasons,
//             $leaveReasonTypes
//         ) {
//             $pid = $leave['organization_person_id'] ?? null;

//             return [
//                 'organization_person_leave_id' => $leave['organization_person_leave_id'] ?? null,
//                 'organization_person_id' => $pid,
//                 'employee_name' => $persons[$pid]['employee_name'] ?? '',
//                 'employee_code' => $persons[$pid]['employee_code'] ?? '',
//                 'leave_type' => $leaveTypes[$leave['organization_leave_type_id'] ?? null] ?? '',
//                 'leave_category' => $leaveCategories[$leave['organization_leave_category_id'] ?? null] ?? '',
//                 'leave_reason' => $leaveReasons[$leave['organization_leave_reason_id'] ?? null] ?? '',
//                 'leave_reason_type' => $leaveReasonTypes[$leave['organization_leave_reason_type_id'] ?? null] ?? '',
//                 'leave_duration_type' => $leave['leave_duration_type'] ?? '',
//                 'total_leave_days' => $leave['total_leave_days'] ?? '',
//                 'leave_start_date' => $leave['leave_start_date'] ?? '',
//                 'leave_end_date' => $leave['leave_end_date'] ?? '',
//                 'total_leave_hours' => $leave['total_leave_hours'] ?? '',
//                 'person_remarks' => $leave['person_remarks'] ?? '',
//                 'leave_start_time' => $leave['leave_start_time'] ?? '',
//                 'leave_end_time' => $leave['leave_end_time'] ?? '',
//                 'leave_status' => $leave['leave_status'] ?? '',
//                 'approved_by' => $leave['approved_by'] ?? '',
//                 'approval_date' => $leave['approval_date'] ?? '',
//                 'rejected_by' => $leave['rejected_by'] ?? '',
//                 'rejection_date' => $leave['rejection_date'] ?? '',
//                 'supporting_document_url' => $leave['supporting_document_url'] ?? '',
//             ];
//         });

//         /* ================= RESPONSE ================= */
//         return response()->json([
//             'success' => true,
//             'data' => $formattedLeaves,
//             'pagination' => $metaData['pagination'],
//             'filters' => $originalFilters
//         ]);

//     } catch (\Exception $e) {
//         return response()->json([
//             'success' => false,
//             'error' => 'Something went wrong.',
//             'details' => $e->getMessage()
//         ], 500);
//     }
// }


// public function indexWithFilters(Request $request, $org_id)
// {
//     try {
//         /* ================= AUTH ================= */
//         $user = Auth::guard('applicationusers')->user();
//         if (!$user) {
//             return response()->json([
//                 'success' => false,
//                 'message' => 'Unauthenticated. Please log in.'
//             ], 401);
//         }

//         $organizationIds = $user->Client->Organization
//             ->pluck('organization_id')
//             ->toArray();

//         if (!in_array((int) $org_id, $organizationIds)) {
//             return response()->json([
//                 'success' => false,
//                 'message' => 'Unauthenticated - Invalid organization access'
//             ], 401);
//         }

//         /* ================= METADATA REQUEST ================= */
//         $originalFilters = $request->input('filters', []);

//         $metadataRequest = new Request([
//             'module_id'       => 'employee_leaves',
//             'organization_id' => $org_id,
//             'filters'         => $originalFilters,
//             'page'            => $request->input('page', 1),
//             'limit'           => $request->input('pageSize', 10),
//             'sort' => [
//                 'field'     => $request->input('sort.field', 'organization_person_leave_id'),
//                 'direction' => $request->input('sort.direction', 'desc'),
//             ],
//         ]);

//         $metadataResponse = $this->metadataController
//             ->getFilteredData($metadataRequest, 'employee_leaves');

//         $metaData = json_decode($metadataResponse->getContent(), true);

//         /* ================= FALLBACK ================= */
//         if (!isset($metaData['success']) || $metaData['success'] === false) {

//             Log::error('Metadata engine failed for employee leaves', [
//                 'response' => $metaData,
//                 'request'  => $metadataRequest->all()
//             ]);

//             $query = OrganizationPersonLeaves::with([
//                 'organizationPerson.Person',
//                 'leaveReason',
//                 'leaveType',
//                 'leaveCategory',
//                 'ApprovedBy.Person',
//                 'RejectedBy.Person',
//             ])
//             ->where('organization_id', $org_id);

//             // Get total count for pagination
//             $total = $query->count();
            
//             $leaves = $query
//                 ->orderBy('organization_person_leave_id', 'desc')
//                 ->skip(($request->input('page', 1) - 1) * $request->input('pageSize', 10))
//                 ->limit($request->input('pageSize', 10))
//                 ->get()
//                 ->toArray();

//             $metaData['pagination'] = [
//                 'page' => (int) $request->input('page', 1),
//                 'limit' => (int) $request->input('pageSize', 10),
//                 'total' => $total,
//                 'totalPages' => (int) ceil($total / $request->input('pageSize', 10)),
//                 'hasPrev' => $request->input('page', 1) > 1,
//                 'hasNext' => $request->input('page', 1) < ceil($total / $request->input('pageSize', 10))
//             ];

//         } else {
//             $leaves = $metaData['data'] ?? [];

//             if (!isset($metaData['pagination'])) {
//                 $metaData['pagination'] = [
//                     'page' => (int) $request->input('page', 1),
//                     'limit' => (int) $request->input('pageSize', 10),
//                     'total' => count($leaves),
//                     'totalPages' => 1,
//                     'hasPrev' => false,
//                     'hasNext' => false
//                 ];
//             }
//         }

//         if (empty($leaves)) {
//             return response()->json([
//                 'success' => true,
//                 'data' => [],
//                 'pagination' => $metaData['pagination'],
//                 'filters' => $originalFilters
//             ]);
//         }

//         /* ================= ID COLLECTION ================= */
//         $leaves = collect($leaves)->map(fn($l) => (array) $l);

//         $personIds = $leaves->pluck('organization_person_id')->filter()->unique()->toArray();
//         $leaveTypeIds = $leaves->pluck('organization_leave_type_id')->filter()->unique()->toArray();
//         $leaveCategoryIds = $leaves->pluck('organization_leave_category_id')->filter()->unique()->toArray();
//         $leaveReasonIds = $leaves->pluck('organization_leave_reason_id')->filter()->unique()->toArray();
//         $leaveReasonTypeIds = $leaves->pluck('organization_leave_reason_type_id')->filter()->unique()->toArray();
        
//         // Collect approved_by and rejected_by person IDs
//         $approverPersonIds = $leaves->pluck('approved_by')->filter()->unique()->toArray();
//         $rejecterPersonIds = $leaves->pluck('rejected_by')->filter()->unique()->toArray();
//         $approvalPersonIds = array_unique(array_merge($approverPersonIds, $rejecterPersonIds));

//         /* ================= EMPLOYEES ================= */
//         $persons = [];
//         if (!empty($personIds)) {
//             $persons = OrganizationPerson::whereIn('organization_person_id', $personIds)
//                 ->with('Person')
//                 ->get()
//                 ->mapWithKeys(function ($orgPerson) {
//                     $p = $orgPerson->Person;
//                     return [
//                         $orgPerson->organization_person_id => [
//                             'employee_name' => trim(
//                                 ($p->first_name ?? '') . ' ' .
//                                 ($p->middle_name ?? '') . ' ' .
//                                 ($p->last_name ?? '')
//                             ),
//                             'employee_code' => $orgPerson->employee_code ?? ''
//                         ]
//                     ];
//                 })
//                 ->toArray();
//         }

//         /* ================= APPROVAL/REJECTION PERSONS ================= */
//         $approvalPersons = [];
//         if (!empty($approvalPersonIds)) {
//             $approvalPersons = OrganizationPerson::whereIn('organization_person_id', $approvalPersonIds)
//                 ->with('Person')
//                 ->get()
//                 ->mapWithKeys(function ($orgPerson) {
//                     $p = $orgPerson->Person;
//                     return [
//                         $orgPerson->organization_person_id => trim(
//                             ($p->first_name ?? '') . ' ' .
//                             ($p->middle_name ?? '') . ' ' .
//                             ($p->last_name ?? '')
//                         )
//                     ];
//                 })
//                 ->toArray();
//         }

//         /* ================= MASTER DATA ================= */
//         $leaveTypes = [];
//         if (!empty($leaveTypeIds)) {
//             $leaveTypes = OrganizationLeaveType::whereIn('organization_leave_type_id', $leaveTypeIds)
//                 ->pluck('leave_type_name', 'organization_leave_type_id')
//                 ->toArray();
//         }

//         $leaveCategories = [];
//         if (!empty($leaveCategoryIds)) {
//             $leaveCategories = OrganizationLeaveCategory::whereIn('organization_leave_category_id', $leaveCategoryIds)
//                 ->pluck('leave_category_name', 'organization_leave_category_id')
//                 ->toArray();
//         }

//         $leaveReasons = [];
//         if (!empty($leaveReasonIds)) {
//             $leaveReasons = OrganizationLeaveReason::whereIn('organization_leave_reason_id', $leaveReasonIds)
//                 ->pluck('leave_reason_name', 'organization_leave_reason_id')
//                 ->toArray();
//         }

//         $leaveReasonTypes = [];
//         if (!empty($leaveReasonTypeIds)) {
//             $leaveReasonTypes = OrganizationLeaveReasonType::whereIn('organization_leave_reason_type_id', $leaveReasonTypeIds)
//                 ->pluck('leave_reason_type_name', 'organization_leave_reason_type_id')
//                 ->toArray();
//         }

//         /* ================= FORMAT ================= */
//         $formattedLeaves = $leaves->map(function ($leave) use (
//             $persons,
//             $leaveTypes,
//             $leaveCategories,
//             $leaveReasons,
//             $leaveReasonTypes,
//             $approvalPersons
//         ) {
//             $pid = $leave['organization_person_id'] ?? null;
//             $approvedById = $leave['approved_by'] ?? null;
//             $rejectedById = $leave['rejected_by'] ?? null;

//             return [
//                 'organization_person_leave_id' => $leave['organization_person_leave_id'] ?? null,
//                 'organization_person_id' => $pid,
//                 'employee_name' => $persons[$pid]['employee_name'] ?? '',
//                 'employee_code' => $persons[$pid]['employee_code'] ?? '',
//                 'leave_type' => $leaveTypes[$leave['organization_leave_type_id'] ?? null] ?? '',
//                 'leave_category' => $leaveCategories[$leave['organization_leave_category_id'] ?? null] ?? '',
//                 'leave_reason' => $leaveReasons[$leave['organization_leave_reason_id'] ?? null] ?? '',
//                 'leave_reason_type' => $leaveReasonTypes[$leave['organization_leave_reason_type_id'] ?? null] ?? '',
//                 'leave_duration_type' => $leave['leave_duration_type'] ?? '',
//                 'total_leave_days' => $leave['total_leave_days'] ?? '',
//                 'leave_start_date' => $leave['leave_start_date'] ?? '',
//                 'leave_end_date' => $leave['leave_end_date'] ?? '',
//                 'total_leave_hours' => $leave['total_leave_hours'] ?? '',
//                 'person_remarks' => $leave['person_remarks'] ?? '',
//                 'leave_start_time' => $leave['leave_start_time'] ?? '',
//                 'leave_end_time' => $leave['leave_end_time'] ?? '',
//                 'leave_status' => $leave['leave_status'] ?? '',
//                 'approved_by' => $approvedById,
//                 'approved_by_name' => $approvalPersons[$approvedById] ?? '',
//                 'approval_date' => $leave['approval_date'] ?? '',
//                 'rejected_by' => $rejectedById,
//                 'rejected_by_name' => $approvalPersons[$rejectedById] ?? '',
//                 'rejection_date' => $leave['rejection_date'] ?? '',
//                 'supporting_document_url' => $leave['supporting_document_url'] ?? '',
//             ];
//         });

//         /* ================= RESPONSE ================= */
//         return response()->json([
//             'success' => true,
//             'data' => $formattedLeaves,
//             'pagination' => $metaData['pagination'],
//             'filters' => $originalFilters
//         ]);

//     } catch (\Exception $e) {
//         Log::error('Error in indexWithFilters', [
//             'error' => $e->getMessage(),
//             'trace' => $e->getTraceAsString()
//         ]);
        
//         return response()->json([
//             'success' => false,
//             'error' => 'Something went wrong.',
//             'details' => config('app.debug') ? $e->getMessage() : 'Internal server error'
//         ], 500);
//     }
// }




}




