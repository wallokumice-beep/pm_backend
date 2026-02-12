<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\PayrollModels\PayrollComponent;
use App\Models\PayrollModels\PayrollComponentTypes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PayrollComponentController extends Controller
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
                    'module_id'       => 'organization_payroll_components',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_component_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_components');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $components = PayrollComponent::with('payrollComponentType')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $components->map(function ($component) {
                            return [
                                'organization_payroll_component_id' => $component->organization_payroll_component_id,
                                'payroll_component_name' => $component->payroll_component_name,
                                'calculation_method' => $component->calculation_method,
                                'fixed_amount' => $component->fixed_amount,
                                'is_active' => $component->is_active,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $components->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $components = PayrollComponent::with('payrollComponentType')->where('organization_id', $org_id)->get();

                if ($components->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll components not found.'
                    ], 404);
                }
                
                $mappedComponents = $components->map(function ($component) {
                    return [
                        'payroll_component_name' => $component->payroll_component_name ?? '',
                        'component_type' => $component->payrollComponentType->payroll_component_type_name ?? '',
                        'calculation_method' => $component->calculation_method ?? '',
                        'fixed_amount' => $component->fixed_amount ?? null,
                        'is_active' => $component->is_active ?? false,
                        'effective_from'=>$component->effective_from ?? '',
                        'effective_to'=>$component->effective_to ?? '',
                        'formula_json'=>$component->formula_json ?? '',
                        'percentage_of_component'=>$component->percentage_of_component ?? '',
                        'rounding_rule'=>$component->rounding_rule ?? '',
                        'rounding_precision'=>$component->rounding_precision ?? '',
                        'sort_order'=>$component->sort_order ?? '',
                        'taxable'=>$component->taxable ?? '',
                        'affects_net_pay'=>$component->affects_net_pay ?? '',
                    ];
                });
                return response()->json($mappedComponents);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');

            $query = PayrollComponent::with('payrollComponentType')->where('organization_id', $org_id);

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
                'message' => 'Payroll Component  fetched successfully',
                'payrollComponent' => $statusTypes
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
                   'organization_payroll_component_type_id' => 'nullable|integer|exists:organization_payroll_component_types,organization_payroll_component_type_id',
                'payroll_component_name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_components', 'payroll_component_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'calculation_method' => 'nullable|in:Fixed,Percentage,Formula,Slab',
                'rounding_rule' => 'nullable|in:None,Nearest,Up,Down',
               'fixed_amount' => 'nullable|numeric',
                'percentage_of_component' => 'nullable|string|max:50',
                'taxable' => 'nullable|boolean',
                'affects_net_pay' => 'nullable|boolean',
                'is_active' => 'nullable|boolean',
                'rounding_precision' => 'nullable|integer|min:0|max:255',
                'sort_order' => 'nullable|integer',
                'effective_from' => 'required|date',
                'effective_to' => 'required|date|after_or_equal:effective_from',
                'formula_json' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollComponent::create($data);

            return response()->json([
                'message' => 'Payroll Component  added successfully.',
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
                'organization_payroll_component_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_component_id' => 'required|integer|exists:organization_payroll_components,organization_payroll_component_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollComponent::find($type_id);
            $payroll->load('payrollComponentType');
            return response()->json([
                'message' => 'Payroll component found',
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
                'organization_payroll_component_id' => $type_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_component_id' => 'required|integer|exists:organization_payroll_components,organization_payroll_component_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                   'organization_payroll_component_type_id' => 'nullable|integer|exists:organization_payroll_component_types,organization_payroll_component_type_id',
                'payroll_component_name' => [
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_components', 'payroll_component_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        })
                        ->ignore($type_id, 'organization_payroll_component_id'),
                ],

                'calculation_method' => 'nullable|in:Fixed,Percentage,Formula,Slab',
                'rounding_rule' => 'nullable|in:None,Nearest,Up,Down',
               'fixed_amount' => 'nullable|numeric',
                'percentage_of_component' => 'nullable|string|max:50',
                'taxable' => 'nullable|boolean',
                'affects_net_pay' => 'nullable|boolean',
                'is_active' => 'nullable|boolean',
                    'rounding_precision' => 'nullable|integer|min:0|max:255',
                'sort_order' => 'nullable|integer',
                'effective_from' => 'required|date',
                'effective_to' => 'required|date|after_or_equal:effective_from',
                'formula_json' => 'nullable|string',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollComponent::find($type_id);
            $payroll->update($request->only([
                'organization_payroll_component_type_id ',
                'organization_entity_id',
                'organization_id',
                'payroll_component_name',
                'calculation_method',
                'fixed_amount',
                'percentage_of_component',
                'formula_json',
                'taxable',
                'affects_net_pay',
                'rounding_rule',
                'rounding_precision',
                'sort_order',
                'is_active',
                'effective_from',
                'effective_to'
            ]));
            return response()->json([
                'message' => 'Payroll component  Updated Successfully.',
                'payroll' => $payroll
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
                'organization_payroll_component_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_component_id' => 'required|integer|exists:organization_payroll_components,organization_payroll_component_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollComponent::find($type_id);
            $payroll->delete();
            return response()->json([
                'message' => 'Payroll Component Deleted Successfully'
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
                'module_id'       => 'organization_payroll_components',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_component_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            Log::info('Payroll components filters request', [
                'filters' => $request->input('filters', []),
                'org_id' => $org_id
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_components');
            $metaData = json_decode($metadataResponse->getContent(), true);

            Log::info('Payroll components metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                Log::error('Metadata engine failed for payroll components', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $components = PayrollComponent::with('payrollComponentType')->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($components)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch payroll components data',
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

            Log::info('Payroll components before formatting', [
                'total_components' => count($components),
                'org_id' => $org_id
            ]);

            if (empty($components)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
            }

            $formattedComponents = collect($components)->map(function ($component) {
                $componentArray = is_array($component) ? $component : (array) $component;
                return [
                    'organization_payroll_component_id' => $componentArray['organization_payroll_component_id'] ?? null,
                    'organization_id' => $componentArray['organization_id'] ?? null,
                    'organization_entity_id' => $componentArray['organization_entity_id'] ?? null,
                    'organization_payroll_component_type_id' => $componentArray['organization_payroll_component_type_id'] ?? null,
                    'payroll_component_name' => $componentArray['payroll_component_name'] ?? '',
                    'calculation_method' => $componentArray['calculation_method'] ?? '',
                    'fixed_amount' => $componentArray['fixed_amount'] ?? null,
                    'percentage_of_component' => $componentArray['percentage_of_component'] ?? '',
                    'taxable' => $componentArray['taxable'] ?? null,
                    'affects_net_pay' => $componentArray['affects_net_pay'] ?? null,
                    'is_active' => $componentArray['is_active'] ?? null,
                    'rounding_rule' => $componentArray['rounding_rule'] ?? '',
                    'rounding_precision' => $componentArray['rounding_precision'] ?? null,
                    'sort_order' => $componentArray['sort_order'] ?? null,
                    'effective_from' => $componentArray['effective_from'] ?? null,
                    'effective_to' => $componentArray['effective_to'] ?? null,
                    'formula_json' => $componentArray['formula_json'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedComponents,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error in indexWithFilters for payroll components', [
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
