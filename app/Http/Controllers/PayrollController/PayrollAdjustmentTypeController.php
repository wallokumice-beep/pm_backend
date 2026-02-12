<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\LoanTypes;
use App\Models\PayrollModels\PayrollAdjustmentType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PayrollAdjustmentTypeController extends Controller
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
                $metadataRequest = new Request([
                    'module_id'       => 'payroll_adjustment_types',
                    'organization_id' => $org_id,
                    'filters'         => [],
                    'page'            => 1,
                    'limit'           => 9999,
                    'sort' => [
                        'field'     => 'organization_payroll_adjustment_type_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'payroll_adjustment_types');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    $adjustmentTypes = PayrollAdjustmentType::where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $adjustmentTypes->map(function ($adjustmentType) {
                            return [
                                'organization_payroll_adjustment_type_id' => $adjustmentType->organization_payroll_adjustment_type_id,
                                'adjustment_type_name' => $adjustmentType->adjustment_type_name ?? '',
                                'adjustment_direction' => $adjustmentType->adjustment_direction ?? '',
                                'description' => $adjustmentType->description ?? '',
                                'is_active' => $adjustmentType->is_active ?? null,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' =>  $adjustmentTypes->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }





            if ($request->input('mode') == 1) {
                $adjustmentTypes = PayrollAdjustmentType::where('organization_id', $org_id)->get();

                if ($adjustmentTypes->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll adjustment types not found.'
                    ], 404);
                }
                
                $mappedTypes = $adjustmentTypes->map(function ($type) {
                    return [
                        'organization_payroll_adjustment_type_id' => $type->organization_payroll_adjustment_type_id,
                        'adjustment_type_name' => $type->adjustment_type_name ?? '',
                        'adjustment_direction' => $type->adjustment_direction ?? '',
                        'description' => $type->description ?? '',
                        'is_active' => $type->is_active ?? false,
                    ];
                });
                return response()->json($mappedTypes);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = PayrollAdjustmentType::where('organization_id', $org_id);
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
            return response()->json([
                'message' => 'Payroll Adjustment Type  fetched successfully',
                'payroll' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching payroll adjustment types: ' . $e->getMessage());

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
                'adjustment_type_name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_adjustment_types', 'adjustment_type_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'adjustment_direction' => 'nullable|in:Earning,Deduction',
                'description' => 'nullable|string|max:1000',
                'is_active' => 'nullable|boolean'
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollAdjustmentType::create($data);

            return response()->json([
                'message' => 'Payroll Adjsutment Type added successfully.',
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
                'organization_payroll_adjustment_type_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_adjustment_type_id' => 'required|integer|exists:organization_payroll_adjustment_types,organization_payroll_adjustment_type_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollAdjustmentType::find($type_id);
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
                'organization_payroll_adjustment_type_id' => $type_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_adjustment_type_id' => 'required|integer|exists:organization_payroll_adjustment_types,organization_payroll_adjustment_type_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'adjustment_type_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_adjustment_types', '	adjustment_type_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        })
                        ->ignore($type_id, 'organization_payroll_adjustment_type_id'),
                ],

                'adjustment_direction' => 'nullable|in:Earning,Deduction',
                'description' => 'nullable|string|max:1000',
                'is_active' => 'nullable|boolean'
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = LoanTypes::find($type_id);
            $payroll->update($request->only([
                'adjustment_direction',
                'adjustment_type_name',
                'description',
                'is_active'

            ]));
            return response()->json([
                'message' => 'Payroll Adjustment type Updated Successfully.',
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
                'organization_payroll_adjustment_type_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_adjustment_type_id' => 'required|integer|exists:organization_payroll_adjustment_types,organization_payroll_adjustment_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollAdjustmentType::find($type_id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll adjustment type  Deleted Successfully'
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
                'module_id'       => 'payroll_adjustment_types',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_adjustment_type_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'payroll_adjustment_types');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                Log::error('Metadata engine failed for payroll adjustment types', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $adjustmentTypes = PayrollAdjustmentType::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($adjustmentTypes)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch payroll adjustment types data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($adjustmentTypes), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $adjustmentTypes = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($adjustmentTypes), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            Log::info('Payroll adjustment types before formatting', [
                'total_adjustment_types' => count($adjustmentTypes),
                'org_id' => $org_id
            ]);

            if (empty($adjustmentTypes)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
            }

                $formattedAdjustmentTypes = collect($adjustmentTypes)->map(function ($adjustmentType) {
                $adjustmentTypeArray = is_array($adjustmentType) ? $adjustmentType : (array) $adjustmentType;
                return [
                    'organization_payroll_adjustment_type_id' => $adjustmentTypeArray['organization_payroll_adjustment_type_id'] ?? '',
                    'adjustment_type_name' => $adjustmentTypeArray['adjustment_type_name'] ?? '',
                    'adjustment_direction' => $adjustmentTypeArray['adjustment_direction'] ?? '',
                    'description' => $adjustmentTypeArray['description'] ?? '',
                    'is_active' => $adjustmentTypeArray['is_active'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedAdjustmentTypes,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Server Error',
                'error' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }

}


