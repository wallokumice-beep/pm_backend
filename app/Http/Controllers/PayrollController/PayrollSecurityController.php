<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\EmployeeSalaryStructure;
use App\Models\PayrollModels\PayrollSalaryComponent;
use App\Models\PayrollModels\PayrollSecurity;
use Illuminate\Http\Request;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PayrollSecurityController extends Controller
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
                    'module_id'       => 'organization_payroll_securities',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_security_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_securities');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $structures = PayrollSecurity::with('OrganizationPerson.Person')
                        ->where('organization_id', $org_id)
                        ->get();
                
                    return response()->json([
                        'success' => true,
                        'data' => $structures->map(function ($security) {
                            return [
                                'organization_payroll_security_id' =>
                                    $security->organization_payroll_security_id,
                
                                'employee_name' =>
                                    trim(
                                        ($security->OrganizationPerson->Person->first_name ?? '') . ' ' .
                                        ($security->OrganizationPerson->Person->middle_name ?? '') . ' ' .
                                        ($security->OrganizationPerson->Person->last_name ?? '')
                                    ),
                
                                'employee_code' =>
                                    $security->OrganizationPerson->person_code ?? '',
                
                                'security_amount' => $security->security_amount,
                                'balance_amount' => $security->balance_amount,
                                'recovery_months' => $security->recovery_months,
                                'installment_amount' => $security->installment_amount,
                                'recovery_start_month' => $security->recovery_start_month,
                                'status' => $security->status,
                                'remarks' => $security->remarks ?? '',
                            ];
                        })->toArray(),
                        'pagination' => [
                            'page' => 1,
                            'limit' => 9999,
                            'total' => $structures->count(), // ✅ FIXED
                            'totalPages' => 1,
                            'hasPrev' => false,
                            'hasNext' => false
                        ]
                    ], 200);
                }
                
            }


            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $securities = PayrollSecurity::with('OrganizationPerson.Person')->where('organization_id', $org_id)->get();

                if ($securities->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll securities not found.'
                    ], 404);
                }
                
                $mappedSecurities = $securities->map(function ($security) {
                    $personName = '';
                    if ($security->OrganizationPerson && $security->OrganizationPerson->Person) {
                        $person = $security->OrganizationPerson->Person;
                        $personName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    return [
                        'employee_name' => $personName,
                        'employee_code' => $security->OrganizationPerson->person_code ?? '',
                        'security_amount' => $security->security_amount ?? null,
                        'balance_amount' => $security->balance_amount ?? null,
                        'recovery_months' => $security->recovery_months ?? null,
                        'installment_amount' => $security->installment_amount ?? null,
                        'recovery_start_month' => $security->recovery_start_month ?? null,
                        'status' => $security->status ?? '',
                        'remarks' => $security->remarks ?? '',

                    ];
                });
                return response()->json($mappedSecurities);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');

            $query = PayrollSecurity::with('OrganizationPerson.Person')->where('organization_id', $org_id);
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
                'message' => 'Payroll security  fetched successfully',
                'payroll' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching payroll security' . $e->getMessage());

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
                'status' => 'required|in:Agreed,InRecovery,Completed,Refunded,Forfeited,Cancelled',
                'security_amount' => 'nullable|numeric|min:0',
                'balance_amount' => 'nullable|numeric|min:0',
                'installment_amount' => 'nullable|numeric|min:1',
                'recovery_start_month' => 'nullable|date',
                'recovery_months' => 'nullable|integer|min:1',
                'is_active' => 'boolean',
                'remarks' => 'nullable|string|max:255',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollSecurity::create($data);
            return response()->json([
                'message' => 'Employee payroll security added successfully.',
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
                'organization_payroll_security_id' => 'required|integer|exists:organization_payroll_securities,organization_payroll_security_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $salary = PayrollSecurity::find($security_id);
            $salary->load( 'OrganizationPerson.Person');
            return response()->json([
                'message' => 'Payroll security  found',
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
                'organization_payroll_security_id' => 'required|integer|exists:organization_payroll_securities,organization_payroll_security_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'status' => 'required|in:Agreed,InRecovery,Completed,Refunded,Forfeited,Cancelled',
                'security_amount' => 'nullable|numeric|min:0',
                'balance_amount' => 'nullable|numeric|min:0',
                'installment_amount' => 'nullable|numeric|min:1',
                'recovery_start_month' => 'nullable|date',
                'recovery_months' => 'nullable|integer|min:1',
                'is_active' => 'boolean',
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
                'message' => 'Payroll Security Updated Successfully.',
            ], 201);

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
    
            if (!in_array((int)$org_id, $organizationIds)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid organization access'
                ], 401);
            }
    
            // ================= METADATA =================
            $metadataRequest = new Request([
                'module_id'       => 'organization_payroll_securities',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input(
                        'sort.field',
                        'organization_payroll_security_id'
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
                    'organization_payroll_securities'
                );
    
            $metaData = json_decode($metadataResponse->getContent(), true);
    
            // ================= FETCH SECURITIES =================
            if (!isset($metaData['success']) || $metaData['success'] === false) {
    
                // 🔁 Fallback – direct query
                $securityModels = PayrollSecurity::with([
                        'OrganizationPerson.Person'
                    ])
                    ->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get();
    
                $pagination = [
                    'page'        => $request->input('page', 1),
                    'limit'       => $request->input('pageSize', 10),
                    'total'       => $securityModels->count(),
                    'totalPages'  => 1,
                    'hasPrev'     => false,
                    'hasNext'     => false
                ];
    
            } else {
    
                $securityIds = collect($metaData['data'])
                    ->pluck('organization_payroll_security_id')
                    ->filter()
                    ->values()
                    ->toArray();
    
                $securityModels = PayrollSecurity::with([
                        'OrganizationPerson.Person'
                    ])
                    ->whereIn(
                        'organization_payroll_security_id',
                        $securityIds
                    )
                    ->get();
    
                $pagination = $metaData['pagination'];
            }
    
            // ================= FORMAT RESPONSE =================
            $formattedSecurities = $securityModels->map(function ($security) {
    
                $person = optional(
                    optional($security->OrganizationPerson)->Person
                );
    
                return [
                    'organization_payroll_security_id' =>
                        $security->organization_payroll_security_id,
    
                    // ✅ EMPLOYEE DATA
                    'employee_name' =>
                        trim(
                            ($person->first_name ?? '') . ' ' .
                            ($person->middle_name ?? '') . ' ' .
                            ($person->last_name ?? '')
                        ),
    
                    'employee_code' =>
                        optional($security->OrganizationPerson)->person_code ?? '',
    
                    // ================= SECURITY DATA =================
                    'organization_id' => $security->organization_id,
                    'organization_person_id' => $security->organization_person_id,
    
                    'security_amount' => $security->security_amount,
                    'balance_amount' => $security->balance_amount,
                    'recovery_months' => $security->recovery_months,
                    'installment_amount' => $security->installment_amount,
                    'recovery_start_month' => $security->recovery_start_month,
                    'status' => $security->status,
                    'remarks' => $security->remarks ?? '',
                ];
            });
    
            // ================= RESPONSE =================
            return response()->json([
                'success'    => true,
                'data'       => $formattedSecurities,
                'pagination' => $pagination,
                'filters'    => $request->input('filters', [])
            ], 200);
    
        } catch (\Exception $e) {
    
            \Log::error('Payroll Security Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
    
            return response()->json([
                'success' => false,
                'message' => 'Server Error',
                'error'   => $e->getMessage()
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
                'organization_payroll_security_id' => 'required|integer|exists:organization_payroll_securities,organization_payroll_security_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $security = PayrollSecurity::find($security_id);
            $security->delete();
            return response()->json([
                'message' => 'Payroll security deleted successfully.',
            ], 200);
        }
        catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }   
    
}