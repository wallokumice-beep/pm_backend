<?php
namespace App\Http\Controllers\EmployeeController;
use App\Models\EmployeesModel\EmployeeIncrements;
use App\Models\EmployeesModel\EmployeeRecords;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;


class EmployeeRecordController extends Controller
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
                'module_id'       => 'employee_record',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'employee_employment_record_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            // Metadata engine always returns data + pagination
            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'employee_record');


            // return $metadataResponse;
            $metaData = json_decode($metadataResponse->getContent(), true);

            // ✅ CHECK if response was successful before accessing 'data'
            if (!isset($metaData['success']) || $metaData['success'] === false) {
                // Log the error for debugging
                \Log::error('Metadata engine failed for employee records', [
                    'response' => $metaData,
                    'request' => $metadataRequest->all()
                ]);
                
                // Fallback: Try to get records directly if metadata engine fails
                $records = EmployeeRecords::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                
                if (empty($records)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch employee record data',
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
                    'total' => count($records),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ];
            } else {
                // ✅ Now safe to access 'data'
                $records = $metaData['data'] ?? [];
                
                // Ensure pagination exists
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = [
                        'page' => $request->input('page', 1),
                        'limit' => $request->input('pageSize', 10),
                        'total' => count($records),
                        'totalPages' => 1,
                        'hasPrev' => false,
                        'hasNext' => false
                    ];
                }
            }
            
            // Log if records array is empty for debugging
            if (empty($records)) {
                \Log::warning('No employee records returned from metadata engine', [
                    'metaData' => $metaData,
                    'org_id' => $org_id,
                    'record_count' => EmployeeRecords::where('organization_id', $org_id)->count()
                ]);
            }

            if (empty($records)) {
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

            $formattedEmployees = collect($records)->map(function ($record) {
                $EmployeeArray = is_array($record) ? $record : (array) $record;
                
                return [
                       'organization_person_id' => $EmployeeArray['organization_person_id'] ?? '',   
                       'employee_employment_record_id' => $EmployeeArray['employee_employment_record_id'] ?? '-',                             
                        'department' => $EmployeeArray['department_name'] ?? '-',
                        'designation' => $EmployeeArray['designation_name'] ?? '-',
                        'change_reason' => $EmployeeArray['change_reason'] ?? '-',
                        'start_date' => $EmployeeArray['start_date'] ?? '-',
                        'end_date' => $EmployeeArray['end_date'] ?? '-',
                        'employee_name' => $EmployeeArray['full_name'] ?? '-',
                        'remarks' => $EmployeeArray['remarks'] ?? '-',
                        'employee_code' => $EmployeeArray['employee_code'] ?? '-',
                        'increment_type' => $EmployeeArray['employee_increment_type_name'] ?? '-',
    
                    
                ];
            });
            return response()->json([
                'success' => true,
                'data' => $formattedEmployees,
                'pagination' => $metaData['pagination'] ?? [
                    'page' => $request->input('page', 1),
                    'limit' => $request->input('pageSize', 10),
                    'total' => count($formattedEmployees),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for employee records', [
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
            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');


            if ($request->input('mode') == 1) {
                $workshift = EmployeeRecords::with('designation', 'department', 'EmployeeIncrement.IncrementType', 'OrgPersons.Person')->where('organization_id', $org_id)->get();

                if ($workshift->isEmpty()) {
                    return response()->json([
                        'message' => 'workshift not found.'
                    ], 404);
                }
                $mappedWorkshift = $workshift->map(function ($dep) {
                    return [
                        'employee_name' => trim(
                            ($dep->employee->OrgPersons->Person->first_name ?? '') . ' ' .
                            ($dep->employee->OrgPersons->Person->middle_name ?? '') . ' ' .
                            ($dep->employee->OrgPersons->Person->last_name ?? '')
                        )
                        ,
                        'designation' => $dep->designation->designation_name ?? '',
                        'department' => $dep->department->department_name ?? '',
                        'increment_type' => $dep->EmployeeIncrement->IncrementType->employee_increment_type_name ?? '',
                       'start_date' => $dep->start_date ? Carbon::parse($dep->start_date)->format('Y-m-d') : null,
                         'end_date'   => $dep->end_date ? Carbon::parse($dep->end_date)->format('Y-m-d') : null,
                         'change_reason'=> $dep->change_reason ?? '',
                         'remarks'=> $dep->remarks ?? '',

                    ];
                });
                return response()->json($mappedWorkshift);
            }




            $query = EmployeeRecords::with('designation', 'department', 'EmployeeIncrement.IncrementType', 'employee.OrgPersons.Person')->where('organization_id', $org_id);
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('change_reason', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%');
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
                'message' => 'Employee records fetched successfully',
                'records' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching attendance break types: ' . $e->getMessage());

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
                'organization_person_id' => 'required|integer|exists:employees,organization_person_id',
                'organization_designation_id' => 'nullable|integer|exists:organization_designations,organization_designation_id',
                'organization_department_id' => 'nullable|integer|exists:organization_departments,organization_department_id',
                'employee_increment_id' => 'nullable|integer|exists:employee_increments,employee_increment_id',
                'start_date' => 'nullable|date|before_or_equal:today',
                'end_date' => 'nullable|date|after_or_equal:increment_date',
                'change_reason' => ['nullable', 'in:Promotion,Transfer,Demotion,Correction'],
                'remarks' => 'nullable|string|max:500'
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            EmployeeRecords::create(array_merge($data));
            return response()->json([
                'message' => 'Employee record  Added SuccessFully.',
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $record_id)
    {
        try {
            $request->merge(['organization_id' => $org_id, 'employee_employment_record_id' => $record_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_employment_record_id' => 'required|integer|exists:employee_employment_records,employee_employment_record_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Fetch the record with relationships
            $records = EmployeeRecords::with('designation', 'department', 'EmployeeIncrement.IncrementType', 'OrgPersons.Person')
                ->where('organization_id', $org_id)
                ->where('employee_employment_record_id', $record_id)
                ->first();

            if (!$records) {
                return response()->json([
                    'message' => 'Employee Record not found.',
                ], 404);
            }

            $RecordData = $records->toArray();
            $RecordData['start_date'] = $records->start_date ? Carbon::parse($records->start_date)->format('Y-m-d') : null;
            $RecordData['end_date'] = $records->end_date ? Carbon::parse($records->end_date)->format('Y-m-d') : null;

            return response()->json([
                'message' => 'Employee Records data Found',
                'records' => $RecordData
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $record_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'employee_employment_record_id' => $record_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_employment_record_id' => 'required|integer|exists:employee_employment_records,employee_employment_record_id',
                'organization_person_id' => 'required|integer|exists:employees,organization_person_id',
                'organization_designation_id' => 'nullable|integer|exists:organization_designations,organization_designation_id',
                'organization_department_id' => 'nullable|integer|exists:organization_departments,organization_department_id',
                'employee_increment_id' => 'nullable|integer|exists:employee_increments,employee_increment_id',
                'start_date' => 'nullable|date|before_or_equal:today',
                'end_date' => 'nullable|date|after_or_equal:increment_date',
                'change_reason' => ['nullable', 'in:Promotion,Transfer,Demotion,Correction'],
                'remarks' => 'nullable|string|max:500'
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $records = EmployeeRecords::find($record_id);
            $records->update($request->only([
                'organization_id',
                'organization_person_id',
                'organization_designation_id',
                'organization_department_id',
                'employee_increment_id',
                'start_date',
                'end_date',
                'change_reason',
                'remarks'
            ]));

            return response()->json([
                'message' => 'Employee Records updated  Successfully.',
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $record_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'employee_employment_record_id' => $record_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_employment_record_id' => 'required|integer|exists:employee_employment_records,employee_employment_record_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $records = EmployeeRecords::find($record_id);
            $records->delete();
            return response()->json([
                'message' => 'Employee records Deleted Successfully'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
