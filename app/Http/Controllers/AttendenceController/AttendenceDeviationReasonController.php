<?php

namespace App\Http\Controllers\AttendenceController;

use App\Http\Controllers\Controller;
use App\Models\AttendenceModels\AttendenceBreakTypes;
use App\Models\AttendenceModels\AttendenceDeviationReason;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class AttendenceDeviationReasonController extends Controller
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
                'module_id'       => 'deviation_reasons',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_attendance_deviation_reason_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'deviation_reasons');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for deviation_reasons', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $deviationReasons = AttendenceDeviationReason::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($deviationReasons)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch deviation reasons data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($deviationReasons), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $deviationReasons = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($deviationReasons), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($deviationReasons)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            // Extract IDs to fetch related data
            $deviationReasonTypeIds = collect($deviationReasons)->pluck('organization_attendance_deviation_reason_type_id')->filter()->unique()->toArray();

            // Fetch deviation reason types
            $deviationReasonTypesMap = [];
            if (!empty($deviationReasonTypeIds)) {
                $deviationReasonTypes = DB::table('organization_attendance_deviation_reason_types')
                    ->whereIn('organization_attendance_deviation_reason_type_id', $deviationReasonTypeIds)
                    ->get()
                    ->keyBy('organization_attendance_deviation_reason_type_id');
                $deviationReasonTypesMap = $deviationReasonTypes->map(function ($type) {
                    return $type->deviation_reason_type_name ?? '';
                })->toArray();
            }

            $formattedDeviationReasons = collect($deviationReasons)->map(function ($deviationReason) use ($deviationReasonTypesMap) {
                $deviationReasonArray = is_array($deviationReason) ? $deviationReason : (array) $deviationReason;

                $deviationReasonTypeId = $deviationReasonArray['organization_attendance_deviation_reason_type_id'] ?? null;

                return [
                    'organization_attendance_deviation_reason_id' => $deviationReasonArray['organization_attendance_deviation_reason_id'],
                    'organization_id' => $deviationReasonArray['organization_id'] ?? null,
                    'attendance_deviation_reason_name' => $deviationReasonArray['attendance_deviation_reason_name'] ?? '',
                    'description' => $deviationReasonArray['description'] ?? '',
                    'is_active' => $deviationReasonArray['is_active'] ?? 0,
                    'organization_attendance_deviation_reason_type_id' => $deviationReasonTypeId,
                    'deviation_reason_type' => ($deviationReasonTypeId && isset($deviationReasonTypesMap[$deviationReasonTypeId])) ? [
                        'deviation_reason_type_name' => $deviationReasonTypesMap[$deviationReasonTypeId]
                    ] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedDeviationReasons,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for deviation_reasons', [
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

            $request->merge(['organization_id' => $org_id]);
            $user = Auth::guard('applicationusers')->user();
            // Get all organization IDs linked to the user
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 401);
            }


            $perPage = $request->get('per_page');
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $organizationId = $request->get('organization_id');

            // Start query
            $query = AttendenceDeviationReason::with('DeviationReasonType');

            // Filter by organization ID
            if (!empty($organizationId)) {
                $query->where('organization_id', $organizationId);
            }

            // Apply search filter
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('attendance_deviation_reason_name', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%');
                });
            }

            // If per_page=all → fetch all records
            if ($perPage === 'all') {
                $statusTypes = $query->get();
            }
            // ✅ If per_page is provided & numeric → paginate
            elseif (!empty($perPage) && is_numeric($perPage)) {
                $perPage = (int) $perPage;
                $statusTypes = $query->paginate($perPage, ['*'], 'page', $page);
            }
            // ✅ If per_page is NOT provided → fetch ALL
            else {
                $statusTypes = $query->get();
            }


            return response()->json([
                'message' => 'Attendance Deviation Reason  fetched successfully',
                'attendance_deviation_reason' => $statusTypes
            ]);
        } catch (\Exception $e) {
            \Log::error('Error fetching attendance Deviation Reason: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to fetch attendance Deviation Reason'
            ], 500);
        }
    }

    public function store(Request $request, $org_id)
    {
        try {
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_configuration_template_id' => 'nullable|integer|exists:organization_configuration_templates,organization_configuration_template_id',
                'organization_attendance_deviation_reason_type_id' => 'nullable|integer|exists:organization_attendance_deviation_reason_types,organization_attendance_deviation_reason_type_id',
                'attendance_deviation_reason_name' => 'required|string|max:100',
                'description' => 'nullable|string|max:255',
                'is_active' => 'nullable|boolean',
                'created_at' => 'nullable|date',
                'updated_at' => 'nullable|date',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $deviationReason = AttendenceDeviationReason::create(array_merge($data));
            return response()->json([
                'message' => 'Employees Attendence Deviation Reason  Added SuccessFully.',
                'deviationReason' => $deviationReason
            ], 201);
        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $reason_id)
    {
        try {
            $request->merge(['organization_id' => $org_id, 'organization_attendance_deviation_reason_id' => $reason_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_attendance_deviation_reason_id' => 'required|integer|exists:organization_attendance_deviation_reasons,organization_attendance_deviation_reason_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $deviationReason = AttendenceDeviationReason::find($reason_id);
            $deviationReason->load('DeviationReasonType');
            return response()->json([
                'message' => 'Employee Deviation Reason Found',
                'deviationReason' => $deviationReason
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $reason_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_attendance_deviation_reason_id' => $reason_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_attendance_deviation_reason_id' => 'required|integer|exists:organization_attendance_deviation_reasons,organization_attendance_deviation_reason_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_configuration_template_id' => 'nullable|integer|exists:organization_configuration_templates,organization_configuration_template_id',
                'organization_attendance_deviation_reason_type_id' => 'nullable|integer|exists:organization_attendance_deviation_reason_types,organization_attendance_deviation_reason_type_id',
                'attendance_deviation_reason_name' => 'nullable|string|max:100',
                'description' => 'nullable|string|max:255',
                'is_active' => 'nullable|boolean',
                'created_at' => 'nullable|date',
                'updated_at' => 'nullable|date',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $deviationReason = AttendenceDeviationReason::find($reason_id);
            $deviationReason->update($request->only([
                'organization_attendance_deviation_reason_type_id',
                'description',
                'attendance_deviation_reason_name',
                'is_active',
            ]));
            return response()->json([
                'message' => 'Employee Deviation Reason Updated Successfully.',
                'deviationReason' => $deviationReason
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $reason_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_attendance_deviation_reason_id' => $reason_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_attendance_deviation_reason_id' => 'required|integer|exists:organization_attendance_deviation_reasons,organization_attendance_deviation_reason_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $deviationReason = AttendenceDeviationReason::find($reason_id);
            $deviationReason->delete();
            return response()->json([
                'message' => 'Employee Attendence Deviation Reason Deleted Successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }



    public function getDeviationReasonsByType(Request $request, $org_id, $reason_type_id)
    {
        try {
            // Merge org_id and reason_type_id into request for validation
            $request->merge([
                'organization_id' => $org_id,
                'organization_attendance_deviation_reason_type_id' => $reason_type_id
            ]);

            // Validate request params
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_attendance_deviation_reason_type_id' => 'required|integer|exists:organization_attendance_deviation_reason_types,organization_attendance_deviation_reason_type_id'
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Fetch deviation reasons based on organization & reason type
            $deviationReasons = AttendenceDeviationReason::where('organization_id', $org_id)
                ->where('organization_attendance_deviation_reason_type_id', $reason_type_id)
                ->with('DeviationReasonType') // Load relation if needed
                ->get();

            // Check if reasons exist
            if ($deviationReasons->isEmpty()) {
                return response()->json([
                    'message' => 'No deviation reasons found for this organization and type.',
                    'data' => []
                ], 404);
            }

            return response()->json([
                'message' => 'Deviation reasons fetched successfully.',
                'data' => $deviationReasons
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }



}
