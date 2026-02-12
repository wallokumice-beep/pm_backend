<?php

namespace App\Http\Controllers\EmployeeController;
use App\Models\EmployeesModel\EmployeeExit;
use App\Models\EmployeesModel\Employees;
use App\Models\OrganizationModel\OrganizationEmpExitReasonType;
use App\Models\OrganizationModel\OrganizationEmployementStatus;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class EmployeeExitController extends Controller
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
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated. Please log in.'
                ], 401);
            }

            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'success' => false,
                    'messages' => 'Unauthenticated - Invalid organization access'
                ], 401);
            }

            /**
             * -----------------------------------------------------------------------------------
             * ALWAYS call metadata engine — even if filters are empty
             * -----------------------------------------------------------------------------------
             */
            $metadataRequest = new Request([
                'module_id'       => 'employee_exit',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'employee_exit_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            // Metadata engine always returns data + pagination
            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'employee_exit');
            
            // return ["exits data",$metadataResponse];
            
            $metaData = json_decode($metadataResponse->getContent(), true);

            // ✅ CHECK if response was successful before accessing 'data'
            if (!isset($metaData['success']) || $metaData['success'] === false) {
                // Log the error for debugging
                \Log::error('Metadata engine failed for employee exits', [
                    'response' => $metaData,
                    'request' => $metadataRequest->all()
                ]);
                
                // Fallback: Try to get exits directly if metadata engine fails
                $exits = EmployeeExit::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                
                if (empty($exits)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch employee exit data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => [
                            'page' => $request->input('page', 1),
                            'limit' => $request->input('pageSize', 10),
                            'total' => 0,
                            'totalPages' => 0,
                            'hasPrev' => false,
                            'hasNext' => false
                        ]
                    ], 200);
                }
                
                // Set default pagination for fallback case
                $metaData['pagination'] = [
                    'page' => $request->input('page', 1),
                    'limit' => $request->input('pageSize', 10),
                    'total' => count($exits),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ];
            } else {
                // ✅ Now safe to access 'data'
                $exits = $metaData['data'] ?? [];
                
                // Ensure pagination exists
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = [
                        'page' => $request->input('page', 1),
                        'limit' => $request->input('pageSize', 10),
                        'total' => count($exits),
                        'totalPages' => 1,
                        'hasPrev' => false,
                        'hasNext' => false
                    ];
                }
            }
            
           

            if (empty($exits)) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'pagination' => $metaData['pagination'] ?? [
                        'page' => 1,
                        'limit' => 10,
                        'total' => 0,
                        'totalPages' => 0,
                        'hasPrev' => false,
                        'hasNext' => false
                    ],
                    'filters' => $request->input('filters', [])
                ], 200);
            }

            $exitIds = collect($exits)->map(function($exit) {
                return is_array($exit) ? ($exit['employee_exit_id'] ?? null) : ($exit->employee_exit_id ?? null);
            })->filter()->unique()->toArray();


            $formattedExits = collect($exits)->map(function ($exit) {
                $EmployeeArray = is_array($exit) ? $exit : (array) $exit;
                
         

                return [
                       'organization_person_id' => $EmployeeArray['organization_person_id'] ?? '-',
                       'employee_name' => $EmployeeArray['full_name'] ?? '-',
                       'resignation_date' => $EmployeeArray['resignation_date'] ?? '-',
                       'notice_period_start' => $EmployeeArray['notice_period_start'] ?? '-',
                       'notice_period_end' => $EmployeeArray['notice_period_end'] ?? '-',
                       'last_working_date' => $EmployeeArray['last_working_date'] ?? '-',
                       'exit_reason' => $EmployeeArray['employment_exit_reason_name'] ?? '-',
                       'relieving_date' => $EmployeeArray['relieving_date'] ?? '-',
                       'exit_reason' => $EmployeeArray['exit_reason_name'] ?? '-',
                       'exit_interview_done' => $EmployeeArray['exit_interview_done'] ?? false,
                       'comments' => $EmployeeArray['comments'] ?? '',
                       'employe_code' => $EmployeeArray['person_code'] ?? '-',
                ];
            });
            

            


            return response()->json([
                'success' => true,
                'data' => $formattedExits,
                'pagination' => $metaData['pagination'] ?? [
                    'page' => $request->input('page', 1),
                    'limit' => $request->input('pageSize', 10),
                    'total' => count($formattedExits),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for employee exits', [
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
                $exit = EmployeeExit::with('employee.designation', 'exitReason.ExitReasonType')->where('organization_id', $org_id)->get();

                
                $mappedExit = $exit->map(function ($dep) {
                    return [
                        'employee_name' => trim(
                            ($dep->employee->first_name ?? '') . ' ' .
                            ($dep->employee->middle_name ?? '') . ' ' .
                            ($dep->employee->last_name ?? '')
                        ),
                        // 'designation_name' => $dep->employee->designation->designation_name ?? '',
                        // 'resignation_date' => $dep->resignation_date ?? '',
                        'notice_period_start' => $dep->notice_period_start ?? '',
                        'notice_period_end' => $dep->notice_period_end ?? '',
                        'last_working_date' => $dep->last_working_date ?? '',
                        'exit_reason' => $dep->exitReason->employment_exit_reason_name   ?? '',
                        // 'reason_type'=>$dep->exitReason->ExitReasonType->employment_exit_reason_type_name ?? '',
                        'exit_interview_done' => $dep->exit_interview_done  ?? '',
                        'comments' => $dep->comments  ?? '',
                    ];
                });
                return response()->json($mappedExit);
            }

            // Handle mode=2 for PersonalizeDataGrid - delegate to indexWithFilters
            if ($request->input('mode') == 2) {
                return $this->indexWithFilters($request, $org_id);
            }

              $query = EmployeeExit::with('employee.designation','exitReason')->where('organization_id', $org_id);
             $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('leave_duration_type', 'like', "%{$search}%");
                });
            }
              $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'employeexit' => $data,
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

        // 🔒 Authorization check
        if (!in_array($org_id, $organizationIds)) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        // Merge organization ID into request
        $request->merge(['organization_id' => $org_id]);
        $validator = Validator::make($request->all(), [
            'organization_id' =>'required|integer|exists:organizations,organization_id',
            'organization_person_id' => 'required|integer|exists:employees,organization_person_id',
            'resignation_date' =>'required|date',
            'notice_period_start' =>'nullable|date',
            'notice_period_end' =>'nullable|date|after_or_equal:notice_period_start',
            'last_working_date' =>'nullable|date|after_or_equal:resignation_date',
            'relieving_date' =>'nullable|date|after_or_equal:last_working_date',
            'organization_employment_exit_reason_type_id' => 'required|integer|exists:organization_employment_exit_reason_types,organization_employment_exit_reason_type_id',
            'organization_employment_exit_reason_id' => 'required|integer|exists:organization_employment_exit_reasons,organization_employment_exit_reason_id',
            
            'exit_interview_done' => 'nullable|boolean',
            'comments' => 'nullable|string|max:512',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // ✅ Create EmployeeExit record
        $data = $request->all();
        $employeeExit = EmployeeExit::create($data);

        $exitedStatus = OrganizationEmployementStatus::where('organization_id', $org_id)
            ->where('employment_status_name', 'Exited')
            ->first();

        if (!$exitedStatus) {
            return response()->json([
                'error' => 'Employment status "Exited" not found for this organization.'
            ], 404);
        }

        // ✅ Update the employee's employment status to "Exited"
        $employee = Employees::where('organization_person_id', $request->organization_person_id)
            ->where('organization_id', $org_id)
            ->first();

        if (!$employee) {
            return response()->json([
                'error' => 'Employee not found in this organization.'
            ], 404);
        }

        $employee->update([
            'organization_employment_status_id' => $exitedStatus->organization_employment_status_id,
        ]);

        return response()->json([
            'message' => 'Employee Exit added successfully and status updated to Exited.',
            'employee_exit' => $employeeExit,
            'updated_employee' => $employee
        ], 201);

    } catch (\Exception $e) {
        // ⚠️ Catch unexpected errors
        return response()->json([
            'error' => 'Something went wrong. Please try again later.',
            'details' => $e->getMessage()
        ], 500);
    }
}

    
    
    public function show(Request $request, $org_id, $exit_id)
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
                'employee_exit_id' => $exit_id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_exit_id' => 'required|integer|exists:employee_exits,employee_exit_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
         $employeexit = EmployeeExit::with([
            'exitReason.ExitReasonType'
        ])->find($exit_id);

            if (!$employeexit) {
                return response()->json(['error' => 'Employee Exit not found.'], 404);
            }

            $exitData = $employeexit->toArray();

            // ✅ Format date fields using Carbon
            $exitData['resignation_date'] = $employeexit->resignation_date ? Carbon::parse($employeexit->resignation_date)->format('Y-m-d') : null;
            $exitData['notice_period_start'] = $employeexit->notice_period_start ? Carbon::parse($employeexit->notice_period_start)->format('Y-m-d') : null;
            $exitData['notice_period_end'] = $employeexit->notice_period_end ? Carbon::parse($employeexit->notice_period_end)->format('Y-m-d') : null;
            $exitData['last_working_date'] = $employeexit->last_working_date ? Carbon::parse($employeexit->last_working_date)->format('Y-m-d') : null;
            $exitData['relieving_date'] = $employeexit->relieving_date ? Carbon::parse($employeexit->relieving_date)->format('Y-m-d') : null;


        

            return response()->json([
                'message' => 'Employee Exit hello Found',
                'employeexit' => $exitData
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function update(Request $request, $org_id, $exit_id)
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
                'employee_exit_id' => $exit_id
            ]);

            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'sometimes|integer|exists:employees,organization_person_id',
                'employee_exit_id' => 'sometimes|integer|exists:employee_exits,employee_exit_id',
                'resignation_date' => 'required|date',
                'notice_period_start' => 'sometimes|nullable|date',
                'notice_period_end' => 'sometimes|nullable|date|after_or_equal:notice_period_start',
                'last_working_date' => 'sometimes|nullable|date|after_or_equal:resignation_date',
                'relieving_date' => 'sometimes|nullable|date|after_or_equal:last_working_date',
                            'organization_employment_exit_reason_type_id' => 'nullable|integer|exists:organization_employment_exit_reason_types,organization_employment_exit_reason_type_id',

                'organization_employment_exit_reason_id' => 'sometimes|integer|exists:organization_employment_exit_reasons,organization_employment_exit_reason_id',
                'exit_interview_done' => 'nullable|boolean',
                'comments' => 'sometimes|nullable|string|max:512',
            ];

            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $employexit = EmployeeExit::find($exit_id);
            $employexit->update($request->only([
                'resignation_date',
                'notice_period_start',
                'notice_period_end',
                'last_working_date',
                'relieving_date',
                'organization_employment_exit_reason_id',
                'exit_interview_done',
                'comments',
                'organization_person_id'
            ]));


            return response()->json([
                'message' => 'Employee Exit  Updated Successfully.',
                'employexit' => $employexit
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $exit_id)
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
                'employee_exit_id' => $exit_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',

                'employee_exit_id' => 'required|integer|exists:employee_exits,employee_exit_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $employeexit = EmployeeExit::find($exit_id);
            $employeexit->delete();
            return response()->json([
                'message' => 'Employee Exit Deleted Successfully'
            ], 200);


        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
