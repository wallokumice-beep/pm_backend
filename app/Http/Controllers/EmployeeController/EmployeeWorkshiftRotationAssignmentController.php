<?php

namespace App\Http\Controllers\EmployeeController;
use App\Models\EmployeesModel\EmployeeWorkshiftRotationAssignment;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\SystemMetaDataModels\SystemModule;
use App\Models\SystemMetaDataModels\SystemMetaData;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class EmployeeWorkshiftRotationAssignmentController extends Controller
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

            // Log database metadata configuration for debugging
            $moduleRecord = SystemModule::where('module_name', 'employee_work_shift_rotation_assignments')->first();
            $metadataRecords = SystemMetaData::where(function($q) use ($moduleRecord) {
                    $q->where('module_name', 'employee_work_shift_rotation_assignments');
                    if ($moduleRecord) {
                        $q->orWhere('module_id', $moduleRecord->module_id);
                    }
                })
                ->get();
            
            \Log::info('Database metadata configuration for employee_work_shift_rotation_assignments', [
                'module_record' => $moduleRecord ? [
                    'module_id' => $moduleRecord->module_id,
                    'module_name' => $moduleRecord->module_name,
                    'base_table_name' => $moduleRecord->base_table_name,
                    'is_active' => $moduleRecord->is_active,
                ] : null,
                'metadata_count' => $metadataRecords->count(),
                'metadata_fields' => $metadataRecords->map(function($meta) {
                    return [
                        'metadata_id' => $meta->metadata_id,
                        'field_key' => $meta->field_key,
                        'label' => $meta->label,
                        'table_name' => $meta->table_name,
                        'column_name' => $meta->column_name,
                        'field_type' => $meta->field_type,
                        'fk_table' => $meta->fk_table,
                        'fk_key_column' => $meta->fk_key_column,
                        'fk_label_column' => $meta->fk_label_column,
                        'join_path_id' => $meta->join_path_id,
                        'is_filterable' => $meta->is_filterable,
                        'is_display_field' => $meta->is_display_field,
                    ];
                })->toArray()
            ]);

            $originalFilters = $request->input('filters', []);
            
            \Log::info('Original filters received in controller', [
                'filters' => $originalFilters,
                'filters_count' => count($originalFilters),
                'filters_detail' => array_map(function($f) {
                    return [
                        'field' => $f['field'] ?? null,
                        'operator' => $f['operator'] ?? null,
                        'value' => $f['value'] ?? null,
                        'value_type' => gettype($f['value'] ?? null)
                    ];
                }, $originalFilters)
            ]);

            $metadataRequest = new Request([
                'module_id'       => 'employee_work_shift_rotation_assignments',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'employee_work_shift_rotation_assignment_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'employee_work_shift_rotation_assignments');
            $metaData = json_decode($metadataResponse->getContent(), true);

            \Log::info('Employee workshift rotation assignments metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null,
                'filters_sent' => $originalFilters,
                'filters_returned' => $metaData['filters'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for workshift rotation assignments', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $assignments = EmployeeWorkshiftRotationAssignment::with(['RotationPattern', 'employee'])
                    ->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($assignments)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch workshift rotation assignments data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($assignments), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $assignments = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($assignments), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($assignments)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            // Fetch employee and pattern data
            $employeeIds = collect($assignments)->pluck('organization_person_id')->filter()->unique()->toArray();
            $patternIds = collect($assignments)->pluck('organization_work_shift_rotation_pattern_id')->filter()->unique()->toArray();

            $employeeMap = [];
            $patternMap = [];

            if (!empty($employeeIds)) {
                $employeeData = DB::table('employees')
                    ->leftJoin('organization_persons as op', 'employees.organization_person_id', '=', 'op.organization_person_id')
                    ->leftJoin('persons as p', 'op.person_id', '=', 'p.person_id')
                    ->whereIn('employees.organization_person_id', $employeeIds)
                    ->where('op.organization_id', $org_id)
                    ->select(
                        'employees.organization_person_id',
                        'p.first_name',
                        'p.middle_name',
                        'p.last_name',
                        'p.full_name',
                        'employees.employee_code',
                        'op.person_code'
                    )
                    ->get()
                    ->keyBy('organization_person_id');
                $employeeMap = $employeeData->toArray();
            }

            if (!empty($patternIds)) {
                $patternData = DB::table('organization_work_shift_rotation_patterns')
                    ->whereIn('organization_work_shift_rotation_pattern_id', $patternIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_work_shift_rotation_pattern_id', 'pattern_name')
                    ->get()
                    ->keyBy('organization_work_shift_rotation_pattern_id');
                $patternMap = $patternData->toArray();
            }

            $formattedAssignments = collect($assignments)->map(function ($assignment) use ($employeeMap, $patternMap) {
                $assignmentArray = is_array($assignment) ? $assignment : (array) $assignment;
                $employeeId = $assignmentArray['organization_person_id'] ?? null;
                $patternId = $assignmentArray['organization_work_shift_rotation_pattern_id'] ?? null;

                $employee = $employeeId && isset($employeeMap[$employeeId]) ? (object)$employeeMap[$employeeId] : null;
                $pattern = $patternId && isset($patternMap[$patternId]) ? (object)$patternMap[$patternId] : null;

                $employeeName = '';
                $employeeCode = '';
                if ($employee) {
                    $firstName = $employee->first_name ?? '';
                    $middleName = $employee->middle_name ?? '';
                    $lastName = $employee->last_name ?? '';
                    $fullName = $employee->full_name ?? '';
                    // Use full_name if available, otherwise construct from parts
                    $employeeName = $fullName ?: trim("{$firstName} {$middleName} {$lastName}");
                    $employeeCode = $employee->employee_code ?? '';
                }

                $patternName = $pattern->pattern_name ?? '';

                $effectiveStartDate = $assignmentArray['effective_start_date'] ?? null;
                $effectiveEndDate = $assignmentArray['effective_end_date'] ?? null;

                if ($effectiveStartDate) {
                    try {
                        $effectiveStartDate = Carbon::parse($effectiveStartDate)->format('Y-m-d');
                    } catch (\Exception $e) {
                        $effectiveStartDate = null;
                    }
                }

                if ($effectiveEndDate) {
                    try {
                        $effectiveEndDate = Carbon::parse($effectiveEndDate)->format('Y-m-d');
                    } catch (\Exception $e) {
                        $effectiveEndDate = null;
                    }
                }

                return [
                    'employee_work_shift_rotation_assignment_id' => $assignmentArray['employee_work_shift_rotation_assignment_id'],
                    'organization_person_id' => $employeeId,
                    'organization_work_shift_rotation_pattern_id' => $patternId,
                    'effective_start_date' => $effectiveStartDate,
                    'effective_end_date' => $effectiveEndDate,
                    'anchor_day_number' => $assignmentArray['anchor_day_number'] ?? null,
                    'is_active' => $assignmentArray['is_active'] ?? false,
                    'remarks' => $assignmentArray['remarks'] ?? '',
                    'employee_name' => $employeeName,
                    'employee_code' => $employeeCode,
                    'rotation_pattern' => $patternName,
                    // Include relationships for backward compatibility
                    'employee' => $employee ? [
                        'first_name' => $employee->first_name ?? '',
                        'middle_name' => $employee->middle_name ?? '',
                        'last_name' => $employee->last_name ?? '',
                        'employee_code' => $employeeCode,
                    ] : null,
                    'rotation_pattern_obj' => $pattern ? [
                        'pattern_name' => $patternName
                    ] : null,
                ];
            });

            \Log::info('Employee workshift rotation assignments after formatting', [
                'total_formatted' => $formattedAssignments->count(),
                'pagination' => $metaData['pagination']
            ]);

            \Log::info('Returning response with filters', [
                'original_filters' => $originalFilters,
                'returning_filters' => $originalFilters
            ]);

            return response()->json([
                'success' => true,
                'data' => $formattedAssignments,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters  // Return original filters, not modified ones
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for workshift rotation assignments', [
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
                    'messages' => 'Unauthenticated'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

             if ($request->input('mode') == 1) {
                $workshift = EmployeeWorkshiftRotationAssignment::with('RotationPattern', 'employee')->where('organization_id', $org_id)->get();

                if ($workshift->isEmpty()) {
                    return response()->json([
                        'message' => 'workshift not found.'
                    ], 404);
                }
                $mappedWorkshift = $workshift->map(function ($dep) {
                    return [
                     'employee_name' => trim(
                            ($dep->employee->first_name ?? '') . ' ' .
                            ($dep->employee->middle_name ?? '') . ' ' .
                            ($dep->employee->last_name ?? '')
                        ),
                        'work_shift_rotation_pattern' => $dep->RotationPattern->pattern_name ?? '',
                        'effective_start_date' => $dep->effective_start_date  ?? '',
                        'effective_end_date' => $dep->effective_end_date ?? '',
                        'anchor_day_number' => $dep->anchor_day_number ?? '',
                        'is_active ' => $dep->is_active  ?? '',
                        'remarks' => $dep->remarks ?? '',
                       
                    ];
                });
                return response()->json($mappedWorkshift);
            }

            $query = EmployeeWorkshiftRotationAssignment::with('RotationPattern', 'employee')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('remarks', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json($data);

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
                    'messages' => 'Unauthenticated'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer|exists:employees,organization_person_id',
                'organization_work_shift_rotation_pattern_id' =>'required|integer|exists:organization_work_shift_rotation_patterns,organization_work_shift_rotation_pattern_id',
                'effective_start_date' => ['nullable', 'date'],
                'effective_end_date' => ['nullable', 'date', 'after_or_equal:effective_start_date'],
                 'is_active ' => ['nullable', 'boolean'],
                 'anchor_day_number' => ['nullable', 'integer','min:1', 'max:366'],
                'remarks' => ['nullable', 'string', 'max:255'],
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->only([
                'organization_person_id',
                'organization_id',
                'organization_work_shift_rotation_pattern_id',
                'effective_start_date',
                'effective_end_date',
                'anchor_day_number',
                'remarks',
                'is_active'
            ]);
            // Ensure organization_person_id and organization_id are explicitly set
            $data['organization_person_id'] = $request->organization_person_id;
            $data['organization_id'] = $org_id;
            EmployeeWorkshiftRotationAssignment::create($data);
            return response()->json([
                'message' => 'Employee workshift rotation Assignment Details Added SuccessFully.',
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $assignment_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'Unauthenticated'
                ], 401);
            }
            $request->merge([
                'organization_id' => $org_id,
                'employee_work_shift_rotation_assignment_id' => $assignment_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_work_shift_rotation_assignment_id' => 'required|integer|exists:employee_work_shift_rotation_assignments,employee_work_shift_rotation_assignment_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shiftAssignment = EmployeeWorkshiftRotationAssignment::find($assignment_id);
            $shift = $shiftAssignment->toArray();
            $shift['effective_start_date'] = $shiftAssignment->effective_start_date ? Carbon::parse($shiftAssignment->effective_start_date)->format('Y-m-d') : null;
            $shift['effective_end_date'] = $shiftAssignment->effective_end_date ? Carbon::parse($shiftAssignment->effective_end_date)->format('Y-m-d') : null;
            return response()->json(
                $shift);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $assignment_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'Unauthenticated'
                ], 401);
            }
            $request->merge([
                'organization_id' => $org_id,
                'employee_work_shift_rotation_assignment_id' => $assignment_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_work_shift_rotation_assignment_id' => 'required|integer|exists:employee_work_shift_rotation_assignments,employee_work_shift_rotation_assignment_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'organization_work_shift_rotation_pattern_id' => 'nullable|integer|exists:organization_work_shift_rotation_patterns,organization_work_shift_rotation_pattern_id',
                'effective_start_date' => ['nullable', 'date'],
                'effective_end_date' => ['nullable', 'date', 'after_or_equal:effective_start_date'],
                 'is_active ' => ['nullable', 'boolean'],
                 'anchor_day_number' => ['nullable', 'integer','min:1', 'max:366'],
                'remarks' => ['nullable', 'string', 'max:255'],
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shiftAssignment = EmployeeWorkshiftRotationAssignment::find($assignment_id);
            $shiftAssignment->update($request->only([
                'organization_person_id',
                'organization_work_shift_rotation_pattern_id',
                'effective_start_date',
                'effective_end_date',
                'remarks',
                'anchor_day_number',
                'is_active'
            ]));
            return response()->json([
                'message' => 'Employee workshift Assignment Updated Successfully.',
                'shiftAssignment' => $shiftAssignment
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $assignment_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'Unauthenticated'
                ], 401);
            }
            $request->merge([
                'organization_id' => $org_id,
                'employee_work_shift_rotation_assignment_id' => $assignment_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_work_shift_rotation_assignment_id' => 'required|integer|exists:employee_work_shift_rotation_assignments,employee_work_shift_rotation_assignment_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shiftAssignment = EmployeeWorkshiftRotationAssignment::find($assignment_id);
            $shiftAssignment->delete();
            return response()->json([
                'message' => 'Employee shift Rotation Assignment Deleted Successfully'
            ], 200);


        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
