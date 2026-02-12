<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollComponent;
use App\Models\PayrollModels\PayrollComponentTypes;
use App\Models\PayrollModels\PayrollLoan;
use App\Models\PayrollModels\PayrollRunEmployee;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\PayrollModels\PayrollRunEmployeeComponent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PayrollRunEmployeeComponentController extends Controller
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
                    'module_id'       => 'organization_payroll_run_employee_components',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_run_employee_component_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_run_employee_components');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $components = PayrollRunEmployeeComponent::with('PayrollRun', 'PayrollComponent')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $components->map(function ($component) {
                            return [
                                'organization_payroll_run_employee_component_id' => $component->organization_payroll_run_employee_component_id,
                                'organization_payroll_run_employee_id' => $component->organization_payroll_run_employee_id,
                                'organization_payroll_component_id' => $component->organization_payroll_component_id,
                                'component_type' => $component->component_type,
                                'amount' => $component->amount,
                                'remarks' => $component->remarks,
                            ];
                        })->toArray(),
                            'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $components->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $components = PayrollRunEmployeeComponent::with('PayrollRun', 'PayrollComponent')->where('organization_id', $org_id)->get();

                if ($components->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll run employee components not found.'
                    ], 404);
                }
                
                $mappedComponents = $components->map(function ($component) {
                    return [
                        'payroll_run' => $component->PayrollRun->period_start_date ?? '',
                        'component_name' => $component->PayrollComponent->payroll_component_name ?? '',
                        'component_type' => $component->component_type ?? '',
                        'amount' => $component->amount ?? null,
                        'remarks' => $component->remarks ?? '',
                    ];
                });
                return response()->json($mappedComponents);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');

            $query = PayrollRunEmployeeComponent::with('PayrollRun', 'PayrollComponent')->where('organization_id', $org_id);

            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('payroll_component_name', 'like', '%' . $search . '%')
                        ->orWhere('component_type', 'like', '%' . $search . '%')
                        ->orWhere('amount', 'like', '%' . $search . '%')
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

            // Return success response
            return response()->json([
                'message' => 'Payroll Run Employee Components fetched successfully',
                'data' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching payroll run employee components: ' . $e->getMessage());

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
                'organization_payroll_run_employee_id' => 'nullable|integer|exists:organization_payroll_run_employees,organization_payroll_run_employee_id',
                'organization_payroll_component_id' => 'nullable|integer|exists:organization_payroll_components,organization_payroll_component_id',
                'component_type' => 'nullable|in:Earning,Deduction,Rejected,EmployerContribution,InRepayment',
                'amount' => 'nullable|numeric',
                'remarks' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollRunEmployeeComponent::create($data);
            return response()->json([
                'message' => 'Payroll Run Employee Component added successfully.',
            ], 201);
        } catch (\Exception $e) {
            \Log::error('Error creating payroll run employee component : ' . $e->getMessage());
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
                'organization_payroll_run_employee_component_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_run_employee_component_id' => 'required|integer|exists:organization_payroll_run_employee_components,organization_payroll_run_employee_component_id',

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollRunEmployeeComponent::find($id);
            $payroll->load('PayrollRun', 'PayrollComponent');
            return response()->json([
                'message' => 'Payroll run employee component found',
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
                'organization_payroll_run_employee_component_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_run_employee_component_id' => 'required|integer|exists:organization_payroll_run_employee_components,organization_payroll_run_employee_component_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_payroll_run_employee_id' => 'nullable|integer|exists:organization_payroll_run_employees,organization_payroll_run_employee_id',
                'organization_payroll_component_id' => 'nullable|integer|exists:organization_payroll_components,organization_payroll_component_id',
                'component_type' => 'nullable|in:Earning,Deduction,Rejected,EmployerContribution,InRepayment',
                'amount' => 'nullable|numeric',
                'remarks' => 'nullable|string',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollRunEmployeeComponent::find($id);
            $payroll->update($request->only([
                'organization_entity_id',
                'organization_id',
                'organization_payroll_run_employee_id',
                'organization_payroll_component_id',
                'component_type',
                'amount',
                'remarks',
            ]));
            return response()->json([
                'message' => 'Payroll run employee component  Updated Successfully.',
                'payroll' => $payroll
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
                'organization_payroll_run_employee_component_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_run_employee_component_id' => 'required|integer|exists:organization_payroll_run_employee_components,organization_payroll_run_employee_component_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollRunEmployeeComponent::find($id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll run employee component Deleted Successfully'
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
                'module_id'       => 'organization_payroll_run_employee_components',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_run_employee_component_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            Log::info('Payroll run employee components filters request', [
                'filters' => $request->input('filters', []),
                'org_id' => $org_id
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_run_employee_components');
            $metaData = json_decode($metadataResponse->getContent(), true);

            Log::info('Payroll run employee components metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                Log::error('Metadata engine failed for payroll run employee components', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $components = PayrollRunEmployeeComponent::with('PayrollRun', 'PayrollComponent')->where('organization_id', $org_id)
                    ->with('PayrollRun.PayrollCycle')
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($components)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch payroll run employee components data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($components), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $components = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($components), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            Log::info('Payroll run employee components before formatting', [
                'total_components' => count($components),
                'org_id' => $org_id
            ]);

            if (empty($components)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
            }

            // Get employee and cycle IDs to load relationships
            $employeeIds = collect($components)->pluck('organization_payroll_run_employee_id')->filter()->unique()->toArray();
            $cycleIds = collect($components)->pluck('organization_payroll_run_id')->filter()->unique()->toArray();
            
            $employees = [];
            $cycles = [];
            
            if (!empty($employeeIds)) {
                $employees = PayrollRunEmployee::whereIn('organization_payroll_run_employee_id', $employeeIds)
                    ->with(['Employee.OrgPersons.Person'])
                    ->get()
                    ->mapWithKeys(function ($employee) {
                        $employeeName = '';
                        $employeeCode = $employee->Employee->OrgPersons->person_code ?? '';
                        return [$employee->organization_payroll_run_employee_id => [
                            'employee_name' => $employeeName,
                            'employee_code' => $employeeCode
                        ]];
                    })
                    ->toArray();
            }
            
            if (!empty($cycleIds)) {
                $cycles = PayrollRun::whereIn('organization_payroll_run_id', $cycleIds)
                    ->pluck('payroll_run_name', 'organization_payroll_run_id')
                    ->toArray();
            }

                $formattedComponents = collect($components)->map(function ($component) use ($employees, $cycles) {
                $componentArray = is_array($component) ? $component : (array) $component;
                $employeeId = $component['organization_payroll_run_employee_id'] ?? null;
                $cycleId = $component['organization_payroll_run_id'] ?? null;
                
                return [
                    'organization_payroll_run_employee_component_id' => $componentArray['organization_payroll_run_employee_component_id'] ?? null,
                    'organization_id' => $componentArray['organization_id'] ?? null,
                    'organization_entity_id' => $componentArray['organization_entity_id'] ?? null,
                    'organization_payroll_run_employee_id' => $employeeId,
                    'organization_payroll_component_id' => $componentArray['organization_payroll_component_id'] ?? null,
                    'component_type' => $componentArray['component_type'] ?? '',
                    'amount' => $componentArray['amount'] ?? null,
                    'remarks' => $componentArray['remarks'] ?? '',
                    'employee_name' => $employees[$employeeId]['employee_name'] ?? '',
                    'employee_code' => $employees[$employeeId]['employee_code'] ?? '',
                    'payroll_run' => $cycles[$cycleId] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedComponents,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters
            ], 200);
        } catch (\Exception $e) {
                Log::error('Error in indexWithFilters for payroll run employee components', [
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
