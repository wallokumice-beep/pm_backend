<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollComponent;
use App\Models\PayrollModels\PayrollComponentTypes;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\PayrollModels\PayrollLoan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class payrollLoanController extends Controller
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


            if ($request->input('mode') == 2) {
                // Delegate to indexWithFilters for filtered data, but without actual filters
                $metadataRequest = new Request([
                    'module_id'       => 'organization_payroll_loans',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_loan_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_loans');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $loans = PayrollLoan::with('LoanType', 'Employee.OrgPersons.Person')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $loans->map(function ($loan) {

                            $person = $loan->Employee->OrgPersons->Person;
                            return [
                                'organization_payroll_loan_id' => $loan->organization_payroll_loan_id,
                               'employee_name' => $person
    ? trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''))
    : '',
                                'employee_code' => $loan->Employee->OrgPersons->person_code,
                                'loan_type_name' => $loan->LoanType->loan_type_name,
                                'interest_rate' => $loan->interest_rate,
                                'emi_amount' => $loan->emi_amount,
                                'total_installments' => $loan->total_installments,
                                'installments_remaining' => $loan->installments_remaining,
                                'repayment_start_month' => $loan->repayment_start_month,
                                'status' => $loan->status,
                                'loan_amount' => $loan->loan_amount,
                                'balance_amount' => $loan->balance_amount,
                                'loan_date' => $loan->loan_date,
                                'remarks' => $loan->remarks,
                            ];
                        })->toArray(),
                            'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $loans->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

           
            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $loans = PayrollLoan::with('LoanType', 'Employee.OrgPersons.Person')->where('organization_id', $org_id)->get();

                if ($loans->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll loans not found.'
                    ], 404);
                }
                
                $mappedLoans = $loans->map(function ($loan) {
                    $employeeName = '';
                    if ($loan->Employee && $loan->Employee->OrgPersons && $loan->Employee->OrgPersons->Person) {
                        $person = $loan->Employee->OrgPersons->Person;
                        $employeeName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    return [
                        'employee_name' => $employeeName,
                        'employee_code' => $loan->Employee->employee_code ?? '',
                        'loan_type_name' => $loan->LoanType->loan_type_name ?? '',
                        'interest_rate' => $loan->interest_rate ?? null,
                        'emi_amount' => $loan->emi_amount ?? null,
                        'total_installments' => $loan->total_installments ?? null,
                        'installments_remaining' => $loan->installments_remaining ?? null,
                        'repayment_start_month' => $loan->repayment_start_month ?? '',
                        'status' => $loan->status ?? '',
                        'loan_amount' => $loan->loan_amount ?? null,
                        'balance_amount' => $loan->balance_amount ?? null,
                        'loan_date' => $loan->loan_date ?? '',
                        'remarks' => $loan->remarks ?? '',
                    ];
                });
                return response()->json($mappedLoans);
            }







            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');

            $query = PayrollLoan::with('LoanType', 'Employee.OrgPersons.Person')->where('organization_id', $org_id);

            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('payroll_component_type_name', 'like', '%' . $search . '%')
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

            // Return success response
            return response()->json([
                'message' => 'Payroll Loan  fetched successfully',
                'payroll' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching attendance break types: ' . $e->getMessage());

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

//         $metadataRequest = new Request([
//             'module_id'       => 'organization_payroll_loans',
//             'organization_id' => $org_id,
//             'filters'         => $request->input('filters', []),
//             'page'            => $request->input('page', 1),
//             'limit'           => $request->input('pageSize', 10),
//             'sort' => [
//                 'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_loan_id'),
//                 'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
//             ]
//         ]);

      
//         $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_loans');
//         $metaData = json_decode($metadataResponse->getContent(), true);

       

//         if (!isset($metaData['success']) || $metaData['success'] === false) {
//             Log::error('Metadata engine failed for payroll loans', ['response' => $metaData, 'request' => $metadataRequest->all()]);
//             $loans = PayrollLoan::with('LoanType', 'Employee.OrgPersons.Person')
//                 ->where('organization_id', $org_id)
//                 ->limit($request->input('pageSize', 10))
//                 ->get()
//                 ->toArray();

//                 // return $loans;
                
//             if (empty($loans)) {
//                 return response()->json([
//                     'success' => false,
//                     'message' => $metaData['message'] ?? 'Failed to fetch payroll loans data',
//                     'error' => $metaData['error'] ?? 'Unknown error',
//                     'data' => [],
//                     'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
//                 ], 200);
//             }
//             $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($loans), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
//         } else {
//             $loans = $metaData['data'] ?? [];
            
//             // Load relationships for loans from metadata
//             if (!empty($loans)) {
//                 $loanIds = collect($loans)->pluck('organization_payroll_loan_id')->filter()->toArray();
                
//                 Log::info('Loading relationships for loans', [
//                     'loan_ids' => $loanIds,
//                     'count' => count($loanIds)
//                 ]);
                
//                 if (!empty($loanIds)) {
//                     $loansWithRelations = PayrollLoan::with(['LoanType', 'Employee.OrgPersons.Person'])
//                         ->whereIn('organization_payroll_loan_id', $loanIds)
//                         ->get()
//                         ->keyBy('organization_payroll_loan_id');
                    
                   
                    
//                     // Merge relationship data into loans array
//                     $loans = collect($loans)->map(function($loan) use ($loansWithRelations) {
//                         $loanId = $loan['organization_payroll_loan_id'] ?? null;
                        
//                         if ($loanId && isset($loansWithRelations[$loanId])) {
//                             $loanModel = $loansWithRelations[$loanId];

//                             return $loanModel;
                            
//                             // Add Employee relationship with nested OrgPersons and Person
//                             if ($loanModel->Employee) {
//                                 if ($loanModel->Employee->OrgPersons) {
//                                     $loan['Employee'] = [
//                                         'OrgPersons' => [
//                                             'person_code' => $loanModel->Employee->OrgPersons->person_code ?? '',
//                                             'Person' => $loanModel->Employee->OrgPersons->Person ? [
//                                                 'first_name' => $loanModel->Employee->OrgPersons->Person->first_name ?? '',
//                                                 'middle_name' => $loanModel->Employee->OrgPersons->Person->middle_name ?? '',
//                                                 'last_name' => $loanModel->Employee->OrgPersons->Person->last_name ?? ''
//                                             ] : []
//                                         ]
//                                     ];
//                                 } else {
//                                     Log::warning('Employee exists but OrgPersons missing', ['loan_id' => $loanId]);
//                                 }
//                             } else {
//                                 Log::warning('Employee relationship missing', ['loan_id' => $loanId]);
//                             }
                            
//                             // Add LoanType relationship
//                             if ($loanModel->LoanType) {
//                                 $loan['LoanType'] = [
//                                     'loan_type_name' => $loanModel->LoanType->loan_type_name ?? ''
//                                 ];
//                             } else {
//                                 Log::warning('LoanType relationship missing', ['loan_id' => $loanId]);
//                             }
//                         } else {
//                             Log::warning('Loan not found in relations', ['loan_id' => $loanId]);
//                         }
                        
//                         return $loan;
//                     })->toArray();
//                 }
//             }
            
//             if (!isset($metaData['pagination'])) {
//                 $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($loans), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
//             }
//         }

        
//         if (empty($loans)) {
//             return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
//         }

//         $formattedLoans = collect($loans)->map(function ($loan) {
//             $loanArray = is_array($loan) ? $loan : (array) $loan;
        
//             // Extract nested data manually
//             $person = [];
//             if (isset($loanArray['Employee']['OrgPersons']['Person'])) {
//                 $person = $loanArray['Employee']['OrgPersons']['Person'];
//             }
            
//             $employeeCode = '';
//             if (isset($loanArray['Employee']['OrgPersons']['person_code'])) {
//                 $employeeCode = $loanArray['Employee']['OrgPersons']['person_code'];
//             }
            
//             $loanTypeName = '';
//             if (isset($loanArray['LoanType']['loan_type_name'])) {
//                 $loanTypeName = $loanArray['LoanType']['loan_type_name'];
//             }
        
//             return [
//                 'organization_payroll_loan_id' => $loanArray['organization_payroll_loan_id'] ?? null,
        
//                 'employee_name' => trim(
//                     ($person['first_name'] ?? '') . ' ' .
//                     ($person['middle_name'] ?? '') . ' ' .
//                     ($person['last_name'] ?? '')
//                 ),
        
//                 'employee_code' => $employeeCode,
        
//                 'loan_type_name' => $loanTypeName,
        
//                 'organization_id' => $loanArray['organization_id'] ?? null,
//                 'organization_entity_id' => $loanArray['organization_entity_id'] ?? null,
//                 'organization_person_id' => $loanArray['organization_person_id'] ?? null,
//                 'organization_payroll_loan_type_id' => $loanArray['organization_payroll_loan_type_id'] ?? null,
        
//                 'loan_date' => $loanArray['loan_date'] ?? '',
//                 'loan_amount' => $loanArray['loan_amount'] ?? null,
//                 'balance_amount' => $loanArray['balance_amount'] ?? null,
//                 'interest_rate' => $loanArray['interest_rate'] ?? null,
//                 'emi_amount' => $loanArray['emi_amount'] ?? null,
//                 'total_installments' => $loanArray['total_installments'] ?? null,
//                 'installments_remaining' => $loanArray['installments_remaining'] ?? null,
//                 'repayment_start_month' => $loanArray['repayment_start_month'] ?? '',
//                 'status' => $loanArray['status'] ?? '',
//                 'remarks' => $loanArray['remarks'] ?? '',
//             ];
//         });

//         Log::info('Payroll loans after formatting', [
//             'total_formatted' => $formattedLoans->count(),
//             'pagination' => $metaData['pagination']
//         ]);

//         return response()->json([
//             'success' => true,
//             'data' => $formattedLoans,
//             'pagination' => $metaData['pagination'],
//             'filters' => $request->input('filters', [])
//         ], 200);
//     } catch (\Exception $e) {
//         Log::error('Error in indexWithFilters for payroll loans', [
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
        // ================= AUTH =================
        $user = Auth::guard('applicationusers')->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated'
            ], 401);
        }

        $organizationIds = $user->Client->Organization
            ->pluck('organization_id')
            ->toArray();

        if (!in_array((int)$org_id, $organizationIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid organization access'
            ], 401);
        }

        // ================= METADATA =================
        $metadataRequest = new Request([
            'module_id'       => 'organization_payroll_loans',
            'organization_id' => $org_id,
            'filters'         => $request->input('filters', []),
            'page'            => $request->input('page', 1),
            'limit'           => $request->input('pageSize', 10),
            'sort' => [
                'field'     => $request->input('sort.field', 'organization_payroll_loan_id'),
                'direction' => $request->input('sort.direction', 'desc')
            ]
        ]);

        $metadataResponse = $this->metadataController
            ->getFilteredData($metadataRequest, 'organization_payroll_loans');

        $metaData = json_decode($metadataResponse->getContent(), true);

        // ================= FETCH LOANS =================
        if (!isset($metaData['success']) || $metaData['success'] === false) {

            // Fallback – direct query
            $loanModels = PayrollLoan::with([
                    'LoanType',
                    'Employee.OrgPersons.Person'
                ])
                ->where('organization_id', $org_id)
                ->limit($request->input('pageSize', 10))
                ->get();

            $pagination = [
                'page' => $request->input('page', 1),
                'limit' => $request->input('pageSize', 10),
                'total' => $loanModels->count(),
                'totalPages' => 1,
                'hasPrev' => false,
                'hasNext' => false
            ];

        } else {

            $loanIds = collect($metaData['data'])
                ->pluck('organization_payroll_loan_id')
                ->filter()
                ->values()
                ->toArray();

            $loanModels = PayrollLoan::with([
                    'LoanType',
                    'Employee.OrgPersons.Person'
                ])
                ->whereIn('organization_payroll_loan_id', $loanIds)
                ->get();

            $pagination = $metaData['pagination'];
        }

        // ================= FORMAT RESPONSE =================
        $formattedLoans = $loanModels->map(function ($loan) {

            $person = optional(
                optional(
                    optional($loan->Employee)->OrgPersons
                )->Person
            );

            return [
                'organization_payroll_loan_id' => $loan->organization_payroll_loan_id,

                // ✅ EMPLOYEE DATA (NOW WORKS)
                'employee_name' =>
                    trim(
                        ($person->first_name ?? '') . ' ' .
                        ($person->middle_name ?? '') . ' ' .
                        ($person->last_name ?? '')
                    ),

                'employee_code' =>
                    optional(
                        optional($loan->Employee)->OrgPersons
                    )->person_code ?? '',

                'loan_type_name' =>
                    $loan->LoanType->loan_type_name ?? '',

                // ================= LOAN DATA =================
                'organization_id' => $loan->organization_id,
                'organization_entity_id' => $loan->organization_entity_id,
                'organization_person_id' => $loan->organization_person_id,
                'organization_payroll_loan_type_id' => $loan->organization_payroll_loan_type_id,

                'loan_date' => $loan->loan_date,
                'loan_amount' => $loan->loan_amount,
                'balance_amount' => $loan->balance_amount,
                'interest_rate' => $loan->interest_rate,
                'emi_amount' => $loan->emi_amount,
                'total_installments' => $loan->total_installments,
                'installments_remaining' => $loan->installments_remaining,
                'repayment_start_month' => $loan->repayment_start_month,
                'status' => $loan->status,
                'remarks' => $loan->remarks ?? '',
            ];
        });

        // ================= RESPONSE =================
        return response()->json([
            'success' => true,
            'data' => $formattedLoans,
            'pagination' => $pagination,
            'filters' => $request->input('filters', [])
        ], 200);

    } catch (\Exception $e) {
        Log::error('Payroll Loan Error', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);

        return response()->json([
            'success' => false,
            'message' => 'Server Error',
            'error' => $e->getMessage()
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
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'organization_payroll_loan_type_id' => 'nullable|integer|exists:organization_payroll_loan_types,organization_payroll_loan_type_id',
                'status' => 'nullable|in:Requested,Approved,Rejected,Disbursed,InRepayment',
                'loan_amount' => 'nullable|numeric',
                'balance_amount' => 'nullable|numeric',
                'interest_rate' => 'nullable|numeric',
                'emi_amount' => 'nullable|numeric',
                'total_installments' => 'nullable|integer',
                'installments_remaining' => 'nullable|integer',
                'repayment_start_month' => 'required|date',
                'loan_date' => 'required|date',
                'remarks' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollLoan::create($data);

            return response()->json([
                'message' => 'Payroll Loan added successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating payroll loan : ' . $e->getMessage());
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function show(Request $request, $org_id, $loan_id)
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
                'organization_payroll_loan_id' => $loan_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_loan_id' => 'required|integer|exists:organization_payroll_loans,organization_payroll_loan_id',

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollLoan::find($loan_id);
            $payroll->load('LoanType', 'Employee.OrgPersons.Person');
            return response()->json([
                'message' => 'Payroll loan found',
                'payroll' => $payroll
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function update(Request $request, $org_id, $loan_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_loan_id' => $loan_id
            ]);
            $rules = [
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_payroll_loan_type_id' => 'nullable|integer|exists:organization_payroll_loan_types,organization_payroll_loan_type_id',
                  'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'status' => 'nullable|in:Requested,Approved,Rejected,Disbursed,InRepayment',
                'loan_amount' => 'nullable|numeric',
                'balance_amount' => 'nullable|numeric',
                'interest_rate' => 'nullable|numeric',
                'emi_amount' => 'nullable|numeric',
                'total_installments' => 'nullable|integer',
                'installments_remaining' => 'nullable|integer',
                'repayment_start_month' => 'required|date',
                'loan_date' => 'required|date',
                'remarks' => 'nullable|string',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollLoan::find($loan_id);
            $payroll->update($request->only([
                'organization_person_id',
                'organization_entity_id',
                'organization_id',
                'organization_payroll_loan_type_id',
                'loan_date',
                'loan_amount',
                'balance_amount',
                'interest_rate',
                'emi_amount',
                'total_installments',
                'installments_remaining',
                'repayment_start_month',
                'status',
                'remarks'
            ]));
            return response()->json([
                'message' => 'Payroll loan  Updated Successfully.',
                'payroll' => $payroll
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $load_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_loan_id' => $load_id
            ]);
            $validator = Validator::make($request->all(), [
                   'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_payroll_loan_type_id' => 'nullable|integer|exists:organization_payroll_loan_types,organization_payroll_loan_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollLoan::find($load_id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll loan Deleted Successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }



}
