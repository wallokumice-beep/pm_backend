<?php

namespace App\Http\Controllers\OrganizationController;
use App\Models\OrganizationModel\OrganizationWorkshiftRotationDays;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\SystemMetaDataModels\SystemModule;
use App\Models\SystemMetaDataModels\SystemMetaData;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class OrganizationWorkshiftRotationDaysController extends Controller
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

            // Log database metadata configuration for debugging
            $moduleRecord = SystemModule::where('module_name', 'organization_work_shift_rotation_days')->first();
            $metadataRecords = SystemMetaData::where(function($q) use ($moduleRecord) {
                    $q->where('module_name', 'organization_work_shift_rotation_days');
                    if ($moduleRecord) {
                        $q->orWhere('module_id', $moduleRecord->module_id);
                    }
                })
                ->get();
            
            \Log::info('Database metadata configuration for organization_work_shift_rotation_days', [
                'module_record' => $moduleRecord ? [
                    'module_id' => $moduleRecord->module_id,
                    'module_name' => $moduleRecord->module_name,
                    'base_table_name' => $moduleRecord->base_table_name,
                    'is_active' => $moduleRecord->is_active,
                ] : null,
                'metadata_count' => $metadataRecords->count(),
                'metadata_fields' => $metadataRecords->map(function($meta) {
                    return [
                        'metadata_id' => $meta->metadata_id,
                        'field_key' => $meta->field_key,
                        'label' => $meta->label,
                        'table_name' => $meta->table_name,
                        'column_name' => $meta->column_name,
                        'field_type' => $meta->field_type,
                        'fk_table' => $meta->fk_table,
                        'fk_key_column' => $meta->fk_key_column,
                        'fk_label_column' => $meta->fk_label_column,
                        'join_path_id' => $meta->join_path_id,
                        'is_filterable' => $meta->is_filterable,
                        'is_display_field' => $meta->is_display_field,
                    ];
                })->toArray()
            ]);

            $originalFilters = $request->input('filters', []);
            
            \Log::info('Original filters received in controller', [
                'filters' => $originalFilters,
                'filters_count' => count($originalFilters),
                'filters_detail' => array_map(function($f) {
                    return [
                        'field' => $f['field'] ?? null,
                        'operator' => $f['operator'] ?? null,
                        'value' => $f['value'] ?? null,
                        'value_type' => gettype($f['value'] ?? null)
                    ];
                }, $originalFilters)
            ]);

            $metadataRequest = new Request([
                'module_id'       => 'organization_work_shift_rotation_days',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_work_shift_rotation_day_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_work_shift_rotation_days');
            $metaData = json_decode($metadataResponse->getContent(), true);

            \Log::info('Workshift rotation days metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null,
                'filters_sent' => $originalFilters,
                'filters_returned' => $metaData['filters'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for workshift rotation days', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $rotationDays = OrganizationWorkshiftRotationDays::with(['WorkshiftPattern', 'workshift'])
                    ->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($rotationDays)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch workshift rotation days data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($rotationDays), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $rotationDays = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($rotationDays), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($rotationDays)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            // Fetch workshift and pattern data
            $workshiftIds = collect($rotationDays)->pluck('organization_work_shift_id')->filter()->unique()->toArray();
            $patternIds = collect($rotationDays)->pluck('organization_work_shift_rotation_pattern_id')->filter()->unique()->toArray();

            $workshiftMap = [];
            $patternMap = [];

            if (!empty($workshiftIds)) {
                $workshiftData = DB::table('organization_work_shifts')
                    ->whereIn('organization_work_shift_id', $workshiftIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_work_shift_id', 'work_shift_name')
                    ->get()
                    ->keyBy('organization_work_shift_id');
                $workshiftMap = $workshiftData->toArray();
            }

            if (!empty($patternIds)) {
                $patternData = DB::table('organization_work_shift_rotation_patterns')
                    ->whereIn('organization_work_shift_rotation_pattern_id', $patternIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_work_shift_rotation_pattern_id', 'pattern_name')
                    ->get()
                    ->keyBy('organization_work_shift_rotation_pattern_id');
                $patternMap = $patternData->toArray();
            }

            $formattedRotationDays = collect($rotationDays)->map(function ($rotationDay) use ($workshiftMap, $patternMap) {
                $rotationDayArray = is_array($rotationDay) ? $rotationDay : (array) $rotationDay;
                $workshiftId = $rotationDayArray['organization_work_shift_id'] ?? null;
                $patternId = $rotationDayArray['organization_work_shift_rotation_pattern_id'] ?? null;

                $workshift = $workshiftId && isset($workshiftMap[$workshiftId]) ? (object)$workshiftMap[$workshiftId] : null;
                $pattern = $patternId && isset($patternMap[$patternId]) ? (object)$patternMap[$patternId] : null;

                $workshiftName = $workshift->work_shift_name ?? '';
                $patternName = $pattern->pattern_name ?? '';

                return [
                    'organization_work_shift_rotation_day_id' => $rotationDayArray['organization_work_shift_rotation_day_id'],
                    'organization_work_shift_id' => $workshiftId,
                    'organization_work_shift_rotation_pattern_id' => $patternId,
                    'day_number' => $rotationDayArray['day_number'] ?? null,
                    'is_off_day' => $rotationDayArray['is_off_day'] ?? false,
                    'workshift' => $workshiftName,
                    'workshift_pattern' => $patternName,
                    // Include relationships for backward compatibility
                    'workshift_obj' => $workshift ? [
                        'work_shift_name' => $workshiftName
                    ] : null,
                    'workshift_pattern_obj' => $pattern ? [
                        'pattern_name' => $patternName
                    ] : null,
                ];
            });

            \Log::info('Workshift rotation days after formatting', [
                'total_formatted' => $formattedRotationDays->count(),
                'pagination' => $metaData['pagination']
            ]);

            \Log::info('Returning response with filters', [
                'original_filters' => $originalFilters,
                'returning_filters' => $originalFilters
            ]);

            return response()->json([
                'success' => true,
                'data' => $formattedRotationDays,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters  // Return original filters, not modified ones
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for workshift rotation days', [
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
                $workshift = OrganizationWorkshiftRotationDays::with('WorkshiftPattern', 'workshift')->where('organization_id', $org_id)->get();

                if ($workshift->isEmpty()) {
                    return response()->json([
                        'message' => 'workshift not found.'
                    ], 404);
                }
                $mappedWorkshift = $workshift->map(function ($dep) {
                    return [
                        'work_shift_rotation_pattern'=>$dep->WorkshiftPattern->pattern_name ?? '',
                        'day_number' => $dep->day_number  ?? '',
                        'work_shift' => $dep->workshift->work_shift_name ?? '',
                        'is_off_day' => $dep->is_off_day ?? '',
                    ];
                });
                return response()->json($mappedWorkshift);
            }

            $query = OrganizationWorkshiftRotationDays::with(['WorkshiftPattern', 'workshift'])->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('work_shift_name', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'rotationDays' => $data,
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
                'organization_work_shift_rotation_pattern_id' => 'required|integer|exists:organization_work_shift_rotation_patterns,organization_work_shift_rotation_pattern_id',
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id',
                'day_number' => 'nullable|integer|min:1|max:366',
                'is_off_day' => 'nullable|integer|min:0|max:365',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            OrganizationWorkshiftRotationDays::create($data);
            return response()->json([
                'message' => 'Organization workshift Rotation Days added successfullly.',
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $rotation_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_rotation_day_id' => $rotation_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_rotation_day_id' => 'required|integer|exists:organization_work_shift_rotation_days,organization_work_shift_rotation_day_id'
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $rotationDays = OrganizationWorkshiftRotationDays::find($rotation_id);
            return response()->json($rotationDays);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $rotaton_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_rotation_day_id' => $rotaton_id]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_rotation_day_id' => 'required|integer|exists:organization_work_shift_rotation_days,organization_work_shift_rotation_day_id',
                'organization_work_shift_rotation_pattern_id' => 'required|integer|exists:organization_work_shift_rotation_patterns,organization_work_shift_rotation_pattern_id',
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id',
                'day_number' => 'nullable|integer|min:1|max:366',
                'is_off_day' => 'nullable|boolean',
            ];

            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $rotationDays = OrganizationWorkshiftRotationDays::find($rotaton_id);
            $rotationDays->update($request->only([
                'organization_work_shift_rotation_pattern_id',
                'organization_work_shift_id',
                'day_number',
                'is_off_day',
            ]));
            return response()->json([
                'message' => 'Organization workshift Rotation Days  updated successfully.',
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $rotation_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_rotation_day_id' => $rotation_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_rotation_day_id' => 'required|integer|exists:organization_work_shift_rotation_days,organization_work_shift_rotation_day_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shiftRotation = OrganizationWorkshiftRotationDays::find($rotation_id);
            $shiftRotation->delete();
            return response()->json([
                'message' => 'Organization workshift rotation Deleted Successfully'
            ], 200); 

        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete shifttype rotation days because it is linked with other records. Please delete dependent records first.'
                ], 409); 
            }
            return response()->json([
                'error' => 'Failed to delete work shift .',
                'exception' => $e->getMessage() 
            ], 500);
        }
    }

}
