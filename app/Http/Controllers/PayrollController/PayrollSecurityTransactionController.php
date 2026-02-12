<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollSecurity;
use App\Models\PayrollModels\SecurityTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PayrollSecurityTransactionController extends Controller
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
                    'module_id'       => 'organization_payroll_security_transactions',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_security_transaction_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_security_transactions');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $structures = SecurityTransaction::with('OrganizationPerson.Person', 'PayrollSecurity')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $structures->map(function ($structure) {
                            return [
                                'organization_payroll_security_transaction_id' => $structure->organization_payroll_security_transaction_id,
                                'employee_name' => $structure->OrganizationPerson->Person->first_name . ' ' . $structure->OrganizationPerson->Person->middle_name . ' ' . $structure->OrganizationPerson->Person->last_name,
                                'employee_code' => 
                                $structure->OrganizationPerson->person_code,
                                'security_amount' => $structure->PayrollSecurity->security_amount ?? null,
                                'balance_amount' => $structure->PayrollSecurity->balance_amount ?? null,
                                'recovery_months' => $structure->PayrollSecurity->recovery_months ?? null,
                                'installment_amount' => $structure->PayrollSecurity->installment_amount ?? null,
                                'recovery_start_month' => $structure->PayrollSecurity->recovery_start_month ?? null,
                                'status' => $structure->PayrollSecurity->status ?? null,
                                'transaction_type' => $structure->PayrollSecurity->transaction_type,
                                'transaction_date' => $structure->transaction_date,
                                'amount' => $structure->amount,
                                'payment_mode' => $structure->payment_mode,
                                'reference_no' => $structure->reference_no,
                                'remarks' => $structure->remarks,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $structures->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }



            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $transactions = SecurityTransaction::with('OrganizationPerson.Person', 'PayrollSecurity')->where('organization_id', $org_id)->get();

                if ($transactions->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll security transactions not found.'
                    ], 404);
                }
                
                $mappedTransactions = $transactions->map(function ($transaction) {
                    $personName = '';
                    if ($transaction->OrganizationPerson && $transaction->OrganizationPerson->Person) {
                        $person = $transaction->OrganizationPerson->Person;
                        $personName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    return [
                        'employee_name' => $personName,
                        'employee_code' => $transaction->OrganizationPerson->person_code ?? '',
                        'security_amount' => $transaction->PayrollSecurity->security_amount ?? null,
                        'balance_amount' => $transaction->PayrollSecurity->balance_amount ?? null,
                        'recovery_months' => $transaction->PayrollSecurity->recovery_months ?? null,
                        'installment_amount' => $transaction->PayrollSecurity->installment_amount ?? null,
                        'recovery_start_month' => $transaction->PayrollSecurity->recovery_start_month ?? null,
                        'status' => $transaction->PayrollSecurity->status ?? null,
                       'transaction_type' => $structure->PayrollSecurity->transaction_type ?? null,
                        'transaction_date' => $transaction->transaction_date ?? '',
                        'amount' => $transaction->amount ?? null,
                        'payment_mode' => $transaction->payment_mode ?? '',
                        'reference_no' => $transaction->reference_no ?? '',
                        'remarks' => $transaction->remarks ?? '',
                    ];
                });
                return response()->json($mappedTransactions);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');

            $query = SecurityTransaction::with('OrganizationPerson.Person', 'PayrollSecurity')->where('organization_id', $org_id);
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('employee_name', 'like', '%' . $search . '%')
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
                'message' => 'Payroll security transaction  fetched successfully',
                'payroll' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching security transaction' . $e->getMessage());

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
                'organization_payroll_security_id' => 'nullable|integer|exists:organization_payroll_securities,organization_payroll_security_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'transaction_type' => 'required|in:Collection,Refund,Completed,Adjustment,Forfeited',
                'amount' => 'nullable|numeric|min:0',
                'reference_no' => 'nullable|string|max:100',
                'transaction_date' => 'nullable|date',
                'payment_mode' => 'required|in:Cash,Cheque,BankTransfer,SalaryDeduction,other',
                'remarks' => 'nullable|string|max:255',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            SecurityTransaction::create($data);
            return response()->json([
                'message' => 'payroll security transaction added successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating salary structure type: ' . $e->getMessage());
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $security_id)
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
                'organization_payroll_security_id' => $security_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_security_transaction_id' => 'required|integer|exists:organization_payroll_security_transactions,organization_payroll_security_transaction_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $salary = SecurityTransaction::with('OrganizationPerson.Person', 'PayrollSecurity')->find($security_id);
            return response()->json([
                'message' => 'Payroll security transaction  found',
                'Payroll' => $salary
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $security_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_security_id' => $security_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_security_transaction_id' => 'required|integer|exists:organization_payroll_security_transactions,organization_payroll_security_transaction_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_payroll_security_id' => 'nullable|integer|exists:organization_payroll_securities,organization_payroll_security_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'transaction_type' => 'required|in:Collection,Refund,Completed,Adjustment,Forfeited',
                'amount' => 'nullable|numeric|min:0',
                'reference_no' => 'nullable|string|max:100',
                'transaction_date' => 'nullable|date',
                'payment_mode' => 'required|in:Cash,Cheque,BankTransfer,SalaryDeduction,other',
                'remarks' => 'nullable|string|max:255',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $salary = PayrollSecurity::find($security_id);
            $salary->update($request->only([
                'organization_entity_id',
                'organization_id',
                'organization_person_id',
                'security_amount',
                'balance_amount',
                'recovery_months',
                'installment_amount',
                'recovery_start_month',
                'status',
                'remarks',
            ]));
            return response()->json([
                'message' => 'Payroll Security transaction Updated Successfully.',
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $security_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_security_id' => $security_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_security_transaction_id' => 'required|integer|exists:organization_payroll_security_transactions,organization_payroll_security_transaction_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $salary = SecurityTransaction::find($security_id);
            $salary->delete();
            return response()->json([
                'message' => 'Payroll security transaction deleted Successfully'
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
    //             'module_id'       => 'organization_payroll_security_transactions',
    //             'organization_id' => $org_id,
    //             'filters'         => $originalFilters,
    //             'page'            => $request->input('page', 1),
    //             'limit'           => $request->input('pageSize', 10),
    //             'sort' => [
    //                 'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_security_transaction_id'),
    //                 'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
    //             ]
    //         ]);

    //         Log::info('Security transactions filters request', [
    //             'filters' => $request->input('filters', []),
    //             'org_id' => $org_id
    //         ]);

    //         $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_security_transactions');
    //         $metaData = json_decode($metadataResponse->getContent(), true);

    //         Log::info('Security transactions metadata response', [
    //             'success' => $metaData['success'] ?? false,
    //             'data_count' => count($metaData['data'] ?? []),
    //             'pagination' => $metaData['pagination'] ?? null
    //         ]);

    //         if (!isset($metaData['success']) || $metaData['success'] === false) {
    //             Log::error('Metadata engine failed for security transactions', ['response' => $metaData, 'request' => $metadataRequest->all()]);
    //             $structures = SecurityTransaction::with('OrganizationPerson.Person', 'PayrollSecurity')->where('organization_id', $org_id)
    //                 ->limit($request->input('pageSize', 10))
    //                 ->get()
    //                 ->toArray();
    //             if (empty($structures)) {
    //                 return response()->json([
    //                     'success' => false,
    //                     'message' => $metaData['message'] ?? 'Failed to fetch security transactions data',
    //                     'error' => $metaData['error'] ?? 'Unknown error',
    //                     'data' => [],
    //                     'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
    //                 ], 200);
    //             }
    //             $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($structures), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //         } else {
    //             $structures = $metaData['data'] ?? [];
    //             if (!isset($metaData['pagination'])) {
    //                 $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($structures), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //             }
    //         }

    //         Log::info('Security transactions before formatting', [
    //             'total_structures' => count($structures),
    //             'org_id' => $org_id
    //         ]);

    //         if (empty($structures)) {
    //             return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
    //         }

    //         // Get person and security IDs to load relationships
    //         $employeeIds = collect($structures)->pluck('organization_person_id')->filter()->unique()->toArray();
    //         $securityIds = collect($structures)->pluck('organization_payroll_security_id')->filter()->unique()->toArray();
            
    //         $persons = [];
    //         $securities = [];
            
    //         if (!empty($employeeIds)) {
    //             $persons = \App\Models\PersonModel\OrganizationPerson::whereIn('organization_person_id', $employeeIds)
    //                 ->with(['OrgPersons.Person'])
    //                 ->get()
    //                 ->mapWithKeys(function ($employee) {
    //                     $employeeName = '';
    //                     $employeeCode = $employee->person_code ?? '';
    //                     if ($employee->OrganizationPerson && $employee->OrganizationPerson->Person) {
    //                         $person = $employee->OrganizationPerson->Person;
    //                         $personName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
    //                     }
    //                     return [$person->organization_person_id => [
    //                         'person_name' => $personName,
    //                         'person_code' => $personCode
    //                     ]];
    //                 })
    //                 ->toArray();
    //         }
            
    //         if (!empty($cycleIds)) {
    //             $securities = PayrollSecurity::whereIn('organization_payroll_security_id', $securityIds)
    //                 ->pluck('security_amount', 'organization_payroll_security_id')
    //                 ->toArray();
    //         }

    //         $formattedStructures = collect($structures)->map(function ($structure) use ($employees, $cycles) {
    //             $structureArray = is_array($structure) ? $structure : (array) $structure;
    //             $personId = $structureArray['organization_person_id'] ?? null;
    //             $securityId = $structureArray['organization_payroll_security_id'] ?? null;
                
    //             return [
    //                 'organization_payroll_security_transaction_id' => $structureArray['organization_payroll_security_transaction_id'] ?? null,
    //                 'organization_id' => $structureArray['organization_id'] ?? null,
    //                 'organization_entity_id' => $structureArray['organization_entity_id'] ?? null,
    //                 'organization_person_id' => $personId,
    //                 'organization_payroll_security_id' => $securityId,
    //                 'security_amount' => $securities[$securityId] ?? null,
    //                 'balance_amount' => $structureArray['balance_amount'] ?? null,
    //                 'recovery_months' => $structureArray['recovery_months'] ?? null,
    //                 'installment_amount' => $structureArray['installment_amount'] ?? null,
    //                 'recovery_start_month' => $structureArray['recovery_start_month'] ?? null,
    //                 'status' => $structureArray['status'] ?? null,
    //                 'transaction_type' => $structureArray['transaction_type'] ?? '',
    //                 'transaction_date' => $structureArray['transaction_date'] ?? '',
    //                 'amount' => $structureArray['amount'] ?? null,
    //                 'payment_mode' => $structureArray['payment_mode'] ?? '',
    //                 'reference_no' => $structureArray['reference_no'] ?? '',
    //                 'remarks' => $structureArray['remarks'] ?? '',
    //             ];
    //         });

    //         return response()->json([
    //             'success' => true,
    //             'data' => $formattedStructures,
    //             'pagination' => $metaData['pagination'],
    //             'filters' => $originalFilters
    //         ], 200);
    //     } catch (\Exception $e) {
    //         Log::error('Error in indexWithFilters for security transactions', [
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

        if (!in_array((int) $org_id, $organizationIds)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid organization access'
            ], 401);
        }

        // ================= METADATA =================
        $metadataRequest = new Request([
            'module_id'       => 'organization_payroll_security_transactions',
            'organization_id' => $org_id,
            'filters'         => $request->input('filters', []),
            'page'            => $request->input('page', 1),
            'limit'           => $request->input('pageSize', 10),
            'sort' => [
                'field'     => $request->input(
                    'sort.field',
                    'organization_payroll_security_transaction_id'
                ),
                'direction' => $request->input(
                    'sort.direction',
                    'desc'
                )
            ]
        ]);

        $metadataResponse = $this->metadataController
            ->getFilteredData(
                $metadataRequest,
                'organization_payroll_security_transactions'
            );

        $metaData = json_decode($metadataResponse->getContent(), true);

        // ================= FETCH TRANSACTIONS =================
        if (!isset($metaData['success']) || $metaData['success'] === false) {

            // 🔁 Fallback – direct query
            $transactionModels = SecurityTransaction::with([
                    'OrganizationPerson.Person',
                    'PayrollSecurity'
                ])
                ->where('organization_id', $org_id)
                ->limit($request->input('pageSize', 10))
                ->get();

            $pagination = [
                'page'        => $request->input('page', 1),
                'limit'       => $request->input('pageSize', 10),
                'total'       => $transactionModels->count(),
                'totalPages'  => 1,
                'hasPrev'     => false,
                'hasNext'     => false
            ];

        } else {

            $transactionIds = collect($metaData['data'])
                ->pluck('organization_payroll_security_transaction_id')
                ->filter()
                ->values()
                ->toArray();

            $transactionModels = SecurityTransaction::with([
                    'OrganizationPerson.Person',
                    'PayrollSecurity'
                ])
                ->whereIn(
                    'organization_payroll_security_transaction_id',
                    $transactionIds
                )
                ->get();

            $pagination = $metaData['pagination'];
        }

        // ================= FORMAT RESPONSE =================
        $formattedTransactions = $transactionModels->map(function ($transaction) {

            $person = optional(
                optional($transaction->OrganizationPerson)->Person
            );

            return [
                'organization_payroll_security_transaction_id' =>
                    $transaction->organization_payroll_security_transaction_id,

                // ✅ EMPLOYEE
                'employee_name' =>
                    trim(
                        ($person->first_name ?? '') . ' ' .
                        ($person->middle_name ?? '') . ' ' .
                        ($person->last_name ?? '')
                    ),

                'employee_code' =>
                    optional($transaction->OrganizationPerson)->person_code ?? '',

                // ✅ SECURITY INFO
                'organization_payroll_security_id' =>
                    $transaction->organization_payroll_security_id,

                'security_amount' =>$transaction->PayrollSecurity->security_amount,

                // ================= TRANSACTION DATA =================
                'organization_id' => $transaction->organization_id,
                'organization_person_id' => $transaction->organization_person_id,

                'balance_amount' => $transaction->PayrollSecurity->balance_amount,
                'recovery_months' => $transaction->PayrollSecurity->recovery_months,
                'installment_amount' => $transaction->PayrollSecurity->installment_amount,
                'recovery_start_month' => $transaction->PayrollSecurity->recovery_start_month,

                'transaction_type' => $transaction->PayrollSecurity->transaction_type,
                'transaction_date' => $transaction->transaction_date,
                'amount' => $transaction->amount,
                'payment_mode' => $transaction->payment_mode,
                'reference_no' => $transaction->reference_no,
                'status' => $transaction->PayrollSecurity->status,
                'remarks' => $transaction->remarks ?? '',
            ];
        });


        // 'Cash','Cheque','BankTransfer','SalaryDeduction','Other'

        // ================= RESPONSE =================
        return response()->json([
            'success'    => true,
            'data'       => $formattedTransactions,
            'pagination' => $pagination,
            'filters'    => $request->input('filters', [])
        ], 200);

    } catch (\Exception $e) {

        \Log::error('Payroll Security Transaction Error', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'org_id' => $org_id
        ]);

        return response()->json([
            'success' => false,
            'message' => 'Server Error',
            'error'   => $e->getMessage()
        ], 500);
    }
}


}






