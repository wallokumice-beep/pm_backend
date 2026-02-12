<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\EmployeeSalaryStructure;
use App\Models\PayrollModels\PayrollComponentTypes;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\PayrollModels\PayrollCycle;
use App\Models\PayrollModels\PayrollSalaryComponent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PayrollSalaryStructureComponentController extends Controller
{


    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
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
            'module_id'       => 'organization_payroll_employee_salary_structure_component',
            'organization_id' => $org_id,
            'filters'         => $originalFilters,
            'page'            => $request->input('page', 1),
            'limit'           => $request->input('pageSize', 10),
            'sort' => [
                'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_employee_salary_structure_component_id'),
                'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
            ]
        ]);

        Log::info('Employee salary structure components filters request', [
            'filters' => $request->input('filters', []),
            'org_id' => $org_id
        ]);

        $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_employee_salary_structure_components');
        $metaData = json_decode($metadataResponse->getContent(), true);

        Log::info('Salary structure components metadata response', [
            'success' => $metaData['success'] ?? false,
            'data_count' => count($metaData['data'] ?? []),
            'pagination' => $metaData['pagination'] ?? null
        ]);

        if (!isset($metaData['success']) || $metaData['success'] === false) {
            Log::error('Metadata engine failed for salary structure components', ['response' => $metaData, 'request' => $metadataRequest->all()]);
            
            // FIXED: Using PayrollSalaryComponent model instead of EmployeeSalaryStructure
            $components = PayrollSalaryComponent::with(['PayrollComponent'])
                ->where('organization_id', $org_id)
                ->limit($request->input('pageSize', 10))
                ->get()
                ->toArray();
                
            if (empty($components)) {
                return response()->json([
                    'success' => false,
                    'message' => $metaData['message'] ?? 'Failed to fetch salary structure components data',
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

        Log::info('Salary structure components before formatting', [
            'total_components' => count($components),
            'org_id' => $org_id,
            'sample_component' => !empty($components) ? $components[0] : null
        ]);

        if (empty($components)) {
            return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
        }

        // Get salary structure IDs and component IDs to load relationships
        $structureIds = collect($components)->pluck('organization_payroll_employee_salary_structure_id')->filter()->unique()->toArray();
        $componentIds = collect($components)->pluck('organization_payroll_component_id')->filter()->unique()->toArray();
        
        Log::info('Extracted IDs for relationships', [
            'structure_ids' => $structureIds,
            'component_ids' => $componentIds,
            'structure_ids_count' => count($structureIds),
            'component_ids_count' => count($componentIds)
        ]);
        
        $salaryStructures = [];
        $payrollComponents = [];
        
        // Load salary structures data
        if (!empty($structureIds)) {
            Log::info('Loading salary structures', [
                'structure_ids' => $structureIds,
                'count' => count($structureIds)
            ]);
            
            $salaryStructures = EmployeeSalaryStructure::whereIn('organization_payroll_employee_salary_structure_id', $structureIds)
                ->get()
                ->mapWithKeys(function ($structure) {
                    $structureId = (int) $structure->organization_payroll_employee_salary_structure_id;
                    
                    return [$structureId => [
                        'organization_payroll_employee_salary_structure_id' => $structureId,
                    ]];
                })
                ->toArray();
            
            Log::info('Salary structures mapped', [
                'mapped_keys' => array_keys($salaryStructures),
                'sample' => !empty($salaryStructures) ? reset($salaryStructures) : null
            ]);
        }
        
        // Load payroll components
        if (!empty($componentIds)) {
            $payrollComponents = PayrollComponent::whereIn('organization_payroll_component_id', $componentIds)
                ->get()
                ->mapWithKeys(function ($component) {
                    $componentId = (int) $component->organization_payroll_component_id;
                    return [$componentId => [
                        'component_name' => $component->component_name ?? '',
                        'component_type' => $component->component_type ?? '',
                        'component_code' => $component->component_code ?? '',
                    ]];
                })
                ->toArray();
        }

        $formattedComponents = collect($components)->map(function ($component) use ($salaryStructures, $payrollComponents) {
            $componentArray = is_array($component) ? $component : (array) $component;
            $structureId = $componentArray['organization_payroll_employee_salary_structure_id'] ?? null;
            $componentId = $componentArray['organization_payroll_component_id'] ?? null;
            
            // Ensure IDs are treated as integers for array key lookup
            $structureId = $structureId !== null ? (int) $structureId : null;
            $componentId = $componentId !== null ? (int) $componentId : null;
            
            $structureData = isset($salaryStructures[$structureId]) ? $salaryStructures[$structureId] : null;
            $componentData = isset($payrollComponents[$componentId]) ? $payrollComponents[$componentId] : null;
            
            Log::info('Formatting component', [
                'component_id' => $componentArray['organization_payroll_employee_salary_structure_component_id'] ?? null,
                'structure_id' => $structureId,
                'payroll_component_id' => $componentId,
                'structure_data_exists' => $structureData ? 'yes' : 'no',
                'component_data_exists' => $componentData ? 'yes' : 'no',
            ]);
            
            return [
                'organization_payroll_employee_salary_structure_component_id' => $componentArray['organization_payroll_employee_salary_structure_component_id'] ?? null,
                'organization_id' => $componentArray['organization_id'] ?? null,
                'organization_entity_id' => $componentArray['organization_entity_id'] ?? null,
                'organization_configuration_template_id' => $componentArray['organization_configuration_template_id'] ?? null,
                'organization_payroll_employee_salary_structure_id' => $structureId,
                'organization_payroll_component_id' => $componentId,
                'calculation_method' => $componentArray['calculation_method'] ?? '',
                'fixed_amount' => $componentArray['fixed_amount'] ?? null,
                'percentage_value' => $componentArray['percentage_value'] ?? null,
                'percentage_of_component' => $componentArray['percentage_of_component'] ?? null,
                'custom_formula_json' => $componentArray['custom_formula_json'] ?? null,
                'sort_order' => $componentArray['sort_order'] ?? null,
                'is_active' => $componentArray['is_active'] ?? null,
                
                // Related payroll component data
                'component_name' => $componentData['component_name'] ?? '',
                'component_type' => $componentData['component_type'] ?? '',
                'component_code' => $componentData['component_code'] ?? '',
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $formattedComponents,
            'pagination' => $metaData['pagination'],
            'filters' => $originalFilters
        ], 200);
    } catch (\Exception $e) {
        Log::error('Error in indexWithFilters for salary structure components', [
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
                $components = PayrollSalaryComponent::with(['PayrollComponent', 'PayrollSlaryStructure'])
                    ->where('organization_id', $org_id)
                    ->whereHas('PayrollComponent') // Only get records that have a PayrollComponent
                    ->get();

                if ($components->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll salary structure components not found.'
                    ], 404);
                }
                
                $mappedComponents = $components->map(function ($component) {
                    return [
                        'component_id' => $component->organization_payroll_employee_salary_structure_component_id,
                        'salary_structure_id' => $component->PayrollSlaryStructure->salary_basis,
                        'component_name' => $component->PayrollComponent->payroll_component_name ?? '',
                        'calculation_method' => $component->calculation_method ?? '',
                        'fixed_amount' => $component->fixed_amount ?? null,
                        'percentage_value' => $component->percentage_value ?? null,
                        'percentage_of_component' => $component->percentage_of_component ?? null,
                        'is_active' => $component->is_active ?? false,
                    ];
                });
                
                return response()->json($mappedComponents);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            
            $query = PayrollSalaryComponent::with(['PayrollComponent', 'PayrollSlaryStructure'])
                ->where('organization_id', $org_id)
                ->whereHas('PayrollComponent'); // Only get records that have a PayrollComponent
            
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('calculation_method', 'like', '%' . $search . '%')
                        ->orWhere('remarks', 'like', '%' . $search . '%')
                        ->orWhere('percentage_of_component', 'like', '%' . $search . '%')
                        ->orWhereHas('PayrollComponent', function($subQuery) use ($search) {
                            $subQuery->where('payroll_component_name', 'like', '%' . $search . '%');
                        });
                });
            }
            
            if ($perPage === 'all') {
                $salaryComponents = $query->get();
            } elseif (!empty($perPage) && is_numeric($perPage)) {
                $perPage = (int) $perPage;
                $salaryComponents = $query->paginate($perPage, ['*'], 'page', $page);
            } else {
                $salaryComponents = $query->get();
            }
            
            return response()->json([
                'message' => 'Payroll salary component fetched successfully',
                'salarystructure' => $salaryComponents
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching payroll salary components: ' . $e->getMessage());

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
                'organization_payroll_employee_salary_structure_id' => 'required|integer|exists:organization_payroll_employee_salary_structures,organization_payroll_employee_salary_structure_id',
                'organization_payroll_component_id' => 'required|integer|exists:organization_payroll_components,organization_payroll_component_id',
                'calculation_method' => 'required|in:Inherit,Fixed,Percentage,Formula,Slab',
                'fixed_amount' => 'nullable|numeric|min:0',
                'percentage_value' => 'nullable|numeric|min:0',
                'percentage_of_component' => 'nullable|string|max:255',
                'custom_formula_json' => 'nullable|string|max:50',
                'sort_order' => 'nullable|integer|min:0',
                'is_active' => 'nullable|boolean',
                'remarks' => 'nullable|string|max:255',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollSalaryComponent::create($data);
            return response()->json([
                'message' => 'Employee salary structure component added successfully.',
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
                'organization_payroll_employee_salary_structure_component_id' => $structure_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_employee_salary_structure_component_id' => 'required|integer|exists:organization_payroll_employee_salary_structure_components,organization_payroll_employee_salary_structure_component_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $salary = PayrollSalaryComponent::find($structure_id);
            if (!$salary) {
                return response()->json([
                    'error' => 'Salary component not found'
                ], 404);
            }
            $salary->load('PayrollComponent', 'PayrollSlaryStructure');
            return response()->json([
                'message' => 'Payroll salary component found',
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
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 401);
            }
            $request->merge([
                'organization_id' => $org_id,
                'organization_payroll_employee_salary_structure_component_id' => $structure_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_employee_salary_structure_component_id' => 'required|integer|exists:organization_payroll_employee_salary_structure_components,organization_payroll_employee_salary_structure_component_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_configuration_template_id' => 'nullable|integer|exists:organization_configuration_templates,organization_configuration_template_id',
                'organization_payroll_employee_salary_structure_id' => 'required|integer|exists:organization_payroll_employee_salary_structures,organization_payroll_employee_salary_structure_id',
                'organization_payroll_component_id' => 'required|integer|exists:organization_payroll_components,organization_payroll_component_id',
                'calculation_method' => 'required|in:Inherit,Fixed,Percentage,Formula,Slab',
                'fixed_amount' => 'nullable|numeric|min:0',
                'percentage_value' => 'nullable|numeric|min:0',
                'percentage_of_component' => 'nullable|string|max:255',
                'custom_formula_json' => 'nullable|string|max:50',
                'sort_order' => 'nullable|integer|min:0',
                'is_active' => 'nullable|boolean',
                'remarks' => 'nullable|string|max:255',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $salary = PayrollSalaryComponent::find($structure_id);
            if (!$salary) {
                return response()->json([
                    'error' => 'Salary component not found'
                ], 404);
            }
            $salary->update($request->only([
                'organization_configuration_template_id',
                'organization_entity_id',
                'organization_id',
                'organization_payroll_employee_salary_structure_id',
                'organization_payroll_component_id',
                'calculation_method',
                'fixed_amount',
                'percentage_value',
                'percentage_of_component',
                'custom_formula_json',
                'sort_order',
                'is_active',
                'remarks',
            ]));
            return response()->json([
                'message' => 'Salary Component  Updated Successfully.',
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
                'organization_payroll_employee_salary_structure_component_id' => $structure_id
            ]);
            $validator = Validator::make($request->all(), [
              'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_employee_salary_structure_component_id' => 'required|integer|exists:organization_payroll_employee_salary_structure_components,organization_payroll_employee_salary_structure_component_id',     ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $salary = PayrollSalaryComponent::find($structure_id);
            $salary->delete();
            return response()->json([
                'message' => 'Employee salary component deleted Successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

}
