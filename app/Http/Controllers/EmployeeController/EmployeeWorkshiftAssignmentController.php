<?php

namespace App\Http\Controllers\EmployeeController;
use App\Models\EmployeesModel\EmployeeMedical;
use App\Models\EmployeesModel\EmployeeWorkshiftAssignment;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\SystemMetaDataModels\SystemModule;
use App\Models\SystemMetaDataModels\SystemMetaData;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeWorkshiftAssignmentController extends Controller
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
                'module_id'       => 'employee_work_shift_assignments',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'employee_work_shift_assignment_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            // Log database metadata configuration for debugging
            $moduleRecord = SystemModule::where('module_name', 'employee_work_shift_assignments')->first();
            $metadataRecords = SystemMetaData::where(function($q) use ($moduleRecord) {
                    $q->where('module_name', 'employee_work_shift_assignments');
                    if ($moduleRecord) {
                        $q->orWhere('module_id', $moduleRecord->module_id);
                    }
                })
                ->get();
            
            \Log::info('Database metadata configuration for employee_work_shift_assignments', [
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
                })->toArray(),
                'work_shift_related_fields' => $metadataRecords->filter(function($meta) {
                    $fieldKey = strtolower($meta->field_key ?? '');
                    return stripos($fieldKey, 'work') !== false || stripos($fieldKey, 'shift') !== false;
                })->map(function($meta) {
                    return [
                        'field_key' => $meta->field_key,
                        'label' => $meta->label,
                        'table_name' => $meta->table_name,
                        'column_name' => $meta->column_name,
                        'field_type' => $meta->field_type,
                        'fk_table' => $meta->fk_table,
                        'fk_label_column' => $meta->fk_label_column,
                    ];
                })->values()->toArray()
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'employee_work_shift_assignments');
            $metaData = json_decode($metadataResponse->getContent(), true);

            \Log::info('Employee workshift assignments metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null,
                'filters_applied' => $request->input('filters', [])
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for employee workshift assignments', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $assignments = EmployeeWorkshiftAssignment::with('Workshift', 'employee')
                    ->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($assignments)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch employee workshift assignments data',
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

            \Log::info('Employee workshift assignments before enrichment', [
                'total_assignments' => count($assignments),
                'org_id' => $org_id
            ]);

            if (empty($assignments)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            // Fetch employee and workshift data
            $orgPersonIds = collect($assignments)->pluck('organization_person_id')->filter()->unique()->toArray();
            $workshiftIds = collect($assignments)->pluck('organization_work_shift_id')->filter()->unique()->toArray();

            $personDataMap = [];
            $workshiftMap = [];

            if (!empty($orgPersonIds)) {
                $personData = DB::table('organization_persons as op')
                    ->leftJoin('persons as p', 'op.person_id', '=', 'p.person_id')
                    ->leftJoin('employees as e', 'op.organization_person_id', '=', 'e.organization_person_id')
                    ->whereIn('op.organization_person_id', $orgPersonIds)
                    ->where('op.organization_id', $org_id)
                    ->select(
                        'op.organization_person_id',
                        'op.person_code',
                        'e.employee_code',
                        'p.first_name',
                        'p.middle_name',
                        'p.last_name',
                        'p.full_name'
                    )
                    ->get()
                    ->keyBy('organization_person_id');
                $personDataMap = $personData->toArray();
            }

            if (!empty($workshiftIds)) {
                $workshiftData = DB::table('organization_work_shifts')
                    ->whereIn('organization_work_shift_id', $workshiftIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_work_shift_id', 'work_shift_name')
                    ->get()
                    ->keyBy('organization_work_shift_id');
                $workshiftMap = $workshiftData->toArray();
            }

            $formattedAssignments = collect($assignments)->map(function ($assignment) use ($personDataMap, $workshiftMap) {
                $assignmentArray = is_array($assignment) ? $assignment : (array) $assignment;
                $orgPersonId = $assignmentArray['organization_person_id'] ?? null;
                $workshiftId = $assignmentArray['organization_work_shift_id'] ?? null;

                $person = $orgPersonId && isset($personDataMap[$orgPersonId]) ? (object)$personDataMap[$orgPersonId] : null;
                $workshift = $workshiftId && isset($workshiftMap[$workshiftId]) ? (object)$workshiftMap[$workshiftId] : null;

                $firstName = $person->first_name ?? '';
                $middleName = $person->middle_name ?? '';
                $lastName = $person->last_name ?? '';
                $fullName = $person->full_name ?? trim($firstName . ' ' . $middleName . ' ' . $lastName);
                $employeeCode = $person->employee_code ?? $person->person_code ?? '';

                $workshiftName = $workshift->work_shift_name ?? '';

                return [
                    'employee_work_shift_assignment_id' => $assignmentArray['employee_work_shift_assignment_id'],
                    'organization_person_id' => $orgPersonId,
                    'organization_work_shift_id' => $workshiftId,
                    'employee_name' => $fullName,
                    'employee_code' => $employeeCode,
                    'assignment_date' => $assignmentArray['assignment_date'] ? Carbon::parse($assignmentArray['assignment_date'])->format('Y-m-d') : null,
                    'is_override' => $assignmentArray['is_override'] ?? false,
                    'remarks' => $assignmentArray['remarks'] ?? '',
                    'workshift' => $workshiftName,
                    // Include relationships for backward compatibility
                    'employee' => $person ? [
                        'first_name' => $firstName,
                        'middle_name' => $middleName,
                        'last_name' => $lastName,
                        'employee_code' => $employeeCode,
                    ] : null,
                    'workshift_obj' => $workshift ? [
                        'work_shift_name' => $workshiftName
                    ] : null,
                ];
            });

            \Log::info('Employee workshift assignments after enrichment', [
                'total_formatted' => $formattedAssignments->count(),
                'pagination' => $metaData['pagination']
            ]);

            return response()->json([
                'success' => true,
                'data' => $formattedAssignments,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for employee workshift assignments', [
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
                $workshift = EmployeeWorkshiftAssignment::with('Workshift', 'employee')->where('organization_id', $org_id)->get();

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
                        'work_shift' => $dep->Workshift->work_shift_type_name ?? '',
                        'assignment_date ' => $dep->assignment_date ?? '',
                        'is_override' => $dep->is_override ?? '',
                        'remarks' => $dep->remarks ?? '',

                    ];
                });
                return response()->json($mappedWorkshift);
            }
            $query = EmployeeWorkshiftAssignment::with('Workshift', 'employee')->where('organization_id', $org_id);
            $per = $request->input('per_page', 999);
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
            return response()->json([$data]);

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
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id',
                'is_override' => ['nullable', 'boolean'],
                'assignment_date' => ['nullable', 'date'],
                'remarks' => ['nullable', 'string', 'max:255'],
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $shiftAssignment = EmployeeWorkshiftAssignment::create(array_merge($data));
            return response()->json([
                'message' => 'Employee shift Assignment Detail Added SuccessFully.',
                'shiftAssignment' => $shiftAssignment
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
                'employee_work_shift_assignment_id' => $assignment_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_work_shift_assignment_id' => 'required|integer|exists:employee_work_shift_assignments,employee_work_shift_assignment_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shiftAssignment = EmployeeWorkshiftAssignment::find($assignment_id);
            $shift = $shiftAssignment->toArray();
            $shift['assignment_date'] = $shiftAssignment->assignment_date ? Carbon::parse($shiftAssignment->assignment_date)->format('Y-m-d') : null;



            return response()->json([
                'message' => 'Assignment data founf',
                'Assignmentdata' => $shift
            ], 200);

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
                'employee_work_shift_assignment_id' => $assignment_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_work_shift_assignment_id' => 'required|integer|exists:employee_work_shift_assignments,employee_work_shift_assignment_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'organization_work_shift_id' => 'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
                'is_override' => ['nullable', 'boolean'],
                'assignment_date' => ['nullable', 'date'],
                'remarks' => ['nullable', 'string', 'max:255'],
            ];

            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shiftAssignment = EmployeeWorkshiftAssignment::find($assignment_id);
            $shiftAssignment->update($request->only([
                'organization_person_id',
                'organization_work_shift_id',
                'assignment_date',
                'is_override',
                'remarks'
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
                'employee_work_shift_assignment_id' => $assignment_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_work_shift_assignment_id' => 'required|integer|exists:employee_work_shift_assignments,employee_work_shift_assignment_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shiftAssignment = EmployeeWorkshiftAssignment::find($assignment_id);
            $shiftAssignment->delete();
            return response()->json([
                'message' => 'Employee shift Assignment Deleted Successfully'
            ], 200);


        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
