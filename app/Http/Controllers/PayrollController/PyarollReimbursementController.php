<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollReimbursement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Models\EmployeesModel\Employees;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;


class PyarollReimbursementController extends Controller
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
                    'module_id'       => 'organization_payroll_reimbursements',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch 
                    'sort' => [
                        'field'     => 'organization_payroll_reimbursement_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_reimbursements');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $reimbursements = PayrollReimbursement::with('PayrollReimbursementType', 'OrganizationPerson.Person')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $reimbursements->map(function ($reimbursement) {
                            return [
                                'organization_payroll_reimbursement_id' => $reimbursement->organization_payroll_reimbursement_id,
                                'employee_name' => trim(
    ($reimbursement->OrganizationPerson?->Person?->first_name ?? '') . ' ' .
    ($reimbursement->OrganizationPerson?->Person?->middle_name ?? '') . ' ' .
    ($reimbursement->OrganizationPerson?->Person?->last_name ?? '')
),

                                'employee_code' => $reimbursement->OrganizationPerson->person_code ?? '',
                                'reimbursement_type' => $reimbursement->PayrollReimbursementType->reimbursement_type_name ?? '',
                                'claim_date' => $reimbursement->claim_date ?? '',
                                'claim_amount' => $reimbursement->claim_amount ?? '',
                                'approved_amount' => $reimbursement->approved_amount ?? '',
                                'status' => $reimbursement->status ?? '',
                                'remarks' => $reimbursement->remarks ?? '',
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $reimbursements->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            // Handle mode=1 for simplified list


            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $reimbursements = PayrollReimbursement::with('PayrollReimbursementType', 'OrganizationPerson.Person')->where('organization_id', $org_id)->get();

                if ($reimbursements->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll reimbursements not found.'
                    ], 404);
                }
                
                $mappedReimbursements = $reimbursements->map(function ($reimbursement) {
                    $personName = '';
                    if ($reimbursement->OrganizationPerson && $reimbursement->OrganizationPerson->Person) {
                        $person = $reimbursement->OrganizationPerson->Person;
                        $personName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    return [
                       'employee_name' => $personName,
                        'employee_code' => $reimbursement->OrganizationPerson->Person->employee_code ?? '',
                        'reimbursement_type' => $reimbursement->PayrollReimbursementType->reimbursement_type_name ?? '',
                        'claim_amount' => $reimbursement->claim_amount ?? null,
                        'approved_amount' => $reimbursement->approved_amount ?? null,
                        'status' => $reimbursement->status ?? '',
                        'remarks' => $reimbursement->remarks ?? '',
                    ];
                });
                return response()->json($mappedReimbursements);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = PayrollReimbursement::with('PayrollReimbursementType', 'OrganizationPerson.Person')->where('organization_id', $org_id);
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('claim_amount', 'like', '%' . $search . '%')
                        ->orWhere('approved_amount', 'like', '%' . $search . '%')
                        ->orWhere('status', 'like', '%' . $search . '%')
                        ->orWhere('remarks', 'like', '%' . $search . '%');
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
                'message' => 'Payroll Reimbursement fetched successfully',
                'payrollSlab' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching payroll reimbursement: ' . $e->getMessage());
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
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'organization_payroll_reimbursement_type_id' => 'required|integer|exists:organization_payroll_reimbursement_types,organization_payroll_reimbursement_type_id',
                'claim_amount' => 'required|numeric|min:0',
                'approved_amount' => 'required|numeric|min:0',
                'claim_date' => 'nullable|date',
                'status' => 'nullable|in:Requested,Approved,Rejected,Paid,Cancelled',
                'remarks' => 'nullable|string|max:255',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollReimbursement::create($data);
            return response()->json([
                'message' => 'Payroll Reimbursement added successfully.',
            ], 201);
        } catch (\Exception $e) {
            \Log::error('Error creating payroll Reimbursement: ' . $e->getMessage());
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
                'organization_payroll_reimbursement_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_reimbursement_id' => 'required|integer|exists:organization_payroll_reimbursements,organization_payroll_reimbursement_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $slab = PayrollReimbursement::find($id);
            $slab->load('PayrollReimbursementType', 'OrganizationPerson.Person');
            return response()->json([
                'message' => 'Payroll slab',
                'payroll' => $slab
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
                'organization_payroll_reimbursement_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_reimbursement_id' => 'required|integer|exists:organization_payroll_reimbursements,organization_payroll_reimbursement_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'organization_payroll_reimbursement_type_id' => 'required|integer|exists:organization_payroll_reimbursement_types,organization_payroll_reimbursement_type_id',
                'claim_amount' => 'required|numeric|min:0',
                'approved_amount' => 'required|numeric|min:0',
                'claim_date' => 'nullable|date',
                'status' => 'nullable|in:Requested,Approved,Rejected,Paid,Cancelled',
                'remarks' => 'nullable|string|max:255',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payrollcycle = PayrollReimbursement::find($id);
            $payrollcycle->update($request->only([
                'organization_entity_id',
                'organization_id',
                'organization_person_id',
                'organization_payroll_reimbursement_type_id',
                'claim_date',
                'claim_amount',
                'approved_amount',
                'status',
                'remarks'
            ]));
            return response()->json([
                'message' => 'Payroll reimbursemnt Updated Successfully.',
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
                'organization_payroll_reimbursement_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_reimbursement_id' => 'required|integer|exists:organization_payroll_reimbursements,organization_payroll_reimbursement_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payrollcycle = PayrollReimbursement::find($id);
            $payrollcycle->delete();
            return response()->json([
                'message' => 'Payroll reimbursement Deleted Successfully'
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
    //             'module_id'       => 'organization_payroll_reimbursements',
    //             'organization_id' => $org_id,
    //             'filters'         => $originalFilters,
    //             'page'            => $request->input('page', 1),
    //             'limit'           => $request->input('pageSize', 10),
    //             'sort' => [
    //                 'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_reimbursement_id'),
    //                 'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
    //             ]
    //         ]);
    
    //         Log::info('Payroll reimbursements filters request', [
    //             'filters' => $request->input('filters', []),
    //             'org_id' => $org_id
    //         ]);
    
    //         $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_reimbursements');
    //         $metaData = json_decode($metadataResponse->getContent(), true);
    
    //         Log::info('Payroll reimbursements metadata response', [
    //             'success' => $metaData['success'] ?? false,
    //             'data_count' => count($metaData['data'] ?? []),
    //             'pagination' => $metaData['pagination'] ?? null
    //         ]);
    
    //         if (!isset($metaData['success']) || $metaData['success'] === false) {
    //             Log::error('Metadata engine failed for payroll reimbursements', ['response' => $metaData, 'request' => $metadataRequest->all()]);
    //             $reimbursements = PayrollReimbursement::with('PayrollReimbursementType', 'OrganizationPerson.Person')->where('organization_id', $org_id)
    //                 ->limit($request->input('pageSize', 10))
    //                 ->get()
    //                 ->toArray();
    //             if (empty($reimbursements)) {
    //                 return response()->json([
    //                     'success' => false,
    //                     'message' => $metaData['message'] ?? 'Failed to fetch payroll reimbursements data',
    //                     'error' => $metaData['error'] ?? 'Unknown error',
    //                     'data' => [],
    //                     'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
    //                 ], 200);
    //             }
    //             $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($reimbursements), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //         } else {
    //             $reimbursements = $metaData['data'] ?? [];
    //             if (!isset($metaData['pagination'])) {
    //                 $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($reimbursements), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //             }
    //         }
    
         
    
    //         if (empty($reimbursements)) {
    //             return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
    //         }
    
    //         $formattedReimbursements = collect($reimbursements)->map(function ($reimbursement) {
    //             $reimbursementArray = is_array($reimbursement) ? $reimbursement : (array) $reimbursement;
                
    //             // Extract employee name
    //             $employeeName = '';
    //             if (isset($reimbursementArray['organization_person']['person'])) {
    //                 $person = $reimbursementArray['organization_person']['person'];
    //                 $employeeName = trim(
    //                     ($person['first_name'] ?? '') . ' ' . 
    //                     ($person['middle_name'] ?? '') . ' ' . 
    //                     ($person['last_name'] ?? '')
    //                 );
    //             }
                
    //             // Extract employee code
    //             $employeeCode = $reimbursementArray['OrganizationPerson']['Person']['employee_code'] ?? '';

    //             // Extract reimbursement type
    //             $reimbursementType = $reimbursementArray['PayrollReimbursementType']['reimbursement_type_name'] ?? '';
                
    //             return [
    //                 'organization_payroll_reimbursement_id' => $reimbursementArray['organization_payroll_reimbursement_id'] ?? '',
    //                 'employee_name' => $employeeName,
    //                 'employee_code' => $employeeCode,
    //                 'reimbursement_type' => $reimbursementType,
    //                 'claim_date' => $reimbursementArray['claim_date'] ?? '',
    //                 'claim_amount' => $reimbursementArray['claim_amount'] ?? '',
    //                 'approved_amount' => $reimbursementArray['approved_amount'] ?? '',
    //                 'status' => $reimbursementArray['status'] ?? '',
    //                 'remarks' => $reimbursementArray['remarks'] ?? '',
    //             ];
    //         });
    
    //         return response()->json([
    //             'success' => true,
    //             'data' => $formattedReimbursements,
    //             'pagination' => $metaData['pagination'],
    //             'filters' => $originalFilters
    //         ], 200);
    //     } catch (\Exception $e) {
              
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

        $originalFilters = $request->input('filters', []);

        // ================= METADATA REQUEST =================
        $metadataRequest = new Request([
            'module_id'       => 'organization_payroll_reimbursements',
            'organization_id' => $org_id,
            'filters'         => $originalFilters,
            'page'            => $request->input('page', 1),
            'limit'           => $request->input('pageSize', 10),
            'sort' => [
                'field'     => $request->input('sort.field')
                    ?? $request->input('sortBy', 'organization_payroll_reimbursement_id'),
                'direction' => $request->input('sort.direction')
                    ?? $request->input('sortOrder', 'desc')
            ]
        ]);

        Log::info('Payroll reimbursements filters request', [
            'filters' => $originalFilters,
            'org_id'  => $org_id
        ]);

        // ================= METADATA ENGINE =================
        $metadataResponse = $this->metadataController
            ->getFilteredData($metadataRequest, 'organization_payroll_reimbursements');

        $metaData = json_decode($metadataResponse->getContent(), true);

        // ================= FALLBACK IF METADATA FAILS =================
        if (!isset($metaData['success']) || $metaData['success'] === false) {

            Log::error('Metadata engine failed for payroll reimbursements', [
                'response' => $metaData
            ]);

            $reimbursements = PayrollReimbursement::where('organization_id', $org_id)
                ->limit($request->input('pageSize', 10))
                ->get()
                ->toArray();

            $pagination = [
                'page'       => $request->input('page', 1),
                'limit'      => $request->input('pageSize', 10),
                'total'      => count($reimbursements),
                'totalPages' => count($reimbursements) > 0 ? 1 : 0,
                'hasPrev'    => false,
                'hasNext'    => false
            ];
        } else {
            $reimbursements = $metaData['data'] ?? [];
            $pagination     = $metaData['pagination'] ?? [];
        }

        // ================= EMPTY RESPONSE =================
        if (empty($reimbursements)) {
            return response()->json([
                'success'    => true,
                'data'       => [],
                'pagination' => $pagination,
                'filters'    => $originalFilters
            ], 200);
        }

        // ================= LOAD EMPLOYEES (STANDARD PATTERN) =================
        $employeeIds = collect($reimbursements)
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
        $formattedReimbursements = collect($reimbursements)->map(function ($reimbursement) use ($employees) {

            $r = is_array($reimbursement) ? $reimbursement : (array) $reimbursement;

            $employeeId = isset($r['organization_person_id'])
                ? (int) $r['organization_person_id']
                : null;

            $employeeData = $employeeId && isset($employees[$employeeId])
                ? $employees[$employeeId]
                : ['employee_name' => '', 'employee_code' => ''];

            return [
                'organization_payroll_reimbursement_id' => $r['organization_payroll_reimbursement_id'] ?? null,

                // ✅ CONSISTENT EMPLOYEE DATA
                'employee_name' => $employeeData['employee_name'],
                'employee_code' => $employeeData['employee_code'],

                'reimbursement_type' => $r['reimbursement_type_name']
                    ?? $r['reimbursement_type']
                    ?? '',

                'claim_date'       => $r['claim_date'] ?? '',
                'claim_amount'     => $r['claim_amount'] ?? '',
                'approved_amount'  => $r['approved_amount'] ?? '',
                'status'           => $r['status'] ?? '',
                'remarks'          => $r['remarks'] ?? '',
            ];
        });

        // ================= FINAL RESPONSE =================
        return response()->json([
            'success'    => true,
            'data'       => $formattedReimbursements,
            'pagination' => $pagination,
            'filters'    => $originalFilters
        ], 200);

    } catch (\Exception $e) {

        Log::error('Error in indexWithFilters for payroll reimbursements', [
            'error'  => $e->getMessage(),
            'trace'  => $e->getTraceAsString(),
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
