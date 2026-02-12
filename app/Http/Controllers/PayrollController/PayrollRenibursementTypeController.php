<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollPeriod;
use App\Models\PayrollModels\PayrollReimbursmentType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PayrollRenibursementTypeController extends Controller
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
                 // Handle mode=2 for PersonalizeDataGrid
                $mode = $request->input('mode');
                if ($mode == 2) {
                    // Delegate to indexWithFilters for filtered data, but without actual filters
                    $metadataRequest = new Request([
                        'module_id'       => 'organization_payroll_reimbursement_types',
                        'organization_id' => $org_id,
                        'filters'         => $request->input('filters', []), // No filters for mode=2
                        'page'            => $request->input('page', 1),
                        'limit'           => $request->input('pageSize', 10),
                        'sort' => [
                            'field'     => 'organization_payroll_reimbursement_type_id',
                            'direction' => 'asc'
                        ]
                    ]);
                    $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_reimbursement_types');
                    $metaData = json_decode($metadataResponse->getContent(), true);
    
                    if (isset($metaData['success']) && $metaData['success'] === true) {
                        return response()->json([
                            'success' => true,
                            'data' => $metaData['data'] ?? [],
                            'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                        ], 200);
                    } else {
                        // Fallback if metadata engine fails for mode=2
                        $reimbursementTypes = PayrollReimbursmentType::where('organization_id', $org_id)->get();
                        return response()->json([
                            'success' => true,
                            'data' => $reimbursementTypes->map(function ($reimbursementType) {
                                return [
                                    'organization_payroll_reimbursement_type_id' => $reimbursementType->organization_payroll_reimbursement_type_id,
                                    'reimbursement_type_name' => $reimbursementType->reimbursement_type_name ?? '',
                                    'description' => $reimbursementType->description ?? '',
                                    'max_amount' => $reimbursementType->max_amount ?? null,
                                    'max_frequency' => $reimbursementType->max_frequency ?? null,
                                    'is_active' => $reimbursementType->is_active ?? null,
                                ];
                            })->toArray(),
                            'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $reimbursementTypes->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                        ], 200);
                    }
                }




            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $reimbursementTypes = PayrollReimbursmentType::where('organization_id', $org_id)->get();

                if ($reimbursementTypes->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll reimbursement types not found.'
                    ], 404);
                }
                
                $mappedTypes = $reimbursementTypes->map(function ($reimbursementType) {
                    return [
                        'organization_payroll_reimbursement_type_id' => $reimbursementType->organization_payroll_reimbursement_type_id,
                        'reimbursement_type_name' => $reimbursementType->reimbursement_type_name ?? '',
                        'description' => $reimbursementType->description ?? '',
                        'max_amount' => $reimbursementType->max_amount ?? null,
                        'max_frequency' => $reimbursementType->max_frequency ?? null,
                        'is_active' => $reimbursementType->is_active ?? null,
                    ];
                });
                return response()->json($mappedTypes);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = PayrollReimbursmentType::where('organization_id', $org_id);
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('reimbursement_type_name', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%');
                });
            }
            if ($perPage === 'all') {
                $reimbursementTypes = $query->get();
                $pagination = [
                    'page' => 1,
                    'limit' => $reimbursementTypes->count(),
                    'total' => $reimbursementTypes->count(),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false,
                ];
            }
            elseif (!empty($perPage) && is_numeric($perPage)) {
                $perPage = (int) $perPage;
                $reimbursementTypes = $query->paginate($perPage, ['*'], 'page', $page);
            
                $pagination = [
                    'page' => $reimbursementTypes->currentPage(),
                    'limit' => $reimbursementTypes->perPage(),
                    'total' => $reimbursementTypes->total(),
                    'totalPages' => $reimbursementTypes->lastPage(),
                    'hasPrev' => $reimbursementTypes->currentPage() > 1,
                    'hasNext' => $reimbursementTypes->hasMorePages(),
                ];
            }
            else {
                $reimbursementTypes = $query->get();
                $pagination = [
                    'page' => 1,
                    'limit' => $reimbursementTypes->count(),
                    'total' => $reimbursementTypes->count(),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false,
                ];
            }
            
            return response()->json([
                'success' => true,
                'data' => $reimbursementTypes instanceof \Illuminate\Pagination\AbstractPaginator
                    ? $reimbursementTypes->items()
                    : $reimbursementTypes,
                'pagination' => $pagination,
                'filters' => $request->input('filters', [])
            ], 200);
            

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Server Error',
                'details' => $e->getMessage(),
                'data' => []
            ], 200);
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
                'reimbursement_type_name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_reimbursement_types', 'reimbursement_type_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'description' => 'nullable|string|max:255',
                'max_amount' => 'nullable|numeric',
                'max_frequency' => 'nullable|in:Monthly,Quarterly,Yearly,NoLimit',
                'is_active' => 'nullable|boolean'
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollReimbursmentType::create($data);
            return response()->json([
                'message' => 'Payroll reimbursment type generated successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating payroll : ' . $e->getMessage());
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
                'organization_payroll_reimbursement_type_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_reimbursement_type_id' => 'required|integer|exists:organization_payroll_reimbursement_types,organization_payroll_reimbursement_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollReimbursmentType::find($id);

            return response()->json([
                'message' => 'Payroll reimbursment found',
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
                'organization_payroll_reimbursement_type_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_reimbursement_type_id' => 'required|integer|exists:organization_payroll_reimbursement_types,organization_payroll_reimbursement_type_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'reimbursement_type_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_reimbursement_types', 'reimbursement_type_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        })
                        ->ignore($id, 'organization_payroll_reimbursement_type_id '),
                ],
                'description' => 'nullable|string|max:255',
                'max_amount' => 'nullable|numeric',
                'max_frequency' => 'nullable|in:Monthly,Quarterly,Yearly,NoLimit',
                'is_active' => 'nullable|boolean'
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollReimbursmentType::find($id);
            $payroll->update($request->only([
                'organization_entity_id',
                'organization_id',
                'reimbursement_type_name',
                'description',
                'max_amount',
                'max_frequency',
                'is_active',
            ]));
            return response()->json([
                'message' => 'Payroll reimbursment Updated Successfully.',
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
                'organization_payroll_reimbursement_type_id ' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                 'organization_payroll_reimbursement_type_id' => 'required|integer|exists:organization_payroll_reimbursement_types,organization_payroll_reimbursement_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollReimbursmentType::find($id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll reinbursment Type Deleted Successfully'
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
                'module_id'       => 'organization_payroll_reimbursement_types',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_reimbursement_type_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

          

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_reimbursement_types');
            $metaData = json_decode($metadataResponse->getContent(), true);

           

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                $reimbursementTypes = PayrollReimbursmentType::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($reimbursementTypes)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch payroll reimbursement types data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($reimbursementTypes), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $reimbursementTypes = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($reimbursementTypes), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

           
            if (empty($reimbursementTypes)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
            }


            $formattedReimbursementTypes = collect($reimbursementTypes)->map(function ($reimbursementType) {

                $row = is_array($reimbursementType)
                    ? $reimbursementType
                    : $reimbursementType->toArray();
            
                return [
                    'organization_payroll_reimbursement_type_id' => $row['organization_payroll_reimbursement_type_id'] ?? '',
                    
                    'reimbursement_type_name'=> $row['reimbursement_type_name'] ?? '',
                    'description'            => $row['description'] ?? '',
                    'max_amount'             => $row['max_amount'] ?? '',
                    'max_frequency'          => $row['max_frequency'] ?? '',
                    'is_active'              => $row['is_active'] ?? '',
                ];
            });
            

            return response()->json([
                'success' => true,
                'data' => $formattedReimbursementTypes,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Server Error',
                'details' => $e->getMessage(),
                'data' => []
            ], 200);
        }
    }







}
