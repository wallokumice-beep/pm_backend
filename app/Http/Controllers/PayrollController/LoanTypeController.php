<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\LoanTypes;
use App\Models\PayrollModels\PayrollAdvances;
use Illuminate\Http\Request;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class LoanTypeController extends Controller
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
                'module_id'       => 'organization_payroll_loan_types',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_loan_type_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            Log::info('Payroll loan types filters request', [
                'filters' => $request->input('filters', []),
                'org_id' => $org_id
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_loan_types');
            $metaData = json_decode($metadataResponse->getContent(), true);

            Log::info('Payroll loan types metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                Log::error('Metadata engine failed for payroll loan types', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $loanTypes = LoanTypes::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($loanTypes)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch payroll loan types data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($loanTypes), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $loanTypes = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($loanTypes), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            Log::info('Payroll loan types before formatting', [
                'total_loan_types' => count($loanTypes),
                'org_id' => $org_id
            ]);

            if (empty($loanTypes)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
            }

                $formattedLoanTypes = collect($loanTypes)->map(function ($loanType) {
                $loanTypeArray = is_array($loanType) ? $loanType : (array) $loanType;
                return [
                    'organization_payroll_loan_type_id' => $loanTypeArray['organization_payroll_loan_type_id'] ?? null,
                    'organization_id' => $loanTypeArray['organization_id'] ?? null,
                    'organization_entity_id' => $loanTypeArray['organization_entity_id'] ?? null,
                    'loan_type_name' => $loanTypeArray['loan_type_name'] ?? '',
                    'description' => $loanTypeArray['description'] ?? '',
                    'max_amount' => $loanTypeArray['max_amount'] ?? null,
                    'max_installments' => $loanTypeArray['max_installments'] ?? null,
                    'interest_rate' => $loanTypeArray['interest_rate'] ?? null,
                    'is_active' => $loanTypeArray['is_active'] ?? null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedLoanTypes,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters
            ], 200);
        } catch (\Exception $e) {
               Log::error('Error in indexWithFilters for payroll loan types', [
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

            if ($request->input('mode') == 2) {
                // Delegate to indexWithFilters for filtered data, but without actual filters
                $metadataRequest = new Request([
                    'module_id'       => 'organization_payroll_loan_types',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_loan_type_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_loan_types');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $loanTypes = LoanTypes::where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $loanTypes->map(function ($loanType) {
                            return [
                                'organization_payroll_loan_type_id' => $loanType->organization_payroll_loan_type_id,
                                'loan_type_name' => $loanType->loan_type_name ?? '',
                                'description' => $loanType->description ?? '',
                                'max_amount' => $loanType->max_amount ?? null,
                                'max_installments' => $loanType->max_installments ?? null,
                                'interest_rate' => $loanType->interest_rate ?? null,
                                
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $loanTypes->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            // Handle mode=1 for simplified list






            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $loanTypes = LoanTypes::where('organization_id', $org_id)->get();

                if ($loanTypes->isEmpty()) {
                    return response()->json([
                        'message' => 'Loan types not found.'
                    ], 404);
                }
                
                $mappedLoanTypes = $loanTypes->map(function ($loanType) {
                    return [
                        'loan_type_name' => $loanType->loan_type_name ?? '',
                        'description' => $loanType->description ?? '',
                        'max_amount' => $loanType->max_amount ?? null,
                        'max_installments' => $loanType->max_installments ?? null,
                        'interest_rate' => $loanType->interest_rate ?? null,
                        'is_active' => $loanType->is_active ?? false,
                    ];
                });
                return response()->json($mappedLoanTypes);
            }


            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = LoanTypes::where('organization_id', $org_id);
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
                'message' => 'Payroll Loan Types fetched successfully',
                'payroll' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            Log::error('Error fetching payroll loan types: ' . $e->getMessage());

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
                'loan_type_name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_loan_types', 'loan_type_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'max_amount' => 'nullable|integer',
                'max_installments' => 'nullable|numeric',
                'interest_rate' => 'nullable|numeric',
                'description' => 'nullable|string|max:1000',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            LoanTypes::create($data);

            return response()->json([
                'message' => 'Payroll LoanTypes added successfully.',
            ], 201);

        } catch (\Exception $e) {
            Log::error('Error creating payroll loan types : ' . $e->getMessage());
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
                'organization_payroll_loan_type_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_loan_type_id' => 'required|integer|exists:organization_payroll_loan_types,organization_payroll_loan_type_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = LoanTypes::find($type_id);
            return response()->json([
                'message' => 'Payroll type found',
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
                'organization_payroll_loan_type_id' => $type_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_loan_type_id' => 'required|integer|exists:organization_payroll_loan_types,organization_payroll_loan_type_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'loan_type_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_loan_types', 'loan_type_name')->ignore($type_id, 'organization_payroll_loan_type_id')
                ],
                'max_amount' => 'nullable|integer',
                'max_installments' => 'nullable|numeric',
                'interest_rate' => 'nullable|numeric',
                'description' => 'nullable|string|max:1000',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = LoanTypes::find($type_id);
            $payroll->update($request->only([
                'organization_entity_id',
                'organization_id',
                'loan_type_name',
                'description',
                'max_amount',
                'max_installments',
                'daily_salary_amount',
                'interest_rate',
                'is_active',
            ]));
            return response()->json([
                'message' => 'Payroll Loan Type Updated Successfully.',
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
                'organization_payroll_loan_type_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
               'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_loan_type_id' => 'required|integer|exists:organization_payroll_loan_types,organization_payroll_loan_type_id',
                
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = LoanTypes::find($type_id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll Loan Types Deleted Successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


}
