<?php
namespace App\Http\Controllers\OrganizationController;
use App\Models\OrganizationModel\OrganizationAttendanceBreak;
use App\Models\OrganizationModel\OrganizationWorkShiftBreak;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrganizationWorkShiftBreakController extends Controller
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

            // Transform filter field names to match metadata field_key values
            $filters = $request->input('filters', []);
            $transformedFilters = [];
            foreach ($filters as $filter) {
                $field = $filter['field'] ?? '';
                $value = $filter['value'] ?? '';
                
                // Handle workshift-related fields - check if field name suggests workshift ID but value is a name (not ID)
                $isWorkshiftField = stripos($field, 'workshift') !== false || stripos($field, 'work_shift') !== false;
                $isWorkshiftIdField = stripos($field, 'work_shift_id') !== false || stripos($field, 'work shift id') !== false;
                $isNumericValue = is_numeric($value);
                
                // If field is workshift_id but value is not numeric (it's a name), change to workshift name filter
                if ($isWorkshiftIdField && !$isNumericValue && !empty($value)) {
                    $field = 'workshift'; // Use workshift field_key for name-based filtering
                    $transformedFilters[] = array_merge($filter, ['field' => $field]);
                } elseif ($isWorkshiftField && !$isWorkshiftIdField) {
                    // Map frontend field names to backend metadata field_key values
                    if ($field === 'Workshift' || $field === 'workshift' || stripos($field, 'workshift') !== false) {
                        $field = 'workshift'; // Expected field_key in metadata
                    }
                    $transformedFilters[] = array_merge($filter, ['field' => $field]);
                } elseif (stripos($field, 'attendance_break') !== false || stripos($field, 'attendance break') !== false) {
                    $field = 'attendance_break';
                    $transformedFilters[] = array_merge($filter, ['field' => $field]);
                } else {
                    $transformedFilters[] = $filter; // Keep original filter
                }
            }

            \Log::info('Workshift breaks filters', [
                'original_filters' => $filters,
                'transformed_filters' => $transformedFilters,
                'org_id' => $org_id
            ]);

            $metadataRequest = new Request([
                'module_id'       => 'workshift_breaks',
                'organization_id' => $org_id,
                'filters'         => $transformedFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_work_shift_break_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'workshift_breaks');
            $metaData = json_decode($metadataResponse->getContent(), true);

            \Log::info('Metadata engine response for workshift_breaks', [
                'success' => $metaData['success'] ?? false,
                'data_count' => isset($metaData['data']) ? count($metaData['data']) : 0,
                'has_pagination' => isset($metaData['pagination']),
                'error' => $metaData['error'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for workshift_breaks', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters and joins
                $query = DB::table('organization_work_shift_breaks')
                    ->leftJoin('organization_attendance_breaks', 'organization_work_shift_breaks.organization_attendance_break_id', '=', 'organization_attendance_breaks.organization_attendance_break_id')
                    ->leftJoin('organization_work_shifts', 'organization_work_shift_breaks.organization_work_shift_id', '=', 'organization_work_shifts.organization_work_shift_id')
                    ->where('organization_work_shift_breaks.organization_id', $org_id)
                    ->select('organization_work_shift_breaks.*', 'organization_attendance_breaks.attendance_break_name', 'organization_work_shifts.work_shift_name');

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    // Handle workshift-related fields - check if field name suggests workshift ID but value is a name (not ID)
                    $isWorkshiftField = stripos($field, 'workshift') !== false || stripos($field, 'work_shift') !== false;
                    $isWorkshiftIdField = stripos($field, 'work_shift_id') !== false || stripos($field, 'work shift id') !== false;
                    $isNumericValue = is_numeric($value);
                    
                    // If field is workshift_id but value is not numeric (it's a name), filter by workshift name instead
                    if ($isWorkshiftIdField && !$isNumericValue && !empty($value)) {
                        $field = 'organization_work_shifts.work_shift_name';
                    } elseif ($isWorkshiftField && !$isWorkshiftIdField) {
                        // Map frontend field names to backend fields for workshift name
                        $field = 'organization_work_shifts.work_shift_name';
                    } elseif ($field === 'workshift' || $field === 'Workshift') {
                        // Handle when metadata engine uses 'workshift' as field_key
                        $field = 'organization_work_shifts.work_shift_name';
                    } elseif (stripos($field, 'attendance_break') !== false || stripos($field, 'attendance break') !== false) {
                        $field = 'organization_attendance_breaks.attendance_break_name';
                    } elseif ($isWorkshiftIdField && $isNumericValue) {
                        // If it's actually a workshift ID (numeric), filter by ID
                        $field = 'organization_work_shift_breaks.organization_work_shift_id';
                    } else {
                        $field = 'organization_work_shift_breaks.' . $field;
                    }

                    // Handle different operators
                    if ($operator === 'contains' || $operator === 'like') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value . '%');
                        }
                    } elseif ($operator === 'equals' || $operator === '=') {
                        if (!empty($value)) {
                            $query->where($field, '=', $value);
                        }
                    } elseif ($operator === 'not_equals' || $operator === '!=') {
                        if (!empty($value)) {
                            $query->where($field, '!=', $value);
                        }
                    } elseif ($operator === 'starts_with') {
                        if (!empty($value)) {
                            $query->where($field, 'like', $value . '%');
                        }
                    } elseif ($operator === 'ends_with') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value);
                        }
                    } elseif ($operator === 'is_empty' || $operator === 'is_null') {
                        $query->whereNull($field);
                    } elseif ($operator === 'is_not_empty' || $operator === 'is_not_null') {
                        $query->whereNotNull($field);
                    } elseif ($operator === 'greater_than' || $operator === '>') {
                        if (!empty($value)) {
                            $query->where($field, '>', $value);
                        }
                    } elseif ($operator === 'less_than' || $operator === '<') {
                        if (!empty($value)) {
                            $query->where($field, '<', $value);
                        }
                    } elseif ($operator === 'greater_than_or_equal' || $operator === '>=') {
                        if (!empty($value)) {
                            $query->where($field, '>=', $value);
                        }
                    } elseif ($operator === 'less_than_or_equal' || $operator === '<=') {
                        if (!empty($value)) {
                            $query->where($field, '<=', $value);
                        }
                    } elseif ($operator === 'between') {
                        if (is_array($value) && count($value) === 2) {
                            $query->whereBetween($field, $value);
                        }
                    } elseif ($operator === 'not_between') {
                        if (is_array($value) && count($value) === 2) {
                            $query->whereNotBetween($field, $value);
                        }
                    } elseif ($operator === 'in') {
                        if (is_array($value) && !empty($value)) {
                            $query->whereIn($field, $value);
                        }
                    } elseif ($operator === 'not_in') {
                        if (is_array($value) && !empty($value)) {
                            $query->whereNotIn($field, $value);
                        }
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                
                // Get total count before pagination
                $totalQuery = clone $query;
                $total = $totalQuery->distinct()->count('organization_work_shift_breaks.organization_work_shift_break_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $breaks = $query->distinct()
                    ->select('organization_work_shift_breaks.*', 'organization_attendance_breaks.attendance_break_name', 'organization_work_shifts.work_shift_name')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($breaks)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch workshift breaks data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $breaks = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($breaks), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($breaks)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedBreaks = collect($breaks)->map(function ($break) {
                $breakArray = is_array($break) ? $break : (array) $break;

                return [
                    'organization_work_shift_break_id' => $breakArray['organization_work_shift_break_id'],
                    'organization_id' => $breakArray['organization_id'] ?? null,
                    'organization_work_shift_id' => $breakArray['organization_work_shift_id'] ?? null,
                    'organization_attendance_break_id' => $breakArray['organization_attendance_break_id'] ?? null,
                    'attendance_break' => ($breakArray['attendance_break_name']) ? [
                        'attendance_break_name' => $breakArray['attendance_break_name']
                    ] : null,
                    'workshift' => ($breakArray['work_shift_name']) ? [
                        'work_shift_name' => $breakArray['work_shift_name']
                    ] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedBreaks,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for workshift_breaks', [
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
            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $query = OrganizationWorkShiftBreak::with('AttendanceBreak','workshift')->where('organization_id', $org_id);
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('attendance_break_name', 'like', '%' . $search . '%')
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
                'message' => 'Organization WorkShift Break fetched successfully',
                'workshiftbreak' => $statusTypes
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
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_work_shift_id' => 'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
                'organization_attendance_break_id' => 'nullable|integer|exists:organization_attendance_breaks,organization_attendance_break_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $WorkshiftBreaks = OrganizationWorkShiftBreak::create(array_merge(['organization_id' => $org_id], $data));
            return response()->json([
                'message' => 'Workshift break Added SuccessFully.',
                'WorkshiftBreaks' => $WorkshiftBreaks
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }



    public function show(Request $request, $org_id, $shift_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_break_id' => $shift_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_break_id' => 'required|integer|exists:organization_work_shift_breaks,organization_work_shift_break_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $workshiftbreak = OrganizationWorkShiftBreak::find($shift_id);
            $workshiftbreak->load('AttendanceBreak','workshift');
            return response()->json([
                'Workshiftbreak' => $workshiftbreak
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    // update the orgaization 
    public function update(Request $request, $org_id, $shift_id)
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
                'organization_work_shift_break_id' => $shift_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_break_id' => 'required|integer|exists:organization_work_shift_breaks,organization_work_shift_break_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_work_shift_id' => 'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
                'organization_attendance_break_id' => 'nullable|integer|exists:organization_attendance_breaks,organization_attendance_break_id',

            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $workshiftbreak = OrganizationWorkShiftBreak::find($shift_id);
            $workshiftbreak->update($request->only([
                'organization_attendance_break_id',
                'organization_work_shift_id',
            ]));

            return response()->json([
                'message' => 'Organization Workshift Break updated successfully.',
                'workshiftbreak' => $workshiftbreak
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    // delete the orgaization  
    public function destroy(Request $request, $org_id, $shift_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_break_id' => $shift_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
              'organization_work_shift_break_id' => 'required|integer|exists:organization_work_shift_breaks,organization_work_shift_break_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $workshiftbreak = OrganizationWorkShiftBreak::find($shift_id);
            $workshiftbreak->delete();
            return response()->json([
                'message' => 'Workshift Break Deleted Successfully'
            ], 200);


        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
