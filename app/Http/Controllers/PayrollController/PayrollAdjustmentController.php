<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\LoanTypes;
use App\Models\PayrollModels\PayrollAdjustment;
use App\Models\PayrollModels\PayrollAdvances;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Models\EmployeesModel\Employees;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PayrollAdjustmentController extends Controller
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



            if ($request->input('mode') == 2) {
                // Delegate to indexWithFilters for filtered data, but without actual filters
                $metadataRequest = new Request([
                    'module_id'       => 'organization_payroll_adjustments',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_adjustment_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_adjustments');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $components = PayrollAdjustment::with('OrganizationPerson.Person')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $components->map(function ($adjustment) {
                            return [
                                'organization_payroll_adjustment_id' => $adjustment->organization_payroll_adjustment_id,
                                'employee_name' => $adjustment->OrganizationPerson->Person->first_name . ' ' . $adjustment->OrganizationPerson->Person->middle_name . ' ' . $adjustment->OrganizationPerson->Person->last_name,
                                'employee_code' => $adjustment->OrganizationPerson->person_code ?? '',
                                'adjustment_amount' => $adjustment->adjustment_amount ?? null,
                                'adjustment_date' => $adjustment->adjustment_date ?? '',
                                'adjustment_effect' => $adjustment->adjustment_effect ?? '',
                                'status' => $adjustment->status ?? '',
                                'reason' => $adjustment->reason ?? '',
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $components->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }


            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $adjustments = PayrollAdjustment::with('OrganizationPerson.Person')->where('organization_id', $org_id)->get();

                if ($adjustments->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll adjustments not found.'
                    ], 404);
                }
                
                $mappedAdjustments = $adjustments->map(function ($adjustment) {
                    $personName = '';
                    if ($adjustment->OrganizationPerson && $adjustment->OrganizationPerson->Person) {
                        $person = $adjustment->OrganizationPerson->Person;
                        $personName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    return [
                        'employee_name' => $personName,
                        'employee_code' => $adjustment->OrganizationPerson->person_code ?? '',
                        'adjustment_amount' => $adjustment->adjustment_amount ?? null,
                        'adjustment_date' => $adjustment->adjustment_date ?? '',
                        'adjustment_effect' => $adjustment->adjustment_effect ?? '',
                        'status' => $adjustment->status ?? '',
                        'reason' => $adjustment->reason ?? '',
                    ];
                });
                return response()->json($mappedAdjustments);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = PayrollAdjustment::with('OrganizationPerson.Person')->where('organization_id', $org_id);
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
            // Return success response
            return response()->json([
                'message' => 'Payroll Adjustment fetched successfully',
                'payroll_adjustments' => $statusTypes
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
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'adjustment_date' => 'nullable|date',
                'adjustment_amount' => 'nullable|numeric',
                'adjustment_effect' => 'nullable|in:Addition,Deduction',
                'status' => 'nullable|in:Pending,Approved,Rejected',
                'reason' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollAdjustment::create($data);

            return response()->json([
                'message' => 'Payroll Adjsutment added successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating payroll loan types : ' . $e->getMessage());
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
                'organization_payroll_adjustment_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_adjustment_id' => 'required|integer|exists:organization_payroll_adjustments,organization_payroll_adjustment_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollAdjustment::with('OrganizationPerson.Person')->find($type_id);
            return response()->json([
                'message' => 'Payroll adjsutment type found',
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
                'organization_payroll_adjustment_id' => $type_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_adjustment_id' => 'required|integer|exists:organization_payroll_adjustments,organization_payroll_adjustment_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'adjustment_date' => 'nullable|date',
                'adjustment_amount' => 'nullable|numeric',
                'adjustment_effect' => 'nullable|in:Addition,Deduction',
                'status' => 'nullable|in:Pending,Approved,Rejected',
                'reason' => 'nullable|string|max:1000',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollAdjustment::find($type_id);
            $payroll->update($request->only([
                'organization_entity_id',
                'organization_person_id',
                'adjustment_date',
                'adjustment_amount',
                'adjustment_effect',
                'status',
                'reason',
            ]));
            return response()->json([
                'message' => 'Payroll Adjustment Updated Successfully.',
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
                'organization_payroll_adjustment_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_adjustment_id' => 'required|integer|exists:organization_payroll_adjustments,organization_payroll_adjustment_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollAdjustment::find($type_id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll adjustment  Deleted Successfully'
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
    //             'module_id'       => 'organization_payroll_adjustments',
    //             'organization_id' => $org_id,
    //             'filters'         => $originalFilters,
    //             'page'            => $request->input('page', 1),
    //             'limit'           => $request->input('pageSize', 10),
    //             'sort' => [
    //                 'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_adjustment_id'),
    //                 'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
    //             ]
    //         ]);
    //         $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_adjustments');
    //         $metaData = json_decode($metadataResponse->getContent(), true);


    //         if (!isset($metaData['success']) || $metaData['success'] === false) {
    //             $adjustments = PayrollAdjustment::with('OrganizationPerson.Person')->where('organization_id', $org_id)
    //                 ->limit($request->input('pageSize', 10))
    //                 ->get()
    //                 ->toArray();
    //             if (empty($adjustments)) {
    //                 return response()->json([
    //                     'success' => false,
    //                     'message' => $metaData['message'] ?? 'Failed to fetch payroll adjustments data',
    //                     'error' => $metaData['error'] ?? 'Unknown error',
    //                     'data' => [],
    //                     'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
    //                 ], 200);
    //             }
    //             $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($adjustments), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //         } else {
    //             $adjustments = $metaData['data'] ?? [];
    //             if (!isset($metaData['pagination'])) {
    //                 $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($adjustments), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //             }
    //         }

    //         if (empty($adjustments)) {
    //             return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
    //         }

    //         $formattedAdjustments = collect($adjustments)->map(function ($adjustment) {
    //             $adjustmentArray = is_array($adjustment) ? $adjustment : (array) $adjustment;
    //             return [
    //                 'organization_payroll_adjustment_id' => $adjustment['organization_payroll_adjustment_id'] ?? null,
    //                 'employee_name' => $adjustment['employee_name'] ?? '',
    //                 'employee_code' => $adjustment['employee_code'] ?? '',
    //                 'adjustment_amount' => $adjustment['adjustment_amount'] ?? null,
    //                 'adjustment_date' => $adjustment['adjustment_date'] ?? '',
    //                 'adjustment_effect' => $adjustment['adjustment_effect'] ?? '',
    //                 'status' => $adjustment['status'] ?? '',
    //                 'reason' => $adjustment['reason'] ?? '',
    //             ];
    //         });

    //         return response()->json([
    //             'success' => true,
    //             'data' => $formattedAdjustments,
    //             'pagination' => $metaData['pagination'],
    //             'filters' => $originalFilters
    //         ], 200);
    //     } catch (\Exception $e) {
    //         Log::error('Error in indexWithFilters for payroll adjustments', [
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
            'module_id'       => 'organization_payroll_adjustments',
            'organization_id' => $org_id,
            'filters'         => $originalFilters,
            'page'            => $request->input('page', 1),
            'limit'           => $request->input('pageSize', 10),
            'sort' => [
                'field'     => $request->input('sort.field')
                    ?? $request->input('sortBy', 'organization_payroll_adjustment_id'),
                'direction' => $request->input('sort.direction')
                    ?? $request->input('sortOrder', 'desc'),
            ]
        ]);

        $metadataResponse = $this->metadataController
            ->getFilteredData($metadataRequest, 'organization_payroll_adjustments');

        $metaData = json_decode($metadataResponse->getContent(), true);

        // ================= DATA FETCH =================
        if (!isset($metaData['success']) || $metaData['success'] === false) {

            $adjustments = PayrollAdjustment::where('organization_id', $org_id)
                ->limit($request->input('pageSize', 10))
                ->get()
                ->toArray();

            if (empty($adjustments)) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'pagination' => [
                        'page' => $request->input('page', 1),
                        'limit' => $request->input('pageSize', 10),
                        'total' => 0,
                        'totalPages' => 0,
                        'hasPrev' => false,
                        'hasNext' => false
                    ],
                    'filters' => $originalFilters
                ], 200);
            }

            $metaData['pagination'] = [
                'page' => $request->input('page', 1),
                'limit' => $request->input('pageSize', 10),
                'total' => count($adjustments),
                'totalPages' => 1,
                'hasPrev' => false,
                'hasNext' => false
            ];
        } else {
            $adjustments = $metaData['data'] ?? [];

            if (!isset($metaData['pagination'])) {
                $metaData['pagination'] = [
                    'page' => $request->input('page', 1),
                    'limit' => $request->input('pageSize', 10),
                    'total' => count($adjustments),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ];
            }
        }

        if (empty($adjustments)) {
            return response()->json([
                'success' => true,
                'data' => [],
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters
            ], 200);
        }

        // ================= LOAD EMPLOYEES =================
        $employeeIds = collect($adjustments)
            ->pluck('organization_person_id')
            ->filter()
            ->unique()
            ->toArray();

        $employees = [];

        if (!empty($employeeIds)) {
            $employees = Employees::whereIn('organization_person_id', $employeeIds)
                ->with(['OrgPersons.Person'])
                ->get()
                ->mapWithKeys(function ($employee) {

                    $employeeName = '';
                    $employeeCode = $employee->employee_code ?? '';
                    $personId = (int) $employee->organization_person_id;

                    if ($employee->OrgPersons && $employee->OrgPersons->Person) {
                        $person = $employee->OrgPersons->Person;
                        $employeeName = trim(
                            ($person->first_name ?? '') . ' ' .
                            ($person->middle_name ?? '') . ' ' .
                            ($person->last_name ?? '')
                        );
                    }

                    return [
                        $personId => [
                            'employee_name' => $employeeName,
                            'employee_code' => $employeeCode
                        ]
                    ];
                })
                ->toArray();
        }

        // ================= FORMAT RESPONSE =================
        $formattedAdjustments = collect($adjustments)->map(function ($adjustment) use ($employees) {

            $adjustmentArray = is_array($adjustment)
                ? $adjustment
                : (array) $adjustment;

            $employeeId = isset($adjustmentArray['organization_person_id'])
                ? (int) $adjustmentArray['organization_person_id']
                : null;

            $employeeData = $employees[$employeeId] ?? null;

            return [
                'organization_payroll_adjustment_id' =>
                    $adjustmentArray['organization_payroll_adjustment_id'] ?? null,

                'organization_person_id' => $employeeId,

                'employee_name' => $employeeData['employee_name'] ?? '',
                'employee_code' => $employeeData['employee_code'] ?? '',

                'adjustment_amount' =>
                    $adjustmentArray['adjustment_amount'] ?? null,

                'adjustment_date' =>
                    $adjustmentArray['adjustment_date'] ?? '',

                'adjustment_effect' =>
                    $adjustmentArray['adjustment_effect'] ?? '',

                'status' =>
                    $adjustmentArray['status'] ?? '',

                'reason' =>
                    $adjustmentArray['reason'] ?? '',
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $formattedAdjustments,
            'pagination' => $metaData['pagination'],
            'filters' => $originalFilters
        ], 200);

    } catch (\Exception $e) {
        Log::error('Error in indexWithFilters for payroll adjustments', [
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
