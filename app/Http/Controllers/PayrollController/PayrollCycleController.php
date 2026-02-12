<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\PayrollModels\PayrollComponentTypes;
use App\Models\PayrollModels\PayrollCycle;
use App\Models\PayrollModels\PayrollRun;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PayrollCycleController extends Controller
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

            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $cycles = PayrollCycle::where('organization_id', $org_id)->get();

                if ($cycles->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll cycles not found.'
                    ], 404);
                }
                
                $mappedCycles = $cycles->map(function ($cycle) {
                    return [
                        'payroll_cycle_name' => $cycle->payroll_cycle_name ?? '',
                        'pay_frequency' => $cycle->pay_frequency ?? '',
                        'week_start_day' => $cycle->week_start_day ?? '',
                        'monthly_period_start_day' => $cycle->monthly_period_start_day ?? '',
                        'description' => $cycle->description ?? '',
                    ];
                });
                return response()->json($mappedCycles);
            }

            // Handle mode=2 for PersonalizeDataGrid
            if ($request->input('mode') == 2) {
                // Delegate to indexWithFilters for filtered data, but without actual filters
                $metadataRequest = new Request([
                    'module_id'       => 'organization_payroll_cycles',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_cycle_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_cycles');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $cycles = PayrollCycle::where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $cycles->map(function ($cycle) {
                            return [
                                'organization_payroll_cycle_id' => $cycle->organization_payroll_cycle_id,
                                'payroll_cycle_name' => $cycle->payroll_cycle_name,
                                'pay_frequency' => $cycle->pay_frequency,
                                'week_start_day' => $cycle->week_start_day,
                                'monthly_period_start_day' => $cycle->monthly_period_start_day,
                                'description' => $cycle->description,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $cycles->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');

            $query = PayrollCycle::where('organization_id', $org_id);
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
                'message' => 'Payroll cycle fetched successfully',
                'payroll' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching payroll run : ' . $e->getMessage());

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

            $metadataRequest = new Request([
                'module_id'       => 'organization_payroll_cycles',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_cycle_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            Log::info('Payroll cycle filters request', [
                'filters' => $request->input('filters', []),
                'org_id' => $org_id
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_cycles');
            $metaData = json_decode($metadataResponse->getContent(), true);

            Log::info('Payroll cycle metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                Log::error('Metadata engine failed for payroll cycles', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $cycles = PayrollCycle::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($cycles)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch payroll cycles data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($cycles), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $cycles = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($cycles), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            Log::info('Payroll cycles before formatting', [
                'total_cycles' => count($cycles),
                'org_id' => $org_id
            ]);

            if (empty($cycles)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedCycles = collect($cycles)->map(function ($cycle) {
                $cycleArray = is_array($cycle) ? $cycle : (array) $cycle;
                return [
                    'organization_payroll_cycle_id' => $cycleArray['organization_payroll_cycle_id'] ?? null,
                    'organization_id' => $cycleArray['organization_id'] ?? null,
                    'organization_entity_id' => $cycleArray['organization_entity_id'] ?? null,
                    'payroll_cycle_name' => $cycleArray['payroll_cycle_name'] ?? '',
                    'pay_frequency' => $cycleArray['pay_frequency'] ?? '',
                    'week_start_day' => $cycleArray['week_start_day'] ?? null,
                    'monthly_period_start_day' => $cycleArray['monthly_period_start_day'] ?? null,
                    'description' => $cycleArray['description'] ?? '',
                ];
            });

            Log::info('Payroll cycles after formatting', [
                'total_formatted' => $formattedCycles->count(),
                'pagination' => $metaData['pagination']
            ]);

            return response()->json([
                'success' => true,
                'data' => $formattedCycles,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error in indexWithFilters for payroll cycles', [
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
                'payroll_cycle_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = PayrollCycle::where('organization_id', $org_id)
                            ->where('payroll_cycle_name', $value)
                            ->exists();
                        if ($exists) {
                            $fail('cycle name is already exists.');
                        }
                    }
                ],
                'week_start_day' => 'required|in:Mon,Tue,Wed,Thu,Fri,Sat,Sun',
                'pay_frequency' => 'required|in:Monthly,SemiMonthly,BiWeekly,Weekly,Daily',
                'monthly_period_start_day' => 'required|integer|min:1|max:31',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollCycle::create($data);
            return response()->json([
                'message' => 'Payroll Cycle added successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating payroll run: ' . $e->getMessage());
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
                'organization_payroll_cycle_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_cycle_id' => 'required|integer|exists:organization_payroll_cycles,organization_payroll_cycle_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payrollcycle = PayrollCycle::find($id);
            return response()->json([
                'message' => 'Payroll cycle found',
                'payroll' => $payrollcycle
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
                'organization_payroll_cycle_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'payroll_cycle_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_payroll_cycles', 'payroll_cycle_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        })
                        ->ignore($id, 'organization_payroll_cycle_id'),
                ],
                'week_start_day' => 'nullable|in:Mon,Tue,Wed,Thu,Fri,Sat,Sun',
                'pay_frequency' => 'nullable|in:Monthly,SemiMonthly,BiWeekly,Weekly,Daily',
                'monthly_period_start_day' => 'nullable|integer|min:1|max:31',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payrollcycle = PayrollCycle::find($id);
            $payrollcycle->update($request->only([
                'pay_frequency',
                'week_start_day',
                'monthly_period_start_day',
                'payroll_cycle_name'
            ]));
            return response()->json([
                'message' => 'Payroll cycle  Updated Successfully.',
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
                'organization_payroll_cycle_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_cycle_id' => 'required|integer|exists:organization_payroll_cycles,organization_payroll_cycle_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payrollcycle = PayrollCycle::find($id);
            $payrollcycle->delete();
            return response()->json([
                'message' => 'Payroll cycle Deleted Successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

}
