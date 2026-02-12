<?php

namespace App\Http\Controllers\OrganizationController;

use App\Models\EmployeesModel\Employees;
use App\Models\InterModel\Interns;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\OrganizationWorkShift;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class OrganizationWorkShiftController extends Controller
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
                'module_id'       => 'organization_work_shifts',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_work_shift_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_work_shifts');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for work shifts', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $shifts = OrganizationWorkShift::with(['location', 'shiftType'])
                    ->where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($shifts)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch work shifts data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($shifts), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $shifts = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($shifts), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($shifts)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            // Fetch location and shift type data
            $locationIds = collect($shifts)->pluck('organization_location_id')->filter()->unique()->toArray();
            $shiftTypeIds = collect($shifts)->pluck('organization_work_shift_type_id')->filter()->unique()->toArray();
            
            $locationMap = [];
            $shiftTypeMap = [];
            
            if (!empty($locationIds)) {
                $locationData = DB::table('organization_locations')
                    ->whereIn('organization_location_id', $locationIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_location_id', 'location_name')
                    ->get()
                    ->keyBy('organization_location_id');
                $locationMap = $locationData->toArray();
            }
            
            if (!empty($shiftTypeIds)) {
                $shiftTypeData = DB::table('organization_work_shift_types')
                    ->whereIn('organization_work_shift_type_id', $shiftTypeIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_work_shift_type_id', 'work_shift_type_name')
                    ->get()
                    ->keyBy('organization_work_shift_type_id');
                $shiftTypeMap = $shiftTypeData->toArray();
            }

            $formattedShifts = collect($shifts)->map(function ($shift) use ($locationMap, $shiftTypeMap) {
                $shiftArray = is_array($shift) ? $shift : (array) $shift;
                $locationId = $shiftArray['organization_location_id'] ?? null;
                $shiftTypeId = $shiftArray['organization_work_shift_type_id'] ?? null;
                
                $location = $locationId && isset($locationMap[$locationId]) ? (object)$locationMap[$locationId] : null;
                $shiftType = $shiftTypeId && isset($shiftTypeMap[$shiftTypeId]) ? (object)$shiftTypeMap[$shiftTypeId] : null;
                
                $locationName = $location->location_name ?? '';
                $shiftTypeName = $shiftType->work_shift_type_name ?? '';

                return [
                    'organization_work_shift_id' => $shiftArray['organization_work_shift_id'],
                    'organization_location_id' => $locationId,
                    'organization_work_shift_type_id' => $shiftTypeId,
                    'work_shift_name' => $shiftArray['work_shift_name'] ?? '',
                    'work_shift_start_time' => $shiftArray['work_shift_start_time'] ?? '',
                    'work_shift_end_time' => $shiftArray['work_shift_end_time'] ?? '',
                    'break_duration_minutes' => $shiftArray['break_duration_minutes'] ?? 0,
                    'work_duration_minutes' => $shiftArray['work_duration_minutes'] ?? 0,
                    'is_active' => $shiftArray['is_active'] ?? false,
                    'location' => $locationName,
                    'work_shift_type' => $shiftTypeName,
                    // Include relationships for backward compatibility
                    'location_obj' => $location ? ['location_name' => $locationName] : null,
                    'shift_type' => $shiftType ? ['work_shift_type_name' => $shiftTypeName] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedShifts,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for work shifts', [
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
                $workshift = OrganizationWorkShift::with('location', 'shiftType')->where('organization_id', $org_id)->get();

                if ($workshift->isEmpty()) {
                    return response()->json([
                        'message' => 'workshift not found.'
                    ], 404);
                }
                $mappedWorkshift = $workshift->map(function ($dep) {
                    return [
                        'work_shift_name' => $dep->work_shift_name,
                        'work_shift_start_time' => $dep->work_shift_start_time ?? '',
                        'work_shift_end_time' => $dep->work_shift_end_time ?? '',
                        'break_duration_minutes' => $dep->break_duration_minutes ?? '',
                        'work_duration_minutes' => $dep->work_duration_minutes ?? '',
                        'location' => $dep->location->location_name ?? '',
                        'work_shift_type' => $dep->shiftType->work_shift_type_name ?? '',
                    ];
                });
                return response()->json($mappedWorkshift);
            }

            $query = OrganizationWorkShift::with(['location', 'shiftType'])->where('organization_id', $org_id);
            $per = $request->input('per_page', 999);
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
                'workshifts' => $data,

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
                'organization_work_shift_type_id' => 'required|integer|exists:organization_work_shift_types,organization_work_shift_type_id',
                'organization_location_id' => 'required|integer|exists:organization_locations,organization_location_id',
                'work_shift_name' => [
                    'required',
                    'string',
                    'max:30',
                    Rule::unique('organization_work_shifts')->where(function ($query) use ($org_id) {
                        return $query->where('organization_id', $org_id);
                    }),
                ],
                'work_shift_start_time' => 'required|date_format:H:i',
                'work_shift_end_time' => 'required|date_format:H:i|after:work_shift_start_time',
                'break_duration_minutes' => 'nullable|integer|min:0|max:999',
                'work_duration_minutes' => 'nullable|integer|min:0|max:24860',
                'is_active' => 'nullable|boolean',
            ]);
            // Return validation errors if any
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $workshift = OrganizationWorkShift::create($data);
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

    public function show(Request $request, $org_id, $work_shift_id)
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
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_id' => $work_shift_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id'
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $workshift = OrganizationWorkShift::find($work_shift_id);
            return response()->json([
                'message' => "Orgaization work shift  found",
                'workshift' => $workshift
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $work_shift_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_id' => $work_shift_id]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_type_id' => 'sometimes|integer|exists:organization_work_shift_types,organization_work_shift_type_id',
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id',
                'organization_location_id' => 'sometimes|integer|exists:organization_locations,organization_location_id',
                'work_shift_name' => [
                    'sometimes',
                    'string',
                    'max:30',
                    Rule::unique('organization_work_shifts', 'work_shift_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        })
                        ->ignore($work_shift_id, 'organization_work_shift_id')
                ],
                'work_shift_start_time' => 'sometimes|date_format:H:i',
                'work_shift_end_time' => 'sometimes|date_format:H:i|after:work_shift_start_time',
                'break_duration_minutes' => 'sometimes|nullable|integer|min:0|max:999',
                'work_duration_minutes' => 'nullable|integer|min:0|max:24860',
                'is_active' => 'sometimes|nullable|boolean',
            ];

            // Run validation
            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $workshift = OrganizationWorkShift::find($work_shift_id);
            $workshift->update($request->only([
                'organization_location_id',
                'work_shift_name',
                'work_shift_start_time',
                'work_shift_end_time',
                'break_duration_minutes',
                'work_duration_minutes',
                'is_active',
                'organization_work_shift_type_id'
            ]));

            return response()->json([
                'message' => 'Organization work shift  updated successfully.',
                'workshift' => $workshift
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $work_shift_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_work_shift_id' => $work_shift_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $workshift = OrganizationWorkShift::find($work_shift_id);



            $assigned = Employees::where('organization_id', $org_id)
                ->where('organization_work_shift_id', $work_shift_id)
                ->exists();

            if ($assigned) {
                return response()->json([
                    'message' => 'This Workshift is already assigned and cannot be deleted or reassigned.'
                ], 400);

            }

            $workshift->delete();
            return response()->json([
                'message' => 'Organization work shift  Deleted Successfully'
            ], 200); // or just remove 200 — it's the default


        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete shift type because it is linked with other records. Please delete dependent records first.'
                ], 409); // 409 Conflict
            }

            // For other exceptions
            return response()->json([
                'error' => 'Failed to delete work shift .',
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }



    public function getEmployeeWorkShift(Request $request, $org_id, $organization_person_id)
    {
        try {
            // Authenticate the logged-in user
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            // Check if the organization belongs to the logged-in user
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'unauthorized'
                ], 401);
            }

            // Merge org_id and organization_person_id for validation
            $request->merge([
                'organization_id' => $org_id,
                'organization_person_id' => $organization_person_id
            ]);

            // Validate org_id & organization_person_id
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer'
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Fetch the employee with related work shift
            $employee = Employees::with('workShift')
                ->where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)
                ->first();

            if (!$employee) {
                return response()->json([
                    'message' => 'Employee not found in this organization.'
                ], 404);
            }

            // Check if the employee has a work shift assigned
            if (!$employee->organization_work_shift_id) {
                return response()->json([
                    'message' => 'This employee does not have any assigned work shift.'
                ], 404);
            }

            // Fetch the work shift details
            $workshift = OrganizationWorkShift::find($employee->organization_work_shift_id);

            if (!$workshift) {
                return response()->json([
                    'message' => 'Work shift details not found.'
                ], 404);
            }

            return response()->json([
                'message' => 'Employee work shift details found successfully.',
                'organization_person_id' => $employee->organization_person_id,
                'employee_name' => $employee->employee_name ?? null,
                'workshift' => $workshift
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }




    public function getInternWorkShift(Request $request, $org_id, $organization_person_id)
    {
        try {
            // Authenticate the logged-in user
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            // Check if the organization belongs to the logged-in user
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'unauthorized'
                ], 401);
            }

            // Merge org_id and organization_person_id for validation
            $request->merge([
                'organization_id' => $org_id,
                'organization_person_id' => $organization_person_id
            ]);

            // Validate org_id & organization_person_id
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer'
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Fetch the employee with related work shift
            $intern = Interns::with('workShift')
                ->where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)
                ->first();

            if (!$intern) {
                return response()->json([
                    'message' => 'Intern not found in this organization.'
                ], 404);
            }

            // Check if the employee has a work shift assigned
            if (!$intern->organization_work_shift_id) {
                return response()->json([
                    'message' => 'This Intern does not have any assigned work shift.'
                ], 404);
            }

            $workshift = OrganizationWorkShift::find($intern->organization_work_shift_id);
            if (!$workshift) {
                return response()->json([
                    'message' => 'Work shift details not found.'
                ], 404);
            }

            return response()->json([
                'message' => 'Intern work shift details found successfully.',
                'organization_person_id' => $intern->organization_person_id,
                'intern_name' => $intern->organization_person_id ?? null,
                'workshift' => $workshift
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
