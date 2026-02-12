<?php

namespace App\Http\Controllers\OrganizationController;

use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationWorkShiftType;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OrganizationWorkShiftTypeController extends Controller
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

            $metadataRequest = new Request([
                'module_id'       => 'work_shift_types',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_work_shift_type_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'work_shift_types');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for work_shift_types', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                $query = DB::table('organization_work_shift_types')
                    ->where('organization_id', $org_id);

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    if ($field === 'work_shift_type_name' || stripos($field, 'name') !== false) {
                        $field = 'organization_work_shift_types.work_shift_type_name';
                    } elseif ($field === 'work_shift_type_short_name' || stripos($field, 'short') !== false) {
                        $field = 'organization_work_shift_types.work_shift_type_short_name';
                    } else {
                        $field = 'organization_work_shift_types.' . $field;
                    }

                    if ($operator === 'contains' || $operator === 'like') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value . '%');
                        }
                    } elseif ($operator === 'equals' || $operator === '=') {
                        if (!empty($value)) {
                            $query->where($field, '=', $value);
                        }
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $total = $query->distinct()->count('organization_work_shift_types.organization_work_shift_type_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $types = $query->distinct()
                    ->select('organization_work_shift_types.*')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($types)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch work shift types data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $types = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($types), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($types)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedTypes = collect($types)->map(function ($type) {
                $typeArray = is_array($type) ? $type : (array) $type;

                return [
                    'organization_work_shift_type_id' => $typeArray['organization_work_shift_type_id'],
                    'organization_id' => $typeArray['organization_id'] ?? null,
                    'work_shift_type_name' => $typeArray['work_shift_type_name'] ?? '',
                    'work_shift_type_short_name' => $typeArray['work_shift_type_short_name'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedTypes,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for work_shift_types', [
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

            $query = OrganizationWorkShiftType::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('work_shift_type_name', 'like', "%{$search}%")
                        ->orWhere('work_shift_type_short_name', 'like', "%{$search}%");

                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'workshifttype' => $data,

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
                'work_shift_type_name' => [
                    'required',
                    'string',
                    'max:30',
                    Rule::unique('organization_work_shift_types', 'work_shift_type_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'work_shift_type_short_name' => [
                    'nullable',
                    'string',
                    'max:10',
                    Rule::unique('organization_work_shift_types', 'work_shift_type_short_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
            ]);
            // Return validation errors if any
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $workshift = OrganizationWorkShiftType::create($data);
            return response()->json([
                'message' => 'Organization work shift added successfullly.',
                'workshift' => $workshift
            ], 201);
        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $shift_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            // Merge org_id from route into request for validation
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_type_id' => $shift_type_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_type_id' => 'required|integer|exists:organization_work_shift_types,organization_work_shift_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shifttype = OrganizationWorkShiftType::find($shift_type_id);
            return response()->json([
                'message' => "Orgaization work shift type  found",
                'workshifttype' => $shifttype
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $shift_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_type_id' => $shift_type_id]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_type_id' => 'required|integer|exists:organization_work_shift_types,organization_work_shift_type_id',
                'work_shift_type_name' => [
                    'sometimes',
                    'string',
                    'max:30',
                    Rule::unique('organization_work_shift_types', 'work_shift_type_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        })
                        ->ignore($shift_type_id, 'organization_work_shift_type_id'),
                ],
                'work_shift_type_short_name' => [
                    'sometimes',
                    'string',
                    'max:30',
                    Rule::unique('organization_work_shift_types', 'work_shift_type_short_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        })
                        ->ignore($shift_type_id, 'organization_work_shift_type_id'),
                ],
            ];




            // Run validation
            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shifttype = OrganizationWorkShiftType::find($shift_type_id);
            $shifttype->update($request->only([
                'work_shift_type_name',
                'work_shift_type_short_name'
            ]));

            return response()->json([
                'message' => 'Organization work shift type updated successfully.',
                'workshifttype' => $shifttype
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $shift_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_type_id' => $shift_type_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_type_id' => 'required|integer|exists:organization_work_shift_types,organization_work_shift_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shifttype = OrganizationWorkShiftType::find($shift_type_id);
            $shifttype->delete();
            return response()->json([
                'message' => 'Organization work shift type Deleted Successfully'
            ], 200);

        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                return response()->json([
                    'error' => 'Cannot delete shift type because it is linked with other records. Please delete dependent records first.'
                ], 409); // 409 Conflict
            }
            return response()->json([
                'error' => 'Failed to delete work shift type .',
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }
}
