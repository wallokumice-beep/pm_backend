<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\PayrollModels\EmployeeSalaryStructure;
use App\Models\PayrollModels\PayrollComponentTypes;
use App\Models\PersonModel\OrganizationPerson;

use App\Models\PayrollModels\PayrollCycle;
use App\Models\EmployeesModel\Employees;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
class PayrollEmployeeSalaryStructureController extends Controller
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
                    'module_id'       => 'organization_payroll_employee_salary_structures',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_employee_salary_structure_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_employee_salary_structures');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $structures = EmployeeSalaryStructure::with('PayrollCycle', 'employee')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $structures->map(function ($structure) {
                            return [
                                'organization_payroll_employee_salary_structure_id' => $structure->organization_payroll_employee_salary_structure_id,
                                'organization_person_id' => $structure->organization_person_id,
                                'organization_payroll_cycle_id' => $structure->organization_payroll_cycle_id,
                                'employee_name' => $structure->employee->employee_name ?? '',
                                'employee_code' => $structure->employee->employee_code ?? '',
                                'payroll_cycle' => $structure->PayrollCycle->payroll_cycle_name ?? '',
                                'salary_basis' => $structure->salary_basis ?? '',
                                'monthly_salary_amount' => $structure->monthly_salary_amount ?? null,
                                'annual_salary_amount' => $structure->annual_salary_amount ?? null,
                                'effective_from' => $structure->effective_from ?? '',
                                'effective_to' => $structure->effective_to ?? '',
                                'is_active' => $structure->is_active ?? false,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $structures->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $structures = EmployeeSalaryStructure::with('PayrollCycle', 'employee')->where('organization_id', $org_id)->get();

                if ($structures->isEmpty()) {
                    return response()->json([
                        'message' => 'Employee salary structures not found.'
                    ], 404);
                }
                
                $mappedStructures = $structures->map(function ($structure) {
                    $employeeName = '';
                    if ($structure->employee && $structure->employee->OrgPersons && $structure->employee->OrgPersons->Person) {
                        $person = $structure->employee->OrgPersons->Person;
                        $employeeName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                    }
                    
                    return [
                        'employee_name' => $employeeName,
                        'employee_code' => $structure->employee->employee_code ?? '',
                        'payroll_cycle' => $structure->PayrollCycle->payroll_cycle_name ?? '',
                        'salary_basis' => $structure->salary_basis ?? '',
                        'monthly_salary_amount' => $structure->monthly_salary_amount ?? null,
                        'annual_salary_amount' => $structure->annual_salary_amount ?? null,
                        'effective_from' => $structure->effective_from ?? '',
                        'effective_to' => $structure->effective_to ?? '',
                        'is_active' => $structure->is_active ?? false,
                    ];
                });
                return response()->json($mappedStructures);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');

            $query = EmployeeSalaryStructure::with('PayrollCycle','employee')->where('organization_id', $org_id);
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('pay_frequency', 'like', '%' . $search . '%')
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
                'message' => 'Payroll Cycle fetched successfully',
                'payroll' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching attendance break types' . $e->getMessage());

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
                'organization_configuration_template_id' => 'nullable|integer|exists:organization_configuration_templates,organization_configuration_template_id',
                'organization_person_id' => 'required|integer|exists:employees,organization_person_id',
                'organization_payroll_cycle_id' => 'required|integer|exists:organization_payroll_cycles,organization_payroll_cycle_id',
                'salary_basis' => 'required|in:Monthly,Daily,Hourly',
                'hourly_salary_amount' => 'nullable|numeric|min:0|required_if:salary_basis,Hourly',
                'daily_salary_amount' => 'nullable|numeric|min:0|required_if:salary_basis,Daily',
                'monthly_salary_amount' => 'nullable|numeric|min:0|required_if:salary_basis,Monthly',
                'annual_salary_amount' => 'nullable|numeric|min:0',
                'effective_from' => 'nullable|date|before_or_equal:effective_to',
                'effective_to' => 'nullable|date|after_or_equal:effective_from',
                'is_active' => 'nullable|boolean',
                'remarks' => 'nullable|string|max:255',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            EmployeeSalaryStructure::create($data);
            return response()->json([
                'message' => 'Employee salary structure added successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating salary structure type: ' . $e->getMessage());
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $structure_id)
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
                'organization_payroll_employee_salary_structure_id' => $structure_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_employee_salary_structure_id' => 'required|integer|exists:organization_payroll_employee_salary_structures,organization_payroll_employee_salary_structure_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $salary = EmployeeSalaryStructure::find($structure_id);
            $salary->load('PayrollCycle','employee');
            return response()->json([
                'message' => 'Payroll cycle found',
                'payroll' => $salary
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $structure_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_employee_salary_structure_id' => $structure_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_employee_salary_structure_id' => 'required|integer|exists:organization_payroll_employee_salary_structures,organization_payroll_employee_salary_structure_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_configuration_template_id' => 'nullable|integer|exists:organization_configuration_templates,organization_configuration_template_id',
                'organization_person_id' => 'required|integer|exists:employees,organization_person_id',
                'organization_payroll_cycle_id' => 'required|integer|exists:organization_payroll_cycles,organization_payroll_cycle_id',
                'salary_basis' => 'required|in:Monthly,Daily,Hourly',
                'hourly_salary_amount' => 'nullable|numeric|min:0|required_if:salary_basis,Hourly',
                'daily_salary_amount' => 'nullable|numeric|min:0|required_if:salary_basis,Daily',
                'monthly_salary_amount' => 'nullable|numeric|min:0|required_if:salary_basis,Monthly',
                'annual_salary_amount' => 'nullable|numeric|min:0',
                'effective_from' => 'nullable|date|before_or_equal:effective_to',
                'effective_to' => 'nullable|date|after_or_equal:effective_from',
                'is_active' => 'nullable|boolean',
                'remarks' => 'nullable|string|max:255',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $salary = EmployeeSalaryStructure::find($structure_id);
            $salary->update($request->only([
                'organization_configuration_template_id',
                'organization_entity_id',
                'organization_id',
                'organization_person_id',
                'organization_payroll_cycle_id',
                'salary_basis',
                'hourly_salary_amount',
                'daily_salary_amount',
                'monthly_salary_amount',
                'annual_salary_amount',
                'effective_from',
                'effective_to',
                'is_active',
                'effective_from',
                'effective_to',
                'remarks'
            ]));
            return response()->json([
                'message' => 'Salary Structure  Updated Successfully.',
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $structure_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_employee_salary_structure_id' => $structure_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_employee_salary_structure_id' => 'required|integer|exists:organization_payroll_employee_salary_structures,organization_payroll_employee_salary_structure_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $salary = EmployeeSalaryStructure::find($structure_id);
            $salary->delete();
            return response()->json([
                'message' => 'Employee Salary Structure Deleted Successfully'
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
                'module_id'       => 'organization_payroll_employee_salary_structures',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_employee_salary_structure_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            Log::info('Employee salary structures filters request', [
                'filters' => $request->input('filters', []),
                'org_id' => $org_id
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_employee_salary_structures');
            $metaData = json_decode($metadataResponse->getContent(), true);

            Log::info('Employee salary structures metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                Log::error('Metadata engine failed for employee salary structures', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $structures = EmployeeSalaryStructure::with('PayrollCycle', 'employee')->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($structures)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch employee salary structures data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($structures), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $structures = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($structures), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            Log::info('Employee salary structures before formatting', [
                'total_structures' => count($structures),
                'org_id' => $org_id,
                'sample_structure' => !empty($structures) ? $structures[0] : null
            ]);

            if (empty($structures)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
            }

            // Get employee and cycle IDs to load relationships
            $employeeIds = collect($structures)->pluck('organization_person_id')->filter()->unique()->toArray();
            $cycleIds = collect($structures)->pluck('organization_payroll_cycle_id')->filter()->unique()->toArray();
            
            Log::info('Extracted IDs for relationships', [
                'employee_ids' => $employeeIds,
                'cycle_ids' => $cycleIds,
                'employee_ids_count' => count($employeeIds),
                'cycle_ids_count' => count($cycleIds)
            ]);
            
            $employees = [];
            $cycles = [];
            
            if (!empty($employeeIds)) {
                Log::info('Loading employees for salary structures', [
                    'employee_ids' => $employeeIds,
                    'count' => count($employeeIds)
                ]);
                
                $employees = Employees::whereIn('organization_person_id', $employeeIds)
                    ->with(['OrgPersons.Person'])
                    ->get();
                
                Log::info('Employees loaded', [
                    'count' => $employees->count(),
                    'employee_ids_loaded' => $employees->pluck('organization_person_id')->toArray()
                ]);
                
                $employees = $employees->mapWithKeys(function ($employee) {
                        $employeeName = '';
                        $employeeCode = $employee->employee_code ?? '';
                        
                        // Ensure organization_person_id is integer for consistent array key lookup
                        $personId = (int) $employee->organization_person_id;
                        
                        Log::info('Processing employee', [
                            'organization_person_id' => $personId,
                            'has_org_persons' => $employee->OrgPersons ? 'yes' : 'no',
                            'has_person' => ($employee->OrgPersons && $employee->OrgPersons->Person) ? 'yes' : 'no'
                        ]);
                        
                        if ($employee->OrgPersons && $employee->OrgPersons->Person) {
                            $person = $employee->OrgPersons->Person;
                            $employeeName = trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''));
                        }
                        return [$personId => [
                            'employee_name' => $employeeName,
                            'employee_code' => $employeeCode
                        ]];
                    })
                    ->toArray();
                
                Log::info('Employees mapped', [
                    'mapped_keys' => array_keys($employees),
                    'sample' => !empty($employees) ? reset($employees) : null
                ]);
            }
            
            if (!empty($cycleIds)) {
                $cycles = PayrollCycle::whereIn('organization_payroll_cycle_id', $cycleIds)
                    ->pluck('payroll_cycle_name', 'organization_payroll_cycle_id')
                    ->toArray();
            }

            $formattedStructures = collect($structures)->map(function ($structure) use ($employees, $cycles) {
                $structureArray = is_array($structure) ? $structure : (array) $structure;
                $employeeId = $structureArray['organization_person_id'] ?? null;
                $cycleId = $structureArray['organization_payroll_cycle_id'] ?? null;
                
                // Ensure employeeId is treated as integer for array key lookup
                $employeeId = $employeeId !== null ? (int) $employeeId : null;
                $cycleId = $cycleId !== null ? (int) $cycleId : null;
                
                $employeeData = isset($employees[$employeeId]) ? $employees[$employeeId] : null;
                
                Log::info('Formatting structure', [
                    'structure_id' => $structureArray['organization_payroll_employee_salary_structure_id'] ?? null,
                    'employee_id' => $employeeId,
                    'employee_data_exists' => $employeeData ? 'yes' : 'no',
                    'employee_name' => $employeeData['employee_name'] ?? 'NOT FOUND',
                    'employee_code' => $employeeData['employee_code'] ?? 'NOT FOUND'
                ]);
                
                return [
                    'organization_payroll_employee_salary_structure_id' => $structureArray['organization_payroll_employee_salary_structure_id'] ?? null,
                    'organization_id' => $structureArray['organization_id'] ?? null,
                    'organization_entity_id' => $structureArray['organization_entity_id'] ?? null,
                    'organization_person_id' => $employeeId,
                    'organization_payroll_cycle_id' => $cycleId,
                    'salary_basis' => $structureArray['salary_basis'] ?? '',
                    'hourly_salary_amount' => $structureArray['hourly_salary_amount'] ?? null,
                    'daily_salary_amount' => $structureArray['daily_salary_amount'] ?? null,
                    'monthly_salary_amount' => $structureArray['monthly_salary_amount'] ?? null,
                    'annual_salary_amount' => $structureArray['annual_salary_amount'] ?? null,
                    'effective_from' => $structureArray['effective_from'] ?? null,
                    'effective_to' => $structureArray['effective_to'] ?? null,
                    'is_active' => $structureArray['is_active'] ?? null,
                    'remarks' => $structureArray['remarks'] ?? '',
                    'employee_name' => $employeeData['employee_name'] ?? '',
                    'employee_code' => $employeeData['employee_code'] ?? '',
                    'payroll_cycle' => isset($cycles[$cycleId]) ? $cycles[$cycleId] : '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedStructures,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error in indexWithFilters for employee salary structures', [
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

    // public function indexWithFilters(Request $request, $org_id)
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
    
    //         // ================= REQUEST SETUP =================
    //         $originalFilters = $request->input('filters', []);
    
    //         $metadataRequest = new Request([
    //             'module_id'       => 'organization_payroll_advances',
    //             'organization_id' => $org_id,
    //             'filters'         => $originalFilters,
    //             'page'            => $request->input('page', 1),
    //             'limit'           => $request->input('pageSize', 10),
    //             'sort' => [
    //                 'field'     => $request->input('sort.field')
    //                     ?? $request->input('sortBy', 'organization_payroll_advance_id'),
    //                 'direction' => $request->input('sort.direction')
    //                     ?? $request->input('sortOrder', 'desc')
    //             ]
    //         ]);
    
    //         Log::info('Payroll advances filters request', [
    //             'org_id' => $org_id,
    //             'filters' => $originalFilters
    //         ]);
    
    //         // ================= METADATA CALL =================
    //         $metadataResponse = $this->metadataController
    //             ->getFilteredData($metadataRequest, 'organization_payroll_advances');
    
    //         $metaData = json_decode($metadataResponse->getContent(), true);
    
    //         if (!isset($metaData['success']) || $metaData['success'] === false) {
    
    //             Log::error('Metadata engine failed for payroll advances', [
    //                 'response' => $metaData
    //             ]);
    
    //             // Fallback (Eloquent)
    //             $advances = PayrollAdvances::where('organization_id', $org_id)
    //                 ->limit($request->input('pageSize', 10))
    //                 ->get()
    //                 ->toArray();
    
    //             $pagination = [
    //                 'page' => $request->input('page', 1),
    //                 'limit' => $request->input('pageSize', 10),
    //                 'total' => count($advances),
    //                 'totalPages' => count($advances) > 0 ? 1 : 0,
    //                 'hasPrev' => false,
    //                 'hasNext' => false
    //             ];
    
    //         } else {
    //             $advances   = $metaData['data'] ?? [];
    //             $pagination = $metaData['pagination'] ?? [
    //                 'page' => $request->input('page', 1),
    //                 'limit' => $request->input('pageSize', 10),
    //                 'total' => count($advances),
    //                 'totalPages' => 1,
    //                 'hasPrev' => false,
    //                 'hasNext' => false
    //             ];
    //         }
    
    //         if (empty($advances)) {
    //             return response()->json([
    //                 'success' => true,
    //                 'data' => [],
    //                 'pagination' => $pagination,
    //                 'filters' => $originalFilters
    //             ], 200);
    //         }
    
    //         // ================= LOAD EMPLOYEES (USING OrganizationPerson) =================
    //         $employeeIds = collect($advances)
    //             ->pluck('organization_person_id')
    //             ->filter()
    //             ->unique()
    //             ->map(fn ($id) => (int) $id)
    //             ->toArray();
    
    //         $employees = [];
    
    //         if (!empty($employeeIds)) {
    
    //             $employees = OrganizationPerson::whereIn('organization_person_id', $employeeIds)
    //                 ->with('Person')
    //                 ->get()
    //                 ->mapWithKeys(function ($orgPerson) {
    
    //                     $personId = (int) $orgPerson->organization_person_id;
    //                     $employeeName = '';
    //                     $employeeCode = $orgPerson->person_code ?? '';
    
    //                     if ($orgPerson->Person) {
    //                         $person = $orgPerson->Person;
    //                         $employeeName = trim(
    //                             ($person->first_name ?? '') . ' ' .
    //                             ($person->middle_name ?? '') . ' ' .
    //                             ($person->last_name ?? '')
    //                         );
    //                     }
    
    //                     return [
    //                         $personId => [
    //                             'employee_name' => $employeeName,
    //                             'employee_code' => $employeeCode
    //                         ]
    //                     ];
    //                 })
    //                 ->toArray();
    //         }
    
    //         // ================= FORMAT RESPONSE =================
    //         $formattedAdvances = collect($advances)->map(function ($advance) use ($employees) {
    
    //             $a = is_array($advance) ? $advance : (array) $advance;
    
    //             $employeeId = isset($a['organization_person_id'])
    //                 ? (int) $a['organization_person_id']
    //                 : null;
    
    //             $employeeData = $employeeId && isset($employees[$employeeId])
    //                 ? $employees[$employeeId]
    //                 : null;
    
    //             return [
    //                 'organization_payroll_advance_id' => $a['organization_payroll_advance_id'] ?? null,
    //                 'organization_id' => $a['organization_id'] ?? null,
    //                 'organization_entity_id' => $a['organization_entity_id'] ?? null,
    //                 'organization_person_id' => $employeeId,
    
    //                 'employee_name' => $employeeData['employee_name'] ?? '',
    //                 'employee_code' => $employeeData['employee_code'] ?? '',
    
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
    
    //         // ================= FINAL RESPONSE =================
    //         return response()->json([
    //             'success' => true,
    //             'data' => $formattedAdvances,
    //             'pagination' => $pagination,
    //             'filters' => $originalFilters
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
    

}
