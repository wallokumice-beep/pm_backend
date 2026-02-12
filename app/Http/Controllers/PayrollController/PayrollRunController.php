<?php

namespace App\Http\Controllers\PayrollController;
use App\Http\Controllers\Controller;
use App\Models\PayrollModels\PayrollRun;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PayrollRunController extends Controller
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
                    'module_id'       => 'organization_payroll_runs',
                    'organization_id' => $org_id,
                    'filters'         => [], // No filters for mode=2
                    'page'            => 1,
                    'limit'           => 9999, // Fetch all for personalize-view
                    'sort' => [
                        'field'     => 'organization_payroll_run_id',
                        'direction' => 'asc'
                    ]
                ]);
                $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_runs');
                $metaData = json_decode($metadataResponse->getContent(), true);

                if (isset($metaData['success']) && $metaData['success'] === true) {
                    return response()->json([
                        'success' => true,
                        'data' => $metaData['data'] ?? [],
                        'pagination' => $metaData['pagination'] ?? ['page' => 1, 'limit' => 9999, 'total' => count($metaData['data'] ?? []), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                } else {
                    // Fallback if metadata engine fails for mode=2
                    $runs = PayrollRun::with('PayrollCycle')->where('organization_id', $org_id)->get();
                    return response()->json([
                        'success' => true,
                        'data' => $runs->map(function ($run) {
                            return [
                                'organization_payroll_run_id' => $run->organization_payroll_run_id,
                                'payroll_cycle_name' => $run->PayrollCycle->payroll_cycle_name ?? '',
                                'period_start_date' => $run->period_start_date,
                                'period_end_date' => $run->period_end_date,
                                'status' => $run->status,
                                'remarks' => $run->remarks,
                            ];
                        })->toArray(),
                        'pagination' => ['page' => 1, 'limit' => 9999, 'total' => $runs->count(), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
            }





            // Handle mode=1 for simplified list
            if ($request->input('mode') == 1) {
                $runs = PayrollRun::with('PayrollCycle')->where('organization_id', $org_id)->get();

                if ($runs->isEmpty()) {
                    return response()->json([
                        'message' => 'Payroll runs not found.'
                    ], 404);
                }
                
                $mappedRuns = $runs->map(function ($run) {
                    return [
                        'payroll_cycle_name' => $run->PayrollCycle->payroll_cycle_name ?? '',
                        'period_start_date' => $run->period_start_date ?? '',
                        'period_end_date' => $run->period_end_date ?? '',
                        'status' => $run->status ?? '',
                        'remarks' => $run->remarks ?? '',
                    ];
                });
                return response()->json($mappedRuns);
            }

            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = PayrollRun::with('PayrollCycle')->where('organization_id', $org_id);

            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('period_start_date', 'like', '%' . $search . '%')
                        ->orWhere('period_end_date', 'like', '%' . $search . '%')
                        ->orWhere('status', 'like', '%' . $search . '%')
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
                'message' => 'Payroll Run fetched successfully',
                'payroll' => $statusTypes
            ], 200);

        } catch (\Exception $e) {
            \Log::error('Error fetching payroll runs: ' . $e->getMessage());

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
                'payroll_cycle_id' => 'nullable|integer|exists:organization_payroll_cycles,organization_payroll_cycle_id',
                'period_start_date' => 'required|date',
                'period_end_date' => 'nullable|date|after:period_start_date',
                'status' => 'nullable|in:Pending,Processing,Completed,Approved,Cancelled',
                'remarks' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            PayrollRun::create($data);

            return response()->json([
                'message' => 'Payroll Run created successfully.',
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
                'organization_payroll_run_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_run_id' => 'required|integer|exists:organization_payroll_runs,organization_payroll_run_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
            $payroll = PayrollRun::find($id);
            $payroll->load('PayrollCycle');
            return response()->json([
                'message' => 'Payroll run found',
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
                'organization_payroll_run_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_run_id' => 'required|integer|exists:organization_payroll_runs,organization_payroll_run_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'payroll_cycle_id' => 'nullable|integer|exists:organization_payroll_cycles,organization_payroll_cycle_id',
                'period_start_date' => 'required|date',
                'period_end_date' => 'nullable|date|after:period_start_date',
                'status' => 'nullable|in:Pending,Processing,Completed,Approved,Cancelled',
                'remarks' => 'nullable|string',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollRun::find($id);
            $payroll->update($request->only([
                'organization_entity_id',
                'organization_id',
                'payroll_cycle_id',
                'period_start_date',
                'period_end_date',
                'status',
                'remarks',
            ]));
            return response()->json([
                'message' => 'Payroll run Updated Successfully.',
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
                'organization_payroll_run_id' => $id
            ]);
            $validator = Validator::make($request->all(), [
               'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_payroll_run_id' => 'required|integer|exists:organization_payroll_runs,organization_payroll_run_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $payroll = PayrollRun::find($id);
            $payroll->delete();
            return response()->json([
                'message' => 'payroll run Deleted Successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }



// public function indexWithFilters(Request $request, $org_id)
// {
//     try {
//         $user = Auth::guard('applicationusers')->user();
//         if (!$user) {
//             return response()->json(['success' => false, 'message' => 'Unauthenticated. Please log in.'], 401);
//         }
//         $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
//         if (!in_array((int) $org_id, $organizationIds)) {
//             return response()->json(['success' => false, 'messages' => 'Unauthenticated - Invalid organization access'], 401);
//         }

//         $originalFilters = $request->input('filters', []);

//         $metadataRequest = new Request([
//             'module_id'       => 'organization_payroll_runs',
//             'organization_id' => $org_id,
//             'filters'         => $originalFilters,
//             'page'            => $request->input('page', 1),
//             'limit'           => $request->input('pageSize', 10),
//             'sort' => [
//                 'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_run_id'),
//                 'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
//             ]
//         ]);

//         Log::info('Payroll runs filters request', [
//             'filters' => $request->input('filters', []),
//             'org_id' => $org_id
//         ]);

//         $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_runs');
//         $metaData = json_decode($metadataResponse->getContent(), true);

//         if (!isset($metaData['success']) || $metaData['success'] === false) {
//             Log::error('Metadata engine failed for payroll runs', ['response' => $metaData, 'request' => $metadataRequest->all()]);
//             $runs = PayrollRun::with('PayrollCycle')->where('organization_id', $org_id)
//                 ->limit($request->input('pageSize', 10))
//                 ->get()
//                 ->toArray();
//             if (empty($runs)) {
//                 return response()->json([
//                     'success' => false,
//                     'message' => $metaData['message'] ?? 'Failed to fetch payroll runs data',
//                     'error' => $metaData['error'] ?? 'Unknown error',
//                     'data' => [],
//                     'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
//                 ], 200);
//             }
//             $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($runs), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
//         } else {
//             $runs = $metaData['data'] ?? [];
//             if (!isset($metaData['pagination'])) {
//                 $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($runs), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
//             }
//         }

//         if (empty($runs)) {
//             return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
//         }

//         $formattedRuns = collect($runs)->map(function ($run) {
//             $runArray = is_array($run) ? $run : (array) $run;
//             return [
//                 'organization_payroll_run_id' => $runArray['organization_payroll_run_id'] ?? null,
//                 'organization_id' => $runArray['organization_id'] ?? null,
//                 'payroll_cycle_name'=>$runArray['PayrollCycle']['payroll_cycle_name'] ?? null,
              
//                 'period_start_date' => $runArray['period_start_date'] ?? null,
//                 'period_end_date' => $runArray['period_end_date'] ?? null,
//                 'status' => $runArray['status'] ?? null,
//                 'remarks' => $runArray['remarks'] ?? null,
//             ];
//         });

//         return response()->json([
//             'success' => true,
//             'data' => $formattedRuns,
//             'pagination' => $metaData['pagination'],
//             'filters' => $originalFilters
//         ], 200);
//     } catch (\Exception $e) {
//         return response()->json([
//             'success' => false,
//             'message' => 'Server Error',
//             'error' => $e->getMessage(),
//             'data' => []
//         ], 500);
//     }
// }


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
            'module_id'       => 'organization_payroll_runs',
            'organization_id' => $org_id,
            'filters'         => $originalFilters,
            'page'            => $request->input('page', 1),
            'limit'           => $request->input('pageSize', 10),
            'sort' => [
                'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_payroll_run_id'),
                'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
            ]
        ]);

        Log::info('Payroll runs filters request', [
            'filters' => $request->input('filters', []),
            'org_id' => $org_id
        ]);

        $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_payroll_runs');
        $metaData = json_decode($metadataResponse->getContent(), true);

        if (!isset($metaData['success']) || $metaData['success'] === false) {
            Log::error('Metadata engine failed for payroll runs', ['response' => $metaData, 'request' => $metadataRequest->all()]);
            $runs = PayrollRun::with('PayrollCycle')->where('organization_id', $org_id)
                ->limit($request->input('pageSize', 10))
                ->get()
                ->toArray();
            if (empty($runs)) {
                return response()->json([
                    'success' => false,
                    'message' => $metaData['message'] ?? 'Failed to fetch payroll runs data',
                    'error' => $metaData['error'] ?? 'Unknown error',
                    'data' => [],
                    'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                ], 200);
            }
            $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($runs), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
        } else {
            $runs = $metaData['data'] ?? [];
            if (!isset($metaData['pagination'])) {
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($runs), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            }
        }

        if (empty($runs)) {
            return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $originalFilters], 200);
        }

        // Extract run IDs to fetch cycle names
        $runIds = collect($runs)->pluck('organization_payroll_run_id')->filter()->toArray();
        
        // Fetch cycle names for all runs
        $cycleData = [];
        if (!empty($runIds)) {
            $cycleData = \DB::table('organization_payroll_runs as pr')
                ->leftJoin('organization_payroll_cycles as pc', 'pr.payroll_cycle_id', '=', 'pc.organization_payroll_cycle_id')
                ->whereIn('pr.organization_payroll_run_id', $runIds)
                ->select('pr.organization_payroll_run_id', 'pc.payroll_cycle_name')
                ->get()
                ->pluck('payroll_cycle_name', 'organization_payroll_run_id')
                ->toArray();
        }

        $formattedRuns = collect($runs)->map(function ($run) use ($cycleData) {
            $runArray = is_array($run) ? $run : (array) $run;
            $runId = $runArray['organization_payroll_run_id'] ?? null;
            
            return [
                'organization_payroll_run_id' => $runId,
                'organization_id' => $runArray['organization_id'] ?? null,
                'payroll_cycle_name' => $cycleData[$runId] ?? null,
                'period_start_date' => $runArray['period_start_date'] ?? null,
                'period_end_date' => $runArray['period_end_date'] ?? null,
                'status' => $runArray['status'] ?? null,
                'remarks' => $runArray['remarks'] ?? null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $formattedRuns,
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
