<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\PayrollModels\PayrollComponent;
use App\Models\PayrollModels\PayrollComponentTypes;
use App\Models\PayrollModels\PayrollCycle;
use App\Models\PayrollModels\PayrollSlab;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PayrollSlabsController extends Controller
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
                    'module_id'       => 'organization_payroll_component_slabs',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_component_slab_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_component_slabs');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $slabs = PayrollSlab::with('payrollComponent')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $slabs->map(function ($slab) {
                            return [
                                'organization_payroll_component_slab_id' => $slab->organization_payroll_component_slab_id,
                                'organization_payroll_component_id' => $slab->organization_payroll_component_id,
                                'slab_name' => $slab->payrollComponent->payroll_component_name ?? '',
                                'slab_min' => $slab->slab_min ?? null,
                                'slab_max' => $slab->slab_max ?? null,
                                'slab_value_type' => $slab->slab_value_type ?? '',
                                'slab_value' => $slab->slab_value ?? null,
                                'is_active' => $slab->is_active ?? null,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $slabs->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $slabs = PayrollSlab::with('payrollComponent')->where('organization_id', $org_id)->get();

                if ($slabs->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll slabs not found.'
                    ], 404);
                }
                
                $mappedSlabs = $slabs->map(function ($slab) {
                    return [
                        'component_name' => $slab->payrollComponent->payroll_component_name ?? '',
                        'slab_name' => $slab->slab_name ?? '',
                        'min_value' => $slab->min_value ?? null,
                        'max_value' => $slab->max_value ?? null,
                        'rate' => $slab->rate ?? null,
                        'is_active' => $slab->is_active ?? false,
                    ];
                });
                return response()->json($mappedSlabs);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');

            $query = PayrollSlab::with('payrollComponent')->where('organization_id', $org_id);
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
                'message' => 'Payroll Slab fetched successfully',
                'payrollSlab' => $statusTypes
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
                'organization_payroll_component_id' => 'required|integer|exists:organization_payroll_components,organization_payroll_component_id',
                'slab_min' => 'nullable|numeric|min:0',
                'slab_max' => 'nullable|numeric|gte:slab_min',
                'slab_value_type' => 'nullable|in:Fixed,Percentage',
                'slab_value' => 'nullable|numeric|min:0',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollSlab::create($data);
            return response()->json([
                'message' => 'Payroll Slab added successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating payroll component type type: ' . $e->getMessage());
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
                'organization_payroll_component_slab_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_component_slab_id' => 'required|integer|exists:organization_payroll_component_slabs,organization_payroll_component_slab_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $slab = PayrollSlab::find($type_id);
            $slab->load('payrollComponent');
            return response()->json([
                'message' => 'Payroll slab',
                'payrollSlab' => $slab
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
                'organization_payroll_component_slab_id' => $type_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_component_slab_id' => 'required|integer|exists:organization_payroll_component_slabs,organization_payroll_component_slab_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_payroll_component_id' => 'required|integer|exists:organization_payroll_components,organization_payroll_component_id',
                'slab_min' => 'nullable|numeric|min:0',
                'slab_max' => 'nullable|numeric|gte:slab_min',
                'slab_value_type' => 'nullable|in:Fixed,Percentage',
                'slab_value' => 'nullable|numeric|min:0',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payrollcycle = PayrollSlab::find($type_id);
            $payrollcycle->update($request->only([
                'organization_payroll_component_id',
                'slab_min',
                'slab_max',
                'slab_value_type',
                'slab_value'
            ]));
            return response()->json([
                'message' => 'Payroll slab  Updated Successfully.',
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
                'organization_payroll_component_slab_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_component_slab_id' => 'required|integer|exists:organization_payroll_component_slabs,organization_payroll_component_slab_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payrollcycle = PayrollSlab::find($type_id);
            $payrollcycle->delete();
            return response()->json([
                'message' => 'Payroll Slab Deleted Successfully'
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
                'module_id'       => 'organization_payroll_component_slabs',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_component_slab_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            Log::info('Payroll component slabs filters request', [
                'filters' => $request->input('filters', []),
                'org_id' => $org_id
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_component_slabs');
            $metaData = json_decode($metadataResponse->getContent(), true);

            Log::info('Payroll component slabs metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                Log::error('Metadata engine failed for payroll component slabs', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $slabs = PayrollSlab::with('payrollComponent')->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($slabs)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch payroll component slabs data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($slabs), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $slabs = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($slabs), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            Log::info('Payroll component slabs before formatting', [
                'total_slabs' => count($slabs),
                'org_id' => $org_id
            ]);

            if (empty($slabs)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
            }

            // Get component IDs to load relationships
            $componentIds = collect($slabs)->pluck('organization_payroll_component_id')->filter()->unique()->toArray();
            $components = [];
            if (!empty($componentIds)) {
                $components = PayrollComponent::whereIn('organization_payroll_component_id', $componentIds)
                    ->pluck('payroll_component_name', 'organization_payroll_component_id')
                    ->toArray();
            }

            $formattedSlabs = collect($slabs)->map(function ($slab) use ($components) {
                $slabArray = is_array($slab) ? $slab : (array) $slab;
                $componentId = $slabArray['organization_payroll_component_id'] ?? null;
                return [
                    'organization_payroll_component_slab_id' => $slabArray['organization_payroll_component_slab_id'] ?? null,
                    'organization_id' => $slabArray['organization_id'] ?? null,
                    'organization_entity_id' => $slabArray['organization_entity_id'] ?? null,
                    'organization_payroll_component_id' => $componentId,
                    'slab_name' => $components[$componentId] ?? '',
                    'slab_min' => $slabArray['slab_min'] ?? null,
                    'slab_max' => $slabArray['slab_max'] ?? null,
                    'slab_value_type' => $slabArray['slab_value_type'] ?? '',
                    'slab_value' => $slabArray['slab_value'] ?? null,
                    'is_active' => $slabArray['is_active'] ?? null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedSlabs,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error in indexWithFilters for payroll component slabs', [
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
