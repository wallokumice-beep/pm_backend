<?php
namespace App\Http\Controllers\OrganizationController;
use App\Models\EmployeesModel\Employees;
use App\Models\OrganizationModel\OrganizationEmployementStatus;
use App\Models\OrganizationModel\OrganizationEmploymentStages;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class OrganizationEmploymentStagesController extends Controller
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
            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['success' => false, 'messages' => 'Unauthenticated - Invalid organization access'], 401);
            }

            $metadataRequest = new Request([
                'module_id'       => 'organization_employment_stages',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_employment_stage_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_employment_stages');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for employment stages', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $stages = OrganizationEmploymentStages::with('Status')
                    ->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($stages)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch employment stages data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($stages), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $stages = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($stages), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($stages)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            // Fetch employment status data
            $statusIds = collect($stages)->pluck('organization_employment_status_id')->filter()->unique()->toArray();
            $statusMap = [];
            if (!empty($statusIds)) {
                $statusData = DB::table('organization_employment_statuses')
                    ->whereIn('organization_employment_status_id', $statusIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_employment_status_id', 'employment_status_name')
                    ->get()
                    ->keyBy('organization_employment_status_id');
                $statusMap = $statusData->toArray();
            }

            $formattedStages = collect($stages)->map(function ($stage) use ($statusMap) {
                $stageArray = is_array($stage) ? $stage : (array) $stage;
                $statusId = $stageArray['organization_employment_status_id'] ?? null;
                
                $status = $statusId && isset($statusMap[$statusId]) ? (object)$statusMap[$statusId] : null;
                $statusName = $status->employment_status_name ?? '';

                return [
                    'organization_employment_stage_id' => $stageArray['organization_employment_stage_id'],
                    'organization_employment_status_id' => $statusId,
                    'employment_stage_name' => $stageArray['employment_stage_name'] ?? '',
                    'description' => $stageArray['description'] ?? '',
                    'Employment_status' => $statusName,
                    // Include relationships for backward compatibility
                    'status' => $status ? [
                        'employment_status_name' => $statusName
                    ] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedStages,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for employment stages', [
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
            // Check if mode=2 is requested (for PersonalizeDataGrid)
            $mode = $request->input('mode');
            if ($mode == 2) {
                // Delegate to indexWithFilters for filtered data
                return $this->indexWithFilters($request, $org_id);
            }

            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            

            if ($request->input('mode') == 1) {
                $stages = OrganizationEmploymentStages::with('Status')->where('organization_id', $org_id)->get();

                if ($stages->isEmpty()) {
                    return response()->json([
                        'message' => 'Stages not found.'
                    ], 404);
                }
                $mappedStages = $stages->map(function ($dep) {
                    return [
                        'employment_stage_name' => $dep->employment_stage_name ?? '',
                        'description' => $dep->description ?? '',
                        // 'employment_status_name' => $dep->Status->employment_status_name ?? '',

                    ];
                });
                return response()->json($mappedStages);
            }





            $query = OrganizationEmploymentStages::with('Status')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('employment_status_name', 'like', "%{$search}%");

                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'stages' => $data,

            ]);

        } catch (\Exception $e) {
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
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_employment_status_id' => 'required|integer|exists:organization_employment_statuses,organization_employment_status_id',

                'employment_stage_name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_employment_stages', 'employment_stage_name')
                        ->where(fn($query) => $query->where('organization_id', $request->organization_id)),
                ],
                'description' => 'nullable|string',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $status = OrganizationEmploymentStages::create($data);
            return response()->json([
                'message' => 'Organization Employment stages  Added SuccessFully.',
                'status' => $status
            ], 201);
        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $status_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_employment_stage_id' => $status_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_employment_stage_id' => 'required|integer|exists:organization_employment_stages,organization_employment_stage_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $status = OrganizationEmploymentStages::find($status_id);
            $status->load('organization');
            return response()->json([
                'message' => "Orgaization work model  Found",
                'stages' => $status
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function update(Request $request, $org_id, $status_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge([
                'organization_id' => $org_id,
                'organization_employment_stage_id' => $status_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_employment_stage_id' => 'required|integer|exists:organization_employment_stages,organization_employment_stage_id',
                'organization_employment_status_id' => 'required|integer|exists:organization_employment_statuses,organization_employment_status_id',
                'employment_stage_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_employment_stages', 'employment_stage_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        })
                        ->ignore($status_id, 'organization_employment_stage_id'),
                ],
                'description' => 'nullable|string',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $status = OrganizationEmploymentStages::find($status_id);
            $status->update($request->only([
                'employment_stage_name',
                'description',
                'organization_employment_status_id'
            ]));
            return response()->json([
                'message' => 'Organization employment stages updated successfully.',
                'stages' => $status
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $status_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge([
                'organization_id' => $org_id,
                'organization_employment_stage_id' => $status_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_employment_stage_id' => 'required|integer|exists:organization_employment_stages,organization_employment_stage_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $status = OrganizationEmploymentStages::find($status_id);
            $assigned = Employees::where('organization_id', $org_id)
                ->where('organization_employment_stage_id', $status_id)
                ->exists();

            if ($assigned) {
                return response()->json([
                    'message' => 'This Stage is already assigned and cannot be deleted or reassigned.'
                ], 400);

            }
            $status->delete();
            return response()->json([
                'message' => 'Organization Employment Stages Deleted Successfully'
            ], 200); // or just remove 200 — it's the default
        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete Business Unit type because it is linked with other records. Please delete dependent records first.'
                ], 409); // 409 Conflict
            }

            // For other exceptions
            return response()->json([
                'error' => 'Failed to delete ownership type.',
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }
}
