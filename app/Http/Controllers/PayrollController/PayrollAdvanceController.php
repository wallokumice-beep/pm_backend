<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollAdvances;
use Illuminate\Http\Request;
use App\Models\EmployeesModel\Employees;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PayrollAdvanceController extends Controller
{


    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
    }


//     public function indexWithFilters(Request $request, $org_id)
// {
//     try {
//         // ================= AUTH CHECK =================
//         $user = Auth::guard('applicationusers')->user();
//         if (!$user) {
//             return response()->json([
//                 'success' => false,
//                 'message' => 'Unauthenticated. Please log in.'
//             ], 401);
//         }

//         $organizationIds = $user->Client->Organization
//             ->pluck('organization_id')
//             ->toArray();

//         if (!in_array((int) $org_id, $organizationIds)) {
//             return response()->json([
//                 'success' => false,
//                 'message' => 'Unauthenticated - Invalid organization access'
//             ], 401);
//         }

//         // ================= DEFAULT VARIABLES =================
//         $advances = [];
//         $pagination = [
//             'page' => $request->input('page', 1),
//             'limit' => $request->input('pageSize', 10),
//             'total' => 0,
//             'totalPages' => 0,
//             'hasPrev' => false,
//             'hasNext' => false
//         ];

//         // ================= METADATA REQUEST =================
//         $metadataRequest = new Request([
//             'module_id'       => 'organization_payroll_advances',
//             'organization_id' => $org_id,
//             'filters'         => $request->input('filters', []),
//             'page'            => $request->input('page', 1),
//             'limit'           => $request->input('pageSize', 10),
//             'sort' => [
//                 'field'     => $request->input('sort.field')
//                     ?? $request->input('sortBy', 'organization_payroll_advance_id'),
//                 'direction' => $request->input('sort.direction')
//                     ?? $request->input('sortOrder', 'desc')
//             ]
//         ]);

//         Log::info('Payroll advance filters request', [
//             'org_id' => $org_id,
//             'filters' => $request->input('filters', [])
//         ]);

//         // ================= METADATA ENGINE =================
//         $metadataResponse = $this->metadataController
//             ->getFilteredData($metadataRequest, 'organization_payroll_advances');

//         $metaData = json_decode($metadataResponse->getContent(), true);

//         // ================= FALLBACK IF METADATA FAILS =================
//         if (!isset($metaData['success']) || $metaData['success'] === false) {

//             Log::error('Metadata engine failed for payroll advances', [
//                 'response' => $metaData
//             ]);

//             $advances = PayrollAdvances::with('OrganizationPerson.Person')
//                 ->where('organization_id', $org_id)
//                 ->limit($request->input('pageSize', 10))
//                 ->get()
//                 ->toArray();

//             $pagination['total'] = count($advances);
//             $pagination['totalPages'] = $pagination['total'] > 0 ? 1 : 0;

//         } else {
//             // ================= METADATA SUCCESS =================
//             $advances = $metaData['data'] ?? [];
//             $pagination = $metaData['pagination'] ?? $pagination;
//         }

//         Log::info('Payroll advances before formatting', [
//             'total_advances' => count($advances),
//             'org_id' => $org_id
//         ]);

//         // ================= EMPTY RESPONSE =================
//         if (empty($advances)) {
//             return response()->json([
//                 'success' => true,
//                 'data' => [],
//                 'pagination' => $pagination,
//                 'filters' => $request->input('filters', [])
//             ], 200);
//         }

//         // ================= FORMAT DATA =================
//         $formattedAdvances = collect($advances)->map(function ($advance) {
//             $a = is_array($advance) ? $advance : (array) $advance;

//             return [
//                 'organization_payroll_advance_id' => $a['organization_payroll_advance_id'] ?? null,
//                 'organization_id' => $a['organization_id'] ?? null,
//                 'organization_person_id' => $a['organization_person_id'] ?? null,

//                 'employee_name' =>
//             ($a['organization_person.person.first_name'] ?? '') . ' ' .
//             ($a['organization_person.person.middle_name'] ?? '') . ' ' .
//             ($a['organization_person.person.last_name'] ?? ''),

//                'employee_code' =>
//             $a['organization_person.person_code']
//             ?? $a['organization_person.person_code']
//             ?? '',

//                 'organization_entity_id' => $a['organization_entity_id'] ?? null,
//                 'advance_date' => $a['advance_date'] ?? '',
//                 'advance_amount' => $a['advance_amount'] ?? '',
//                 'balance_amount' => $a['balance_amount'] ?? '',
//                 'recovery_months' => $a['recovery_months'] ?? '',
//                 'installment_amount' => $a['installment_amount'] ?? '',
//                 'recovery_start_month' => $a['recovery_start_month'] ?? '',
//                 'status' => $a['status'] ?? '',
//                 'remarks' => $a['remarks'] ?? '',
//             ];
//         });

//         Log::info('Payroll advances after formatting', [
//             'total_formatted' => $formattedAdvances->count(),
//             'pagination' => $pagination
//         ]);

//         // ================= FINAL RESPONSE =================
//         return response()->json([
//             'success' => true,
//             'data' => $formattedAdvances,
//             'pagination' => $pagination,
//             'filters' => $request->input('filters', [])
//         ], 200);

//     } catch (\Exception $e) {

//         Log::error('Error in indexWithFilters for payroll advances', [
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

        // ================= DEFAULT VARIABLES =================
        $advances = [];
        $pagination = [
            'page'       => $request->input('page', 1),
            'limit'      => $request->input('pageSize', 10),
            'total'      => 0,
            'totalPages' => 0,
            'hasPrev'    => false,
            'hasNext'    => false
        ];

        // ================= METADATA REQUEST =================
        $metadataRequest = new Request([
            'module_id'       => 'organization_payroll_advances',
            'organization_id' => $org_id,
            'filters'         => $request->input('filters', []),
            'page'            => $request->input('page', 1),
            'limit'           => $request->input('pageSize', 10),
            'sort' => [
                'field'     => $request->input('sort.field')
                    ?? $request->input('sortBy', 'organization_payroll_advance_id'),
                'direction' => $request->input('sort.direction')
                    ?? $request->input('sortOrder', 'desc')
            ]
        ]);

        Log::info('Payroll advance filters request', [
            'org_id'  => $org_id,
            'filters'=> $request->input('filters', [])
        ]);

        // ================= METADATA ENGINE =================
        $metadataResponse = $this->metadataController
            ->getFilteredData($metadataRequest, 'organization_payroll_advances');

        $metaData = json_decode($metadataResponse->getContent(), true);

        // ================= FALLBACK IF METADATA FAILS =================
        if (!isset($metaData['success']) || $metaData['success'] === false) {

            Log::error('Metadata engine failed for payroll advances', [
                'response' => $metaData
            ]);

            $advances = PayrollAdvances::where('organization_id', $org_id)
                ->limit($request->input('pageSize', 10))
                ->get()
                ->toArray();

            $pagination['total']      = count($advances);
            $pagination['totalPages'] = $pagination['total'] > 0 ? 1 : 0;

        } else {
            $advances   = $metaData['data'] ?? [];
            $pagination = $metaData['pagination'] ?? $pagination;
        }

        // ================= EMPTY RESPONSE =================
        if (empty($advances)) {
            return response()->json([
                'success'    => true,
                'data'       => [],
                'pagination' => $pagination,
                'filters'    => $request->input('filters', [])
            ], 200);
        }

        // ================= LOAD EMPLOYEES (STANDARD PATTERN) =================
        $employeeIds = collect($advances)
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
        $formattedAdvances = collect($advances)->map(function ($advance) use ($employees) {

            $a = is_array($advance) ? $advance : (array) $advance;

            $employeeId = isset($a['organization_person_id'])
                ? (int) $a['organization_person_id']
                : null;

            $employeeData = $employeeId && isset($employees[$employeeId])
                ? $employees[$employeeId]
                : ['employee_name' => '', 'employee_code' => ''];

            return [
                'organization_payroll_advance_id' => $a['organization_payroll_advance_id'] ?? null,
                'organization_id'                 => $a['organization_id'] ?? null,
                'organization_person_id'          => $employeeId,

                // ✅ SAME STYLE AS OTHER MODULES
                'employee_name' => $employeeData['employee_name'],
                'employee_code' => $employeeData['employee_code'],

                'organization_entity_id' => $a['organization_entity_id'] ?? null,
                'advance_date'           => $a['advance_date'] ?? '',
                'advance_amount'         => $a['advance_amount'] ?? '',
                'balance_amount'         => $a['balance_amount'] ?? '',
                'recovery_months'        => $a['recovery_months'] ?? '',
                'installment_amount'     => $a['installment_amount'] ?? '',
                'recovery_start_month'   => $a['recovery_start_month'] ?? '',
                'status'                 => $a['status'] ?? '',
                'remarks'                => $a['remarks'] ?? '',
            ];
        });

        // ================= FINAL RESPONSE =================
        return response()->json([
            'success'    => true,
            'data'       => $formattedAdvances,
            'pagination' => $pagination,
            'filters'    => $request->input('filters', [])
        ], 200);

    } catch (\Exception $e) {

        Log::error('Error in indexWithFilters for payroll advances', [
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

            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $advances = PayrollAdvances::with('OrganizationPerson.Person')->where('organization_id', $org_id)->get();

                if ($advances->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll advances not found.'
                    ], 404);
                }
                
                $mappedAdvances = $advances->map(function ($advance) {
                    $personName = '';
                    if ($advance->OrganizationPerson && $advance->OrganizationPerson->Person) {
                        $person = $advance->OrganizationPerson->Person;
                        $personName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    return [
                        'employee_name' => $personName,
                        'employee_code' => $advance->OrganizationPerson->person_code ?? '',
                        'advance_amount' => $advance->advance_amount ?? null,
                        'advance_date' => $advance->advance_date ?? '',
                        'balance_amount' => $advance->balance_amount ?? null,
                        'recovery_months' => $advance->recovery_months ?? null,
                        'installment_amount' => $advance->installment_amount ?? null,
                        'recovery_start_month' => $advance->recovery_start_month ?? null,
                        'status' => $advance->status ?? null,
                        'remarks' => $advance->remarks ?? '',
                    ];
                });
                return response()->json($mappedAdvances);
            }


            if ($request->input('mode') == 2) {
                return $this->indexWithFilters($request, $org_id);
            }


            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = PayrollAdvances::with('OrganizationPerson.Person')->where('organization_id', $org_id);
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
                'message' => 'Payroll Advances fetched successfully',
                'payrollAdvances' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching a payroll advances: ' . $e->getMessage());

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
                'advance_date' => 'required|date',
                'status' => 'nullable|in:Requested,Approved,Rejected,Disbursed,InRecovery',
                'advance_amount' => 'nullable|numeric',
                'balance_amount' => 'nullable|numeric',
                'recovery_months' => 'nullable|integer',
                'installment_amount' => 'nullable|numeric',
                'recovery_start_month' => 'nullable|date',
                'remarks' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollAdvances::create($data);

            return response()->json([
                'message' => 'Payroll Advances added successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating payroll component : ' . $e->getMessage());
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
                'organization_payroll_advance_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_advance_id' => 'required|integer|exists:organization_payroll_advances,organization_payroll_advance_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollAdvances::find($type_id);
            $payroll->load('OrganizationPerson.Person');
            return response()->json([
                'message' => 'Payroll Advance found',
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
                'organization_payroll_advance_id' => $type_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_advance_id' => 'required|integer|exists:organization_payroll_advances,organization_payroll_advance_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'advance_date' => 'required|date',
                'status' => 'nullable|in:Requested,Approved,Rejected,Disbursed,InRecovery',
                'advance_amount' => 'nullable|numeric',
                'balance_amount' => 'nullable|numeric',
                'recovery_months' => 'nullable|integer',
                'installment_amount' => 'nullable|numeric',
                'recovery_start_month' => 'nullable|date',
                'remarks' => 'nullable|string|max:1000',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollAdvances::find($type_id);
            $payroll->update($request->only([
                'organization_entity_id',
                'organization_id',
                'advance_date',
                'advance_amount',
                'balance_amount',
                'recovery_months',
                'installment_amount',
                'recovery_start_month',
                'status',
                'remarks',
                'organization_person_id'
            ]));
            return response()->json([
                'message' => 'Payroll Advance Updated Successfully.',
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
                'organization_payroll_advance_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_advance_id' => 'required|integer|exists:organization_payroll_advances,organization_payroll_advance_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollAdvances::find($type_id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll Advance Deleted Successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }



}
