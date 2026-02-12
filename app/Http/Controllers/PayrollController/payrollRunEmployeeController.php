<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollRunEmployee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class payrollRunEmployeeController extends Controller
{


    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
    }



    public function index(Request $request, $org_id)
    {
        try {
            // Get the authenticated user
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



               // Handle mode=2 for PersonalizeDataGrid
               if ($request->input('mode') == 2) {
                // Delegate to indexWithFilters for filtered data, but without actual filters
                $metadataRequest = new Request([
                    'module_id'       => 'organization_payroll_run_employees',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_run_employee_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_run_employees');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $runEmployees = PayrollRunEmployee::with('Employee.OrgPersons.Person', 'PayrollRun')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $runEmployees->map(function ($runEmployee) {
                            return [
                                'organization_payroll_run_employee_id' => $runEmployee->organization_payroll_run_employee_id,
                                'employee_name' => $runEmployee->Employee->OrgPersons->Person->first_name . ' ' . $runEmployee->Employee->OrgPersons->Person->middle_name . ' ' . $runEmployee->Employee->OrgPersons->Person->last_name,
                                'employee_code' => $runEmployee->Employee->OrgPersons->person_code,
                                'payroll_run' => $runEmployee->PayrollRun->period_start_date,
                                'gross_earnings' => $runEmployee->gross_earnings,
                                'total_deductions' => $runEmployee->total_deductions,
                                'net_pay' => $runEmployee->net_pay,
                                'status' => $runEmployee->status,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $runEmployees->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $runEmployees = PayrollRunEmployee::with('Employee.OrgPersons.Person', 'PayrollRun')->where('organization_id', $org_id)->get();

                if ($runEmployees->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll run employees not found.'
                    ], 404);
                }
                
                $mappedRunEmployees = $runEmployees->map(function ($runEmployee) {
                    $employeeName = '';
                    if ($runEmployee->Employee && $runEmployee->Employee->OrgPersons && $runEmployee->Employee->OrgPersons->Person) {
                        $person = $runEmployee->Employee->OrgPersons->Person;
                        $employeeName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    return [
                        'employee_name' => $employeeName,
                        'employee_code' => $runEmployee->Employee->OrgPersons->person_code ?? '',
                        'payroll_run' => $runEmployee->PayrollRun->period_start_date ?? '',
                        'gross_earnings' => $runEmployee->gross_earnings ?? null,
                        'total_deductions' => $runEmployee->total_deductions ?? null,
                        'net_pay' => $runEmployee->net_pay ?? null,
                        'status' => $runEmployee->status ?? '',
                        'remarks' => $runEmployee->remarks ?? '',
                    ];
                });
                return response()->json($mappedRunEmployees);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = PayrollRunEmployee::with('Employee.OrgPersons.Person', 'PayrollRun')->where('organization_id', $org_id);

            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('employee_name', 'like', '%' . $search . '%')
                        ->orWhere('status', 'like', '%' . $search . '%');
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
                'message' => 'Payroll Run Employees fetched successfully',
                'run_employees' => $statusTypes
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error fetching payroll run employees: ' . $e->getMessage());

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
            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'organization_payroll_run_id' => 'nullable|integer|exists:organization_payroll_runs,organization_payroll_run_id',
                'status' => 'nullable|in:Pending,Processed,Approved.Hold',
                'gross_earnings' => 'nullable|numeric',
                'total_deductions' => 'nullable|numeric',
                'net_pay' => 'nullable|numeric',
                'remarks' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollRunEmployee::create($data);

            return response()->json([
                'message' => 'Payroll run employee created successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating payroll run Employee : ' . $e->getMessage());
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 401);
            }
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_run_employee_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_run_employee_id' => 'required|integer|exists:organization_payroll_run_employees,organization_payroll_run_employee_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollRunEmployee::find($id);
            $payroll->load('PayrollRun', 'Employee');
            return response()->json([
                'message' => 'Payroll run employee found',
                'payroll' => $payroll
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_run_employee_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_run_employee_id' => 'required|integer|exists:organization_payroll_run_employees,organization_payroll_run_employee_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'organization_payroll_run_id' => 'nullable|integer|exists:organization_payroll_runs,organization_payroll_run_id',
                'status' => 'nullable|in:Pending,Processed,Approved.Hold',
                'gross_earnings' => 'nullable|numeric',
                'total_deductions' => 'nullable|numeric',
                'net_pay' => 'nullable|numeric',
                'remarks' => 'nullable|string',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollRunEmployee::find($id);
            $payroll->update($request->only([
                'organization_entity_id',
                'organization_id',
                'organization_payroll_run_id',
                'organization_person_id',
                'gross_earnings',
                'total_deductions',
                'net_pay',
                'status',
                'remarks'
            ]));
            return response()->json([
                'message' => 'Payroll run Employees Updated Successfully.',
                'run_employees' => $payroll
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_run_employee_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_run_employee_id' => 'required|integer|exists:organization_payroll_run_employees,organization_payroll_run_employee_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollRunEmployee::find($id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll run Employees Deleted Successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    // public function indexWithFilters(Request $request, $org_id)
    // {
    //     try {
    //         $user = Auth::guard('applicationusers')->user();
    //         if (!$user) {
    //             return response()->json(['success' => false, 'message' => 'Unauthenticated. Please log in.'], 401);
    //         }
    //         $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
    //         if (!in_array((int) $org_id, $organizationIds)) {
    //             return response()->json(['success' => false, 'messages' => 'Unauthenticated - Invalid organization access'], 401);
    //         }

    //         $originalFilters = $request->input('filters', []);

    //         $metadataRequest = new Request([
    //             'module_id'       => 'organization_payroll_run_employees',
    //             'organization_id' => $org_id,
    //             'filters'         => $originalFilters,
    //             'page'            => $request->input('page', 1),
    //             'limit'           => $request->input('pageSize', 10),
    //             'sort' => [
    //                 'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_run_employee_id'),
    //                 'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
    //             ]
    //         ]);

    //         $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_run_employees');
    //         $metaData = json_decode($metadataResponse->getContent(), true);

    //         Log::info('Payroll run employees metadata response', [
    //             'success' => $metaData['success'] ?? false,
    //             'data_count' => count($metaData['data'] ?? []),
    //             'pagination' => $metaData['pagination'] ?? null
    //         ]);

    //         if (!isset($metaData['success']) || $metaData['success'] === false) {
    //             Log::error('Metadata engine failed for payroll run employees', ['response' => $metaData, 'request' => $metadataRequest->all()]);
    //             $runEmployees = PayrollRunEmployee::with('Employee.OrgPersons.Person', 'PayrollRun')->where('organization_id', $org_id)
    //                 ->limit($request->input('pageSize', 10))
    //                 ->get()
    //                 ->toArray();
    //             if (empty($runEmployees)) {
    //                 return response()->json([
    //                     'success' => false,
    //                     'message' => $metaData['message'] ?? 'Failed to fetch payroll run employees data',
    //                     'error' => $metaData['error'] ?? 'Unknown error',
    //                     'data' => [],
    //                     'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
    //                 ], 200);
    //             }
    //             $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($runEmployees), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //         } else {
    //             $runEmployees = $metaData['data'] ?? [];
    //             if (!isset($metaData['pagination'])) {
    //                 $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($runEmployees), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //             }
    //         }

    //         Log::info('Payroll run employees before formatting', [
    //             'total_run_employees' => count($runEmployees),
    //             'org_id' => $org_id
    //         ]);

    //             if (empty($runEmployees)) {
    //             return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
    //         }

    //         $formattedRunEmployees = collect($runEmployees)->map(function ($runEmployee) {
    //             $runEmployeeArray = is_array($runEmployee) ? $runEmployee : (array) $runEmployee;
    //             return [
    //                 'organization_payroll_run_employee_id' => $runEmployeeArray['organization_payroll_run_employee_id'] ?? null,
    //                 'organization_id' => $runEmployeeArray['organization_id'] ?? null,
    //                 'employee_name' => $runEmployeeArray['Employee']['OrgPersons']['Person']['first_name'] . ' ' . $runEmployeeArray['Employee']['OrgPersons']['Person']['middle_name'] . ' ' . $runEmployeeArray['Employee']['OrgPersons']['Person']['last_name'] ?? null,
    //                 'employee_code' => $runEmployeeArray['Employee']['OrgPersons']['Person']['person_code'] ?? null,
    //                 'payroll_run' => $runEmployeeArray['PayrollRun']['period_start_date'] ?? null,
    //                 'gross_earnings' => $runEmployeeArray['gross_earnings'] ?? null,
    //                 'total_deductions' => $runEmployeeArray['total_deductions'] ?? null,
    //                 'net_pay' => $runEmployeeArray['net_pay'] ?? null,
    //                 'status' => $runEmployeeArray['status'] ?? null,
    //                 'remarks' => $runEmployeeArray['remarks'] ?? null,
    //             ];
    //         });

    //         return response()->json([
    //             'success' => true,
    //             'data' => $formattedRunEmployees,
    //             'pagination' => $metaData['pagination'],
    //             'filters' => $originalFilters
    //         ], 200);
    //     } catch (\Exception $e) {
    //         Log::error('Error in indexWithFilters for payroll run employees', [
    //             'error' => $e->getMessage(),
    //             'trace' => $e->getTraceAsString(),
    //             'org_id' => $org_id
    //         ]);
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Server Error',
    //             'error' => $e->getMessage(),
    //             'data' => []
    //         ], 500);
    //     }
    // }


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
            'module_id'       => 'organization_payroll_run_employees',
            'organization_id' => $org_id,
            'filters'         => $originalFilters,
            'page'            => $request->input('page', 1),
            'limit'           => $request->input('pageSize', 10),
            'sort' => [
                'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_run_employee_id'),
                'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
            ]
        ]);

        $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_run_employees');
        $metaData = json_decode($metadataResponse->getContent(), true);

        Log::info('Payroll run employees metadata response', [
            'success' => $metaData['success'] ?? false,
            'data_count' => count($metaData['data'] ?? []),
            'pagination' => $metaData['pagination'] ?? null
        ]);

        if (!isset($metaData['success']) || $metaData['success'] === false) {
            Log::error('Metadata engine failed for payroll run employees', ['response' => $metaData, 'request' => $metadataRequest->all()]);
            $runEmployees = PayrollRunEmployee::with('Employee.OrgPersons.Person', 'PayrollRun')->where('organization_id', $org_id)
                ->limit($request->input('pageSize', 10))
                ->get()
                ->toArray();
            if (empty($runEmployees)) {
                return response()->json([
                    'success' => false,
                    'message' => $metaData['message'] ?? 'Failed to fetch payroll run employees data',
                    'error' => $metaData['error'] ?? 'Unknown error',
                    'data' => [],
                    'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                ], 200);
            }
            $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($runEmployees), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
        } else {
            $runEmployees = $metaData['data'] ?? [];
            if (!isset($metaData['pagination'])) {
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($runEmployees), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            }
        }

        Log::info('Payroll run employees before formatting', [
            'total_run_employees' => count($runEmployees),
            'org_id' => $org_id
        ]);

        if (empty($runEmployees)) {
            return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
        }

        // Fetch related data
        $runEmployeeIds = collect($runEmployees)->pluck('organization_payroll_run_employee_id')->filter()->toArray();
        $relatedData = [];
        
        if (!empty($runEmployeeIds)) {
            $relatedData = PayrollRunEmployee::with('Employee.OrgPersons.Person', 'PayrollRun')
                ->whereIn('organization_payroll_run_employee_id', $runEmployeeIds)
                ->get()
                ->keyBy('organization_payroll_run_employee_id')
                ->toArray();
        }

        $formattedRunEmployees = collect($runEmployees)->map(function ($runEmployee) use ($relatedData) {
            $runEmployeeArray = is_array($runEmployee) ? $runEmployee : (array) $runEmployee;
            $runEmployeeId = $runEmployeeArray['organization_payroll_run_employee_id'] ?? null;
            $related = $relatedData[$runEmployeeId] ?? null;
            
            $employeeName = null;
            $employeeCode = null;
            $payrollRun = null;
            
            if ($related) {
                $firstName = $related['employee']['org_persons']['person']['first_name'] ?? '';
                $middleName = $related['employee']['org_persons']['person']['middle_name'] ?? '';
                $lastName = $related['employee']['org_persons']['person']['last_name'] ?? '';
                $employeeName = trim("$firstName $middleName $lastName");
                $employeeCode = $related['employee']['org_persons']['person']['person_code'] ?? null;
                $payrollRun = $related['payroll_run']['period_start_date'] ?? null;
            }
            
            return [
                'organization_payroll_run_employee_id' => $runEmployeeId,
                'organization_id' => $runEmployeeArray['organization_id'] ?? null,
                'employee_name' => $employeeName,
                'employee_code' => $employeeCode,
                'payroll_run' => $payrollRun,
                'gross_earnings' => $runEmployeeArray['gross_earnings'] ?? null,
                'total_deductions' => $runEmployeeArray['total_deductions'] ?? null,
                'net_pay' => $runEmployeeArray['net_pay'] ?? null,
                'status' => $runEmployeeArray['status'] ?? null,
                'remarks' => $runEmployeeArray['remarks'] ?? null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $formattedRunEmployees,
            'pagination' => $metaData['pagination'],
            'filters' => $originalFilters
        ], 200);
    } catch (\Exception $e) {
        Log::error('Error in indexWithFilters for payroll run employees', [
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

}




