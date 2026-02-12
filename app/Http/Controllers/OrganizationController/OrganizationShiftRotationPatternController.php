<?php

namespace App\Http\Controllers\OrganizationController;
use App\Models\OrganizationModel\OrganizationShiftRotationPattern;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\SystemMetaDataModels\SystemModule;
use App\Models\SystemMetaDataModels\SystemMetaData;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class OrganizationShiftRotationPatternController extends Controller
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
            $moduleRecord = SystemModule::where('module_name', 'organization_work_shift_rotation_patterns')->first();
            $metadataRecords = SystemMetaData::where(function($q) use ($moduleRecord) {
                    $q->where('module_name', 'organization_work_shift_rotation_patterns');
                    if ($moduleRecord) {
                        $q->orWhere('module_id', $moduleRecord->module_id);
                    }
                })
                ->get();
            
            \Log::info('Database metadata configuration for organization_work_shift_rotation_patterns', [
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
                'module_id'       => 'organization_work_shift_rotation_patterns',
                'organization_id' => $org_id,
                'filters'         => $originalFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_work_shift_rotation_pattern_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_work_shift_rotation_patterns');
            $metaData = json_decode($metadataResponse->getContent(), true);

            \Log::info('Shift rotation patterns metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null,
                'filters_sent' => $request->input('filters', []),
                'filters_returned' => $metaData['filters'] ?? null,
                'request_body' => $request->all()
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for shift rotation patterns', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $patterns = OrganizationShiftRotationPattern::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($patterns)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch shift rotation patterns data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($patterns), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $patterns = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($patterns), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($patterns)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            \Log::info('Shift rotation patterns before formatting', [
                'total_patterns' => count($patterns),
                'org_id' => $org_id
            ]);

            $formattedPatterns = collect($patterns)->map(function ($pattern) {
                $patternArray = is_array($pattern) ? $pattern : (array) $pattern;

                return [
                    'organization_work_shift_rotation_pattern_id' => $patternArray['organization_work_shift_rotation_pattern_id'],
                    'pattern_name' => $patternArray['pattern_name'] ?? '',
                    'cycle_days' => $patternArray['cycle_days'] ?? null,
                    'description' => $patternArray['description'] ?? '',
                ];
            });

            \Log::info('Shift rotation patterns after formatting', [
                'total_formatted' => $formattedPatterns->count(),
                'pagination' => $metaData['pagination']
            ]);

            \Log::info('Returning response with filters', [
                'original_filters' => $originalFilters,
                'returning_filters' => $originalFilters
            ]);
            
            return response()->json([
                'success' => true,
                'data' => $formattedPatterns,
                'pagination' => $metaData['pagination'],
                'filters' => $originalFilters  // Return original filters, not modified ones
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for shift rotation patterns', [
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
                $pattern = OrganizationShiftRotationPattern::where('organization_id', $org_id)->get();
                if ($pattern->isEmpty()) {
                    return response()->json([
                        'message' => 'Pattern not found.'
                    ], 404);
                }
                $mappedPattern = $pattern->map(function ($dep) {
                    return [
                        'pattern_name'=>$dep->pattern_name,
                        'cycle_days' => $dep->cycle_days ?? '',
                        'description' => $dep->description ?? '',
                    
                    ];
                });
                return response()->json($mappedPattern);
            }

            $query = OrganizationShiftRotationPattern::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('pattern_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'shiftPattern' => $data,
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
                'cycle_days' => 'nullable|integer|min:1|max:31',
                'pattern_name' => 'nullable|string|string|max:100',
                 'description' => 'nullable|string|string|max:255'

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            OrganizationShiftRotationPattern::create($data);
            return response()->json([
                'message' => 'shift Rotation Pattern  added successfullly.',
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $pattern_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_rotation_pattern_id' => $pattern_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_rotation_pattern_id' => 'required|integer|exists:organization_work_shift_rotation_patterns,organization_work_shift_rotation_pattern_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $patterns = OrganizationShiftRotationPattern::find($pattern_id);
            return response()->json([
                'message' => "Workshift Rotation Pattern  found",
                'shiftpatterns' => $patterns
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $pattern_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_rotation_pattern_id' => $pattern_id]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_rotation_pattern_id' => 'required|integer|exists:organization_work_shift_rotation_patterns,organization_work_shift_rotation_pattern_id',
                'cycle_days' => 'nullable|integer|min:1|max:31',
                'pattern_name' => 'nullable|string|string|max:100',
                'description' => 'nullable|string|string|max:255'
            ];
            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shiftPattern = OrganizationShiftRotationPattern::find($pattern_id);
            $shiftPattern->update($request->only([
                'cycle_days',
                'pattern_name',
                'description',
            ]));
            return response()->json([
                'message' => 'Organization Shift Rotation Pattern updated successfully.',
                'shiftPattern' => $shiftPattern
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $patern_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_rotation_pattern_id' => $patern_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_rotation_pattern_id' => 'required|integer|exists:organization_work_shift_rotation_patterns,organization_work_shift_rotation_pattern_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $shiftPattern = OrganizationShiftRotationPattern::find($patern_id);
            $shiftPattern->delete();
            return response()->json([
                'message' => 'Organization shift Pattern  Deleted Successfully'
            ], 200);


        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                return response()->json([
                    'error' => 'Cannot delete setting type because it is linked with other records. Please delete dependent records first.'
                ], 409);
            }

            return response()->json([
                'error' => 'Failed to delete Address Type type.',
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }
}

