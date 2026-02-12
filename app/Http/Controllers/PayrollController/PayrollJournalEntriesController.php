<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\LoanTypes;
use App\Models\PayrollModels\PayrollAdjustmentType;
use App\Models\PayrollModels\PayrollJournalEntries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Models\EmployeesModel\Employees;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;

use Illuminate\Validation\Rule;

class PayrollJournalEntriesController extends Controller
{


    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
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


                   // Handle mode=2 for PersonalizeDataGrid
                   if ($request->input('mode') == 2) {
                    // Delegate to indexWithFilters for filtered data, but without actual filters
                    $metadataRequest = new Request([
                        'module_id'       => 'organization_payroll_journal_entries',
                        'organization_id' => $org_id,
                        'filters'         => [],
                        'page'            => 1,
                        'limit'           => 9999,
                        'sort' => [
                            'field'     => 'organization_payroll_journal_entry_id',
                            'direction' => 'asc'
                        ]
                    ]);
                    $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_journal_entries');
                    $metaData = json_decode($metadataResponse->getContent(), true);
    
                    if (isset($metaData['success']) && $metaData['success'] === true) {
                        return response()->json([
                            'success' => true,
                            'data' => $metaData['data'] ?? [],
                            'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                        ], 200);
                    } else {
                        // Fallback if metadata engine fails for mode=2
                        $entries = PayrollJournalEntries::with('OrganizationPerson.Person')->where('organization_id', $org_id)->get();
                        return response()->json([
                            'success' => true,
                            'data' => $entries->map(function ($entry) {
                                return [
                                    'organization_payroll_journal_entry_id' => $entry->organization_payroll_journal_entry_id,
                                    'employee_name' => $entry->OrganizationPerson->Person->first_name . ' ' . $entry->OrganizationPerson->Person->middle_name . ' ' . $entry->OrganizationPerson->Person->last_name,
                                    'employee_code' => $entry->OrganizationPerson->person_code ?? '',
                                    'journal_date' => $entry->journal_date ?? '',
                                    'account_name' => $entry->account_name ?? '',
                                    'account_code' => $entry->account_code ?? '',
                                    'reference_type' => $entry->reference_type ?? '',
                                    'reference_id' => $entry->reference_id ?? '',
                                    'entry_date' => $entry->entry_date ?? '',
                                    'debit_amount' => $entry->debit_amount ?? null,
                                    'credit_amount' => $entry->credit_amount ?? null,
                                    'remarks' => $entry->remarks ?? '',
                                ];
                            })->toArray(),
                            'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $entries->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                        ], 200);
                    }
                }

            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $entries = PayrollJournalEntries::with('OrganizationPerson.Person')->where('organization_id', $org_id)->get();

                if ($entries->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll journal entries not found.'
                    ], 404);
                }
                
                $mappedEntries = $entries->map(function ($entry) {
                    $personName = '';
                    if ($entry->OrganizationPerson && $entry->OrganizationPerson->Person) {
                        $person = $entry->OrganizationPerson->Person;
                        $personName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    return [
                        'employee_name' => $personName,
                        'employee_code' => $entry->OrganizationPerson->person_code ?? '',
                        'journal_date' => $entry->journal_date ?? '',
                        'account_name' => $entry->account_name ?? '',
                        'account_code' => $entry->account_code ?? '',
                        'reference_type' => $entry->reference_type ?? '',
                        'reference_id' => $entry->reference_id ?? '',
                        'entry_date' => $entry->entry_date ?? '',
                        'debit_amount' => $entry->debit_amount ?? null,
                        'credit_amount' => $entry->credit_amount ?? null,
                        'remarks' => $entry->remarks ?? '',
                    ];
                });
                return response()->json($mappedEntries);
            }

            $perPage = $request->get('per_page');
$page = (int) $request->get('page', 1);
$search = $request->get('search');

$query = PayrollJournalEntries::with('OrganizationPerson.Person')
    ->where('organization_id', $org_id);

if (!empty($search)) {
    $query->where(function ($q) use ($search) {
        $q->where('reference_type', 'like', '%' . $search . '%')
          ->orWhere('employee_name', 'like', '%' . $search . '%');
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
                'message' => 'Payroll Journal Entries fetched successfully',
                'payroll' => $statusTypes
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
                'organization_payroll_run_id' => 'nullable|integer|exists:organization_payroll_runs,organization_payroll_run_id',
                'journal_date' => 'nullable|date',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'account_name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_journal_entries', 'account_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'account_code' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_journal_entries', 'account_code')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'debit_amount' => 'nullable|numeric',
                'credit_amount' => 'nullable|numeric',
                'reference_type' => 'nullable|in:Component,Advance,Loan,Security,Reimbursement,Adjustment,Adjustment',
                'remarks' => 'nullable|string|max:1000',
                'reference_id' => 'nullable|integer'
            ]);


            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollJournalEntries::create($data);

            return response()->json([
                'message' => 'Payroll journal Entries added successfully.',
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function show(Request $request, $org_id, $type_id)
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
                'organization_payroll_journal_entry_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_journal_entry_id' => 'required|integer|exists:organization_payroll_journal_entries,organization_payroll_journal_entry_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollJournalEntries::with('OrganizationPerson.Person')->find($type_id);
            return response()->json([
                'message' => 'Payroll journal entry found',
                'payroll' => $payroll
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function update(Request $request, $org_id, $type_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_journal_entry_id' => $type_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_journal_entry_id' => 'required|integer|exists:organization_payroll_journal_entries,organization_payroll_journal_entry_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'account_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_journal_entries', 'account_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        })
                        ->ignore($type_id, 'organization_payroll_journal_entry_id'),
                ],

                'account_code' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_journal_entries', 'account_code')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        })
                        ->ignore($type_id, 'organization_payroll_journal_entry_id'),
                ],

                'organization_payroll_run_id' => 'nullable|integer|exists:organization_payroll_runs,organization_payroll_run_id',
                'journal_date' => 'nullable|date',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'debit_amount' => 'nullable|numeric',
                'credit_amount' => 'nullable|numeric',
                'reference_type' => 'nullable|in:Component,Advance,Loan,Security,Reimbursement,Adjustment,Adjustment',
                'remarks' => 'nullable|string|max:1000',
                'reference_id' => 'nullable|integer'


            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollJournalEntries::find($type_id);
            $payroll->update($request->only([
                'organization_entity_id',
                'organization_payroll_run_id',
                'organization_person_id',
                'journal_date',
                'account_code',
                'account_name',
                'debit_amount',
                'credit_amount',
                'reference_type',
                'reference_id',
                'remarks'
            ]));
            return response()->json([
                'message' => 'Payroll journal Entries Updated Successfully.',
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $type_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_journal_entry_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_journal_entry_id' => 'required|integer|exists:organization_payroll_journal_entries,organization_payroll_journal_entry_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollJournalEntries::find($type_id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll journal entries  Deleted Successfully'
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
            // ================= AUTH CHECK =================
            $user = Auth::guard('applicationusers')->user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated. Please log in.'
                ], 401);
            }
    
            $organizationIds = $user->Client->Organization
                ->pluck('organization_id')
                ->toArray();
    
            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated - Invalid organization access'
                ], 401);
            }
    
            // ================= INPUTS =================
            $originalFilters = $request->input('filters', []);
    
            $metadataRequest = new Request([
                'module_id'       => 'organization_payroll_journal_entries',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field')
                        ?? $request->input('sortBy', 'organization_payroll_journal_entry_id'),
                    'direction' => $request->input('sort.direction')
                        ?? $request->input('sortOrder', 'desc')
                ]
            ]);
    
            Log::info('Payroll journal entries filters request', [
                'filters' => $originalFilters,
                'org_id'  => $org_id
            ]);
    
            // ================= METADATA ENGINE =================
            $metadataResponse = $this->metadataController
                ->getFilteredData($metadataRequest, 'organization_payroll_journal_entries');
    
            $metaData = json_decode($metadataResponse->getContent(), true);
    
            if (!isset($metaData['success']) || $metaData['success'] === false) {
                Log::error('Metadata engine failed for payroll journal entries', [
                    'response' => $metaData
                ]);
    
                $entries = PayrollJournalEntries::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
    
                $metaData['pagination'] = [
                    'page'       => $request->input('page', 1),
                    'limit'      => $request->input('pageSize', 10),
                    'total'      => count($entries),
                    'totalPages' => 1,
                    'hasPrev'    => false,
                    'hasNext'    => false
                ];
            } else {
                $entries = $metaData['data'] ?? [];
    
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = [
                        'page'       => $request->input('page', 1),
                        'limit'      => $request->input('pageSize', 10),
                        'total'      => count($entries),
                        'totalPages' => 1,
                        'hasPrev'    => false,
                        'hasNext'    => false
                    ];
                }
            }
    
            if (empty($entries)) {
                return response()->json([
                    'success'    => true,
                    'data'       => [],
                    'pagination' => $metaData['pagination'],
                    'filters'    => $originalFilters
                ], 200);
            }
    
            // ================= LOAD EMPLOYEES (SAME AS SALARY STRUCTURE) =================
            $employeeIds = collect($entries)
                ->pluck('organization_person_id')
                ->filter()
                ->unique()
                ->map(fn ($id) => (int) $id)
                ->toArray();
    
            $employees = [];
    
            if (!empty($employeeIds)) {
                $employees = Employees::whereIn('organization_person_id', $employeeIds)
                    ->with(['OrgPersons.Person'])
                    ->get()
                    ->mapWithKeys(function ($employee) {
                        $employeeName = '';
                        $employeeCode = $employee->employee_code ?? '';
    
                        if ($employee->OrgPersons && $employee->OrgPersons->Person) {
                            $person = $employee->OrgPersons->Person;
                            $employeeName = trim(
                                ($person->first_name ?? '') . ' ' .
                                ($person->middle_name ?? '') . ' ' .
                                ($person->last_name ?? '')
                            );
                        }
    
                        return [
                            (int) $employee->organization_person_id => [
                                'employee_name' => $employeeName,
                                'employee_code' => $employeeCode
                            ]
                        ];
                    })
                    ->toArray();
            }
    
            // ================= FORMAT RESPONSE =================
            $formattedEntries = collect($entries)->map(function ($entry) use ($employees) {
                $entry = is_array($entry) ? $entry : (array) $entry;
    
                $employeeId = isset($entry['organization_person_id'])
                    ? (int) $entry['organization_person_id']
                    : null;
    
                $employeeData = $employeeId && isset($employees[$employeeId])
                    ? $employees[$employeeId]
                    : ['employee_name' => '', 'employee_code' => ''];
    
                return [
                    'organization_payroll_journal_entry_id' =>
                        $entry['organization_payroll_journal_entry_id'] ?? null,
    
                    'journal_date'   => $entry['journal_date'] ?? '',
                    'account_name'   => $entry['account_name'] ?? '',
                    'account_code'   => $entry['account_code'] ?? '',
                    'reference_type' => $entry['reference_type'] ?? '',
                    'reference_id'   => $entry['reference_id'] ?? '',
                    'entry_date'     => $entry['entry_date'] ?? '',
                    'debit_amount'   => $entry['debit_amount'] ?? null,
                    'credit_amount'  => $entry['credit_amount'] ?? null,
                    'remarks'        => $entry['remarks'] ?? '',
    
                    // 👇 SAME STYLE AS EMPLOYEE SALARY STRUCTURE
                    'employee_name'  => $employeeData['employee_name'],
                    'employee_code'  => $employeeData['employee_code'],
                ];
            });
    
            return response()->json([
                'success'    => true,
                'data'       => $formattedEntries,
                'pagination' => $metaData['pagination'],
                'filters'    => $originalFilters
            ], 200);
    
        } catch (\Exception $e) {
            Log::error('Error in Payroll Journal Entries indexWithFilters', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'org_id' => $org_id
            ]);
    
            return response()->json([
                'success' => false,
                'message' => 'Server Error',
                'error'   => $e->getMessage(),
                'data'    => []
            ], 500);
        }
    }
    

}
