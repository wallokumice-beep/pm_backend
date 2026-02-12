<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollLoanTranscation;
use App\Models\PayrollModels\PayrollPeriod;
use App\Models\PayrollModels\PayrollRun;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Models\PayrollModels\PayrollCycle;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PayrollPeriodController extends Controller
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
                    'module_id'       => 'organization_payroll_periods',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_period_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_periods');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $structures = PayrollPeriod::with('PayrollCycle')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $structures->map(function ($structure) {
                            return [
                                'organization_payroll_period_id' => $structure->organization_payroll_period_id,
                                'payroll_cycle_name' => $structure->PayrollCycle->payroll_cycle_name ?? '',
                                // 'organization_entity_id' => $structure->organization_entity_id,
                                // 'organization_id' => $structure->organization_id,
                                // 'organization_payroll_cycle_id' => $structure->organization_payroll_cycle_id,
                                'period_name' => $structure->period_name,
                                'period_start' => $structure->period_start,
                                'period_end' => $structure->period_end,
                                'period_month' => $structure->period_month,
                                'period_year' => $structure->period_year,
                                'is_closed' => $structure->is_closed,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $structures->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }

            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $periods = PayrollPeriod::with('PayrollCycle')->where('organization_id', $org_id)->get();

                if ($periods->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll periods not found.'
                    ], 404);
                }
                
                $mappedPeriods = $periods->map(function ($period) {
                    return [
                        'organization_payroll_period_id' => $period->organization_payroll_period_id,
                        'period_name' => $period->period_name ?? '',
                        'payroll_cycle' => $period->PayrollCycle->payroll_cycle_name ?? '',
                        'period_start' => $period->period_start ?? '',
                        'period_end' => $period->period_end ?? '',
                        'period_month' => $period->period_month ?? null,
                        'period_year' => $period->period_year ?? null,
                        'is_closed' => $period->is_closed ?? false,
                    ];
                });
                return response()->json($mappedPeriods);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = PayrollPeriod::with('PayrollCycle')->where('organization_id', $org_id);
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('period_name', 'like', '%' . $search . '%')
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
                'message' => 'Payroll Period fetched successfully',
                'payroll_periods' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching payroll periods: ' . $e->getMessage());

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
                'organization_payroll_cycle_id' => 'nullable|integer|exists:organization_payroll_cycles,organization_payroll_cycle_id',
                'period_name' => 'required|string|max:100',
                'period_start' => 'required|date',
                'period_end' => 'nullable|date|after:period_start',
                'period_year' => 'nullable|integer',
                'period_month' => 'nullable|integer',
                'is_closed' => 'nullable|boolean'
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollPeriod::create($data);
            return response()->json([
                'message' => 'Payroll Period created successfully.',
            ], 201);

        } catch (\Exception $e) {
            \Log::error('Error creating payroll loan : ' . $e->getMessage());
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
                'organization_payroll_loan_transaction_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_period_id' => 'required|integer|exists:organization_payroll_periods,organization_payroll_period_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollPeriod::find($id);
            $payroll->load('PayrollCycle');
            return response()->json([
                'message' => 'Payroll cycle found',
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
                'organization_payroll_period_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_period_id' => 'required|integer|exists:organization_payroll_periods,organization_payroll_period_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_payroll_cycle_id' => 'nullable|integer|exists:organization_payroll_cycles,organization_payroll_cycle_id',
                'period_name' => 'required|string|max:100',
                'period_start' => 'required|date',
                'period_end' => 'nullable|date|after:period_start',
                'period_month' => 'nullable|integer',
                'period_year' => 'nullable|integer',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollPeriod::find($id);
            $payroll->update($request->only([
                'organization_entity_id',
                'organization_id',
                'organization_payroll_cycle_id',
                'period_name',
                'period_start',
                'period_end',
                'period_month',
                'period_year',
                'is_closed'

            ]));
            return response()->json([
                'message' => 'Payroll period Updated Successfully.',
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
                'organization_payroll_period_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
               'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_period_id' => 'required|integer|exists:organization_payroll_periods,organization_payroll_period_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollPeriod::find($id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll period Deleted Successfully'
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
                'module_id'       => 'organization_payroll_periods',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_period_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_periods');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                $structures = PayrollPeriod::with('PayrollCycle')->where('organization_id', $org_id)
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
            if (empty($structures)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
            }

            $cycleIds = collect($structures)->pluck('organization_payroll_cycle_id')->filter()->unique()->toArray();
            $cycles = PayrollCycle::whereIn('organization_payroll_cycle_id', $cycleIds)
                ->pluck('payroll_cycle_name', 'organization_payroll_cycle_id')
                ->toArray();


            $formattedStructures = collect($structures)->map(function ($structure) use ($cycles) {
                $structureArray = is_array($structure) ? $structure : (array) $structure;
                $employeeId = $structureArray['organization_person_id'] ?? null;
                $cycleId = $structureArray['organization_payroll_cycle_id'] ?? null;
                
                return [
                    'organization_payroll_period_id' => $structureArray['organization_payroll_period_id'] ?? null,
                    // 'organization_id' => $structureArray['organization_id'] ?? null,
                    // 'organization_entity_id' => $structureArray['organization_entity_id'] ?? null,
                    // 'organization_payroll_cycle_id' => $cycleId,
                    'period_name' => $structureArray['period_name'] ?? '',
                    'period_start' => $structureArray['period_start'] ?? null,
                    'period_end' => $structureArray['period_end'] ?? null,
                    'period_month' => $structureArray['period_month'] ?? null,
                    'period_year' => $structureArray['period_year'] ?? null,
                    'is_closed' => $structureArray['is_closed'] ?? null,
                    'payroll_cycle_name' => $cycles[$cycleId] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedStructures,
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




