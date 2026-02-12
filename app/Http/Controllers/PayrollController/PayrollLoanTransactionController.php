<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollComponent;
use App\Models\PayrollModels\PayrollComponentTypes;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\PayrollModels\PayrollLoan;
use App\Models\PayrollModels\PayrollLoanTranscation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PayrollLoanTransactionController extends Controller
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
                    'module_id'       => 'organization_payroll_loan_transactions',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_loan_transaction_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_loan_transactions');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $transactions = PayrollLoanTranscation::with('Loan.LoanType', 'OrganizationPerson.Person')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $transactions->map(function ($transaction) {
                            return [
                                'organization_payroll_loan_transaction_id' => $transaction->organization_payroll_loan_transaction_id,
                                'employee_name' => $transaction->OrganizationPerson->Person->first_name . ' ' . $transaction->OrganizationPerson->Person->middle_name . ' ' . $transaction->OrganizationPerson->Person->last_name,
                                'employee_code' => $transaction->OrganizationPerson->person_code,
                               'transaction_date' => $transaction->transaction_date,
                               'transaction_type' => $transaction->transaction_type,
                               'amount' => $transaction->amount,
                               'payment_mode' => $transaction->payment_mode,
                               'reference_no' => $transaction->reference_no,
                               'remarks' => $transaction->remarks,
                               'loan_amount' => $transaction->Loan->loan_amount,
                               'balance_amount' => $transaction->Loan->balance_amount,
                               'interest_rate' => $transaction->Loan->interest_rate,
                               'emi_amount' => $transaction->Loan->emi_amount,
                               'total_installments' => $transaction->Loan->total_installments,
                               'installments_remaining' => $transaction->Loan->installments_remaining,
                               'repayment_start_month' => $transaction->Loan->repayment_start_month,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $transactions->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            



            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $transactions = PayrollLoanTranscation::with('Loan.LoanType', 'OrganizationPerson.Person')->where('organization_id', $org_id)->get();

                if ($transactions->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll loan transactions not found.'
                    ], 404);
                }
                
                $mappedTransactions = $transactions->map(function ($transaction) {
                    $personName = '';
                    if ($transaction->OrganizationPerson && $transaction->OrganizationPerson->Person) {
                        $person = $transaction->OrganizationPerson->Person;
                        $personName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    $loanTypeName = '';
                    if ($transaction->Loan && $transaction->Loan->LoanType) {
                        $loanTypeName = $transaction->Loan->LoanType->loan_type_name ?? '';
                    }
                    
                    return [
                        'person_name' => $personName,
                        'person_code' => $transaction->OrganizationPerson->person_code ?? '',
                        'loan_type' => $loanTypeName,
                        'transaction_amount' => $transaction->amount ?? null,
                        'transaction_date' => $transaction->transaction_date ?? '',
                        'transaction_type' => $transaction->transaction_type ?? '',
                        'remarks' => $transaction->remarks ?? '',
                        'loan_amount' => $transaction->Loan->loan_amount ?? null,
                        'balance_amount' => $transaction->Loan->balance_amount ?? null,
                        'interest_rate' => $transaction->Loan->interest_rate ?? null,
                        'emi_amount' => $transaction->Loan->emi_amount ?? null,
                        'total_installments' => $transaction->Loan->total_installments ?? null,
                        'installments_remaining' => $transaction->Loan->installments_remaining ?? null,
                        'repayment_start_month' => $transaction->Loan->repayment_start_month ?? null,
                    ];
                });
                return response()->json($mappedTransactions);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = PayrollLoanTranscation::with('Loan', 'OrganizationPerson.Person')->where('organization_id', $org_id);

            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('OrganizationPerson.Person.first_name', 'like', '%' . $search . '%')
                        ->orWhere('OrganizationPerson.Person.middle_name', 'like', '%' . $search . '%')
                        ->orWhere('OrganizationPerson.Person.last_name', 'like', '%' . $search . '%')
                        ->orWhere('employee_code', 'like', '%' . $search . '%')
                        ->orWhere('Loan.LoanType.loan_type_name', 'like', '%' . $search . '%')
                        ->orWhere('Loan.loan_amount', 'like', '%' . $search . '%')
                        ->orWhere('Loan.balance_amount', 'like', '%' . $search . '%')
                        ->orWhere('Loan.interest_rate', 'like', '%' . $search . '%')
                        ->orWhere('Loan.emi_amount', 'like', '%' . $search . '%')
                        ->orWhere('Loan.total_installments', 'like', '%' . $search . '%')
                        ->orWhere('Loan.installments_remaining', 'like', '%' . $search . '%')
                        ->orWhere('Loan.repayment_start_month', 'like', '%' . $search . '%');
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
                'message' => 'Payroll Loan transactions fetched successfully',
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
                'employee_id' => 'nullable|integer|exists:employees,employee_id',
                'organization_payroll_loan_id' => 'nullable|integer|exists:organization_payroll_loans,organization_payroll_loan_id',
                'transaction_type' => 'nullable|in:Disbursement,Installment,Prepayment.Refund,Waiver',
                'payment_mode' => 'nullable|in:Cash,Cheque,Bank Transfer.SalaryDeduction,Other',
                'amount' => 'nullable|numeric',
                'transaction_date' => 'required|date',
                'reference_no' => 'nullable|string',
                'remarks' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollLoanTranscation::create($data);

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
                'organization_payroll_loan_transaction_id' => $loan_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_loan_transaction_id' => 'required|integer|exists:organization_payroll_loan_transactions,organization_payroll_loan_transaction_id',

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollLoanTranscation::find($loan_id);
            $payroll->load('Loan', 'OrganizationPerson.Person');
            return response()->json([
                'message' => 'Payroll loan transaction found',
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
                'organization_payroll_loan_transaction_id' => $loan_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_loan_transaction_id' => 'required|integer|exists:organization_payroll_loan_transactions,organization_payroll_loan_transaction_id',

                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'employee_id' => 'nullable|integer|exists:employees,employee_id',
                'organization_payroll_loan_id' => 'nullable|integer|exists:organization_payroll_loans,organization_payroll_loan_id',
                'transaction_type' => 'nullable|in:Disbursement,Installment,Prepayment.Refund,Waiver',
                'payment_mode' => 'nullable|in:Cash,Cheque,Bank Transfer.SalaryDeduction,Other',
                'amount' => 'nullable|numeric',
                'transaction_date' => 'required|date',
                'reference_no' => 'nullable|string',
                'remarks' => 'nullable|string',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollLoanTranscation::find($loan_id);
            $payroll->update($request->only([
                'employee_id',
                'organization_entity_id',
                'organization_id',
                'organization_payroll_loan_id',
                'transaction_date',
                'transaction_type',
                'amount',
                'payment_mode',
                'reference_no',
                'remarks',
            ]));
            return response()->json([
                'message' => 'Payroll loan transaction Updated Successfully.',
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
                'organization_payroll_loan_transaction_id' => $load_id
            ]);
            $validator = Validator::make($request->all(), [
               'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_loan_transaction_id' => 'required|integer|exists:organization_payroll_loan_transactions,organization_payroll_loan_transaction_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollLoanTranscation::find($load_id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll loan transaction Deleted Successfully'
            ], 200);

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
                'module_id'       => 'organization_payroll_loan_transactions',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input(
                        'sort.field',
                        'organization_payroll_loan_transaction_id'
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
                    'organization_payroll_loan_transactions'
                );
    
            $metaData = json_decode($metadataResponse->getContent(), true);
    
            // ================= FETCH TRANSACTIONS =================
            if (!isset($metaData['success']) || $metaData['success'] === false) {
    
                // 🔁 FALLBACK – DIRECT QUERY
                $transactionModels = PayrollLoanTranscation::with([
                        'Loan.LoanType',
                        'OrganizationPerson.Person'
                    ])
                    ->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get();
    
                $pagination = [
                    'page' => $request->input('page', 1),
                    'limit' => $request->input('pageSize', 10),
                    'total' => $transactionModels->count(),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ];
    
            } else {
    
                // ✅ METADATA SUCCESS → FETCH BY IDS
                $transactionIds = collect($metaData['data'])
                    ->pluck('organization_payroll_loan_transaction_id')
                    ->filter()
                    ->values()
                    ->toArray();
    
                $transactionModels = PayrollLoanTranscation::with([
                        'Loan.LoanType',
                        'OrganizationPerson.Person'
                    ])
                    ->whereIn(
                        'organization_payroll_loan_transaction_id',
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
                    'organization_payroll_loan_transaction_id' =>
                        $transaction->organization_payroll_loan_transaction_id,
    
                    // ✅ EMPLOYEE DATA (CONSISTENT WITH LOANS)
                    'employee_name' => trim(
                        ($person->first_name ?? '') . ' ' .
                        ($person->middle_name ?? '') . ' ' .
                        ($person->last_name ?? '')
                    ),
    
                    'employee_code' =>
                        $transaction->OrganizationPerson->person_code ?? '',
    
                    // ================= LOAN / TRANSACTION DATA =================
                    'loan_type_name' =>
                        $transaction->Loan->LoanType->loan_type_name ?? '',
    
                    'amount' => $transaction->amount,
                    'payment_mode' => $transaction->payment_mode,
                    'reference_no' => $transaction->reference_no,
                    'remarks' => $transaction->remarks,
                    'loan_amount' => $transaction->Loan->loan_amount,
                    'balance_amount' => $transaction->Loan->balance_amount,
                    'interest_rate' => $transaction->Loan->interest_rate,
                    'emi_amount' => $transaction->Loan->emi_amount,
                    'total_installments' => $transaction->Loan->total_installments,
                    'installments_remaining' => $transaction->Loan->installments_remaining,
                    'repayment_start_month' => $transaction->Loan->repayment_start_month,
    
                ];
            });
    
            // ================= RESPONSE =================
            return response()->json([
                'success' => true,
                'data' => $formattedTransactions,
                'pagination' => $pagination,
                'filters' => $request->input('filters', [])
            ], 200);
    
        } catch (\Exception $e) {
    
            Log::error('Payroll Loan Transaction Error', [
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
    
    


}
