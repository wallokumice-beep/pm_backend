<?php

namespace App\Http\Controllers\OrganizationController;

use App\Models\EmployeesModel\Employees;
use App\Models\InterModel\Interns;
use App\Models\OrganizationModel\OrganizationWorkShiftDays;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\OrganizationWorkShift;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrganizationWorkShiftDayController extends Controller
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
                'module_id'       => 'organization_work_shift_days',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_work_shift_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_work_shift_days');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for work shift days', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                // Fallback: get all days and group them
                $workshiftDays = OrganizationWorkShiftDays::with(['Workshift'])
                    ->where('organization_id', $org_id)
                    ->orderBy('organization_work_shift_id')
                    ->limit($request->input('pageSize', 10) * 7) // Get enough days for pagination
                    ->get();
            } else {
                $daysData = $metaData['data'] ?? [];
                // Convert array data back to collection for grouping
                $workshiftDays = collect($daysData)->map(function($day) {
                    return (object) $day;
                });
            }

            \Log::info('Work shift days received from metadata controller', [
                'total_days' => $workshiftDays->count(),
                'org_id' => $org_id,
                'sample_days' => $workshiftDays->take(3)->map(function($day) {
                    $dayArr = is_object($day) ? (array) $day : $day;
                    return [
                        'day_id' => $dayArr['organization_work_shift_day_id'] ?? null,
                        'work_shift_id' => $dayArr['organization_work_shift_id'] ?? null,
                        'day_of_week' => $dayArr['day_of_week'] ?? null,
                        'org_id' => $dayArr['organization_id'] ?? null
                    ];
                })->toArray()
            ]);

            if ($workshiftDays->isEmpty()) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'pagination' => $metaData['pagination'] ?? [
                        'page' => $request->input('page', 1),
                        'limit' => $request->input('pageSize', 10),
                        'total' => 0,
                        'totalPages' => 0,
                        'hasPrev' => false,
                        'hasNext' => false
                    ],
                    'filters' => $request->input('filters', [])
                ], 200);
            }

            // Group by workshift (preserve existing logic)
            $grouped = $workshiftDays->groupBy(function($day) {
                return is_object($day) ? ($day->organization_work_shift_id ?? null) : ($day['organization_work_shift_id'] ?? null);
            });
            
            \Log::info('Work shift days grouped by work_shift_id', [
                'total_groups' => $grouped->count(),
                'group_keys' => $grouped->keys()->toArray(),
                'group_sizes' => $grouped->map(function($days) {
                    return $days->count();
                })->toArray()
            ]);

            $dayOrder = [
                'Monday',
                'Tuesday',
                'Wednesday',
                'Thursday',
                'Friday',
                'Saturday',
                'Sunday'
            ];

            $dayAbbreviations = [
                'Monday' => 'M',
                'Tuesday' => 'T',
                'Wednesday' => 'W',
                'Thursday' => 'Th',
                'Friday' => 'F',
                'Saturday' => 'S',
                'Sunday' => 'Su'
            ];

            $result = [];
            foreach ($grouped as $workshiftId => $days) {
                if (!$workshiftId) continue;
                
                $firstDay = $days->first();
                $dayArray = is_object($firstDay) ? (array) $firstDay : $firstDay;

                // Get workshift name - fetch if not in data
                $workShiftName = '';
                if (isset($dayArray['work_shift_name'])) {
                    $workShiftName = $dayArray['work_shift_name'];
                } elseif (isset($dayArray['workshift']['work_shift_name'])) {
                    $workShiftName = $dayArray['workshift']['work_shift_name'];
                } else {
                    $workshift = OrganizationWorkShift::find($workshiftId);
                    $workShiftName = $workshift->work_shift_name ?? '';
                }

                $workingDays = $days->filter(function($day) {
                    $dayArr = is_object($day) ? (array) $day : $day;
                    return ($dayArr['is_working_day'] ?? 0) == 1;
                })
                ->map(function($day) {
                    $dayArr = is_object($day) ? (array) $day : $day;
                    return $dayArr['day_of_week'] ?? '';
                })
                ->sortBy(function ($day) use ($dayOrder) {
                    return array_search($day, $dayOrder);
                })
                ->map(function ($day) use ($dayAbbreviations) {
                    return $dayAbbreviations[$day] ?? '';
                })
                ->filter()
                ->implode(',');

                $workingDaysCount = $days->filter(function($day) {
                    $dayArr = is_object($day) ? (array) $day : $day;
                    return ($dayArr['is_working_day'] ?? 0) == 1;
                })->count();

                $workingHours = $days->filter(function($day) {
                    $dayArr = is_object($day) ? (array) $day : $day;
                    return ($dayArr['is_working_day'] ?? 0) == 1;
                })->first();
                
                $workingHoursValue = 0;
                if ($workingHours) {
                    $hoursArr = is_object($workingHours) ? (array) $workingHours : $workingHours;
                    $workingHoursValue = $hoursArr['working_hours'] ?? 0;
                }

                $firstDayArr = is_object($firstDay) ? (array) $firstDay : $firstDay;
                $remarks = $firstDayArr['remarks'] ?? '';

                $result[] = [
                    'organization_work_shift_id' => $workshiftId,
                    'work_shift_name' => $workShiftName,
                    'working_days_display' => "$workingDaysCount ($workingDays)",
                    'working_days_count' => $workingDaysCount,
                    'working_days_abbreviations' => $workingDays,
                    'working_hours' => $workingHoursValue,
                    'remarks' => $remarks,
                    'days_detail' => $days->map(function ($day) {
                        $dayArr = is_object($day) ? (array) $day : $day;
                        return [
                            'day_of_week' => $dayArr['day_of_week'] ?? '',
                            'is_working_day' => $dayArr['is_working_day'] ?? 0,
                            'working_hours' => $dayArr['working_hours'] ?? 0,
                        ];
                    })->values(),
                ];
            }

            // Paginate the grouped result
            $page = $request->input('page', 1);
            $pageSize = $request->input('pageSize', 10);
            $total = count($result);
            $totalPages = ceil($total / $pageSize);
            $paginatedResult = array_slice($result, ($page - 1) * $pageSize, $pageSize);
            
            \Log::info('Work shift days pagination', [
                'total_groups' => $total,
                'page' => $page,
                'pageSize' => $pageSize,
                'totalPages' => $totalPages,
                'returned_count' => count($paginatedResult),
                'work_shift_ids_returned' => array_column($paginatedResult, 'organization_work_shift_id')
            ]);

            return response()->json([
                'success' => true,
                'data' => $paginatedResult,
                'pagination' => [
                    'page' => $page,
                    'pageSize' => $pageSize,
                    'limit' => $pageSize,
                    'total' => $total,
                    'totalPages' => $totalPages,
                    'hasPrev' => $page > 1,
                    'hasNext' => $page < $totalPages,
                ],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for work shift days', [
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

            // Fetch all workshift days with workshift relation
            $workshiftDays = OrganizationWorkShiftDays::with(['Workshift'])
                ->where('organization_id', $org_id)
                ->orderBy('organization_work_shift_id')
                ->get();

            // Group by workshift
            $grouped = $workshiftDays->groupBy('organization_work_shift_id');

            $result = [];
            foreach ($grouped as $workshiftId => $days) {
                $firstDay = $days->first();

                // Get working days abbreviations
                $dayOrder = [
                    'Monday',
                    'Tuesday',
                    'Wednesday',
                    'Thursday',
                    'Friday',
                    'Saturday',
                    'Sunday'
                ];

                $dayAbbreviations = [
                    'Monday' => 'M',
                    'Tuesday' => 'T',
                    'Wednesday' => 'W',
                    'Thursday' => 'Th',
                    'Friday' => 'F',
                    'Saturday' => 'S',
                    'Sunday' => 'Su'
                ];

                $workingDays = $days->where('is_working_day', 1)
                    ->pluck('day_of_week')
                    ->sortBy(function ($day) use ($dayOrder) {
                        return array_search($day, $dayOrder);   // Sorting by real weekday order
                    })
                    ->map(function ($day) use ($dayAbbreviations) {
                        return $dayAbbreviations[$day] ?? '';
                    })
                    ->implode(',');


                $workingDaysCount = $days->where('is_working_day', 1)->count();

                // Get working hours (assuming all working days have same hours)
                $workingHours = $days->where('is_working_day', 1)->first()->working_hours ?? 0;

                $result[] = [
                    'organization_work_shift_id' => $workshiftId,
                    'work_shift_name' => $firstDay->Workshift->work_shift_name ?? '',
                    'working_days_display' => "$workingDaysCount ($workingDays)",
                    'working_days_count' => $workingDaysCount,
                    'working_days_abbreviations' => $workingDays,
                    'working_hours' => $workingHours,
                    'remarks' => $firstDay->remarks,
                    'days_detail' => $days->map(function ($day) {
                        return [
                            'day_of_week' => $day->day_of_week,
                            'is_working_day' => $day->is_working_day,
                            'working_hours' => $day->working_hours,
                        ];
                    }),
                ];
            }

            $per = $request->input('per_page', 999);
            $page = $request->input('page', 1);

            // Paginate the result
            $total = count($result);
            $paginatedResult = array_slice($result, ($page - 1) * $per, $per);

            return response()->json([
                'message' => 'OK',
                'workshiftDay' => [
                    'data' => $paginatedResult,
                    'current_page' => $page,
                    'per_page' => $per,
                    'total' => $total,
                    'last_page' => ceil($total / $per),
                ],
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
                return response()->json(['messages' => 'unauthorized'], 401);
            }

            $request->merge(['organization_id' => $org_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id',
                'remarks' => 'nullable|string|max:1000',
                'days' => 'required|array|min:1',
                'days.*.day_of_week' => 'required|in:Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday',
                'days.*.is_working_day' => 'required|boolean',
                'days.*.working_hours' => 'nullable|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $workshiftDays = [];
            foreach ($request->days as $day) {
                $data = [
                    'organization_id' => $org_id,
                    'organization_work_shift_id' => $request->organization_work_shift_id,
                    'day_of_week' => $day['day_of_week'],
                    'is_working_day' => $day['is_working_day'],
                    'working_hours' => $day['is_working_day'] ? $day['working_hours'] : null,
                    'remarks' => $request->remarks,
                ];

                $workshiftDays[] = OrganizationWorkShiftDays::create($data);
            }

            return response()->json([
                'message' => 'Organization work shift days added successfully.',
                'workshiftDays' => $workshiftDays,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage(),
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

            $request->merge(['organization_id' => $org_id, 'organization_work_shift_id' => $work_shift_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id'
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Get all days for this workshift
            $workshiftDays = OrganizationWorkShiftDays::with(['Workshift'])
                ->where('organization_id', $org_id)
                ->where('organization_work_shift_id', $work_shift_id)
                ->get();

            if ($workshiftDays->isEmpty()) {
                return response()->json([
                    'message' => 'No workshift days found for this shift'
                ], 404);
            }

            // Get the first record to extract common data
            $firstDay = $workshiftDays->first();

            // Format the response
            $response = [
                'organization_work_shift_id' => $work_shift_id,
                'work_shift_name' => $firstDay->Workshift->work_shift_name ?? '',
                'work_shift_start_time' => $firstDay->Workshift->work_shift_start_time ?? '',
                'work_shift_end_time' => $firstDay->Workshift->work_shift_end_time ?? '',
                'remarks' => $firstDay->remarks,
                'days' => $workshiftDays->map(function ($day) {
                    return [
                        'organization_work_shift_day_id' => $day->organization_work_shift_day_id,
                        'day_of_week' => $day->day_of_week,
                        'is_working_day' => $day->is_working_day,
                        'working_hours' => $day->working_hours,
                    ];
                })
            ];

            return response()->json([
                'message' => "Organization work shift days found",
                'workshift' => $response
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

            $request->merge(['organization_id' => $org_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id',
                'remarks' => 'nullable|string|max:1000',
                'days' => 'required|array|min:1',
                'days.*.day_of_week' => 'required|in:Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday',
                'days.*.is_working_day' => 'required|boolean',
                'days.*.working_hours' => 'nullable|numeric|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Verify the workshift belongs to this organization
            $existingDays = OrganizationWorkShiftDays::where('organization_id', $org_id)
                ->where('organization_work_shift_id', $work_shift_id)
                ->first();

            if (!$existingDays) {
                return response()->json([
                    'message' => 'Workshift days not found for this organization.'
                ], 404);
            }

            // Delete all existing days for this workshift
            OrganizationWorkShiftDays::where('organization_id', $org_id)
                ->where('organization_work_shift_id', $work_shift_id)
                ->delete();

            // Create updated days
            $workshiftDays = [];
            foreach ($request->days as $day) {
                $data = [
                    'organization_id' => $org_id,
                    'organization_work_shift_id' => $request->organization_work_shift_id,
                    'day_of_week' => $day['day_of_week'],
                    'is_working_day' => $day['is_working_day'],
                    'working_hours' => $day['is_working_day'] ? $day['working_hours'] : null,
                    'remarks' => $request->remarks,
                ];

                $workshiftDays[] = OrganizationWorkShiftDays::create($data);
            }

            return response()->json([
                'message' => 'Organization work shift days updated successfully.',
                'workshiftDays' => $workshiftDays,
            ], 200);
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

            // Check if workshift days exist for this workshift
            $workshiftDays = OrganizationWorkShiftDays::where('organization_id', $org_id)
                ->where('organization_work_shift_id', $work_shift_id)
                ->get();

            if ($workshiftDays->isEmpty()) {
                return response()->json([
                    'message' => 'No workshift days found for this workshift.'
                ], 404);
            }

            // Delete all days for this workshift
            $deletedCount = OrganizationWorkShiftDays::where('organization_id', $org_id)
                ->where('organization_work_shift_id', $work_shift_id)
                ->delete();

            return response()->json([
                'message' => 'Organization work shift days deleted successfully.',
                'deleted_count' => $deletedCount
            ], 200);
        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete workshift days because they are linked with other records. Please delete dependent records first.'
                ], 409);
            }

            // For other exceptions
            return response()->json([
                'error' => 'Failed to delete workshift days.',
                'exception' => $e->getMessage()
            ], 500);
        }
    }













    public function getWorkShiftDays(Request $request, $org_id, $workshift_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();

            // Validate organization ownership
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthorized access.'
                ], 401);
            }

            // Validate org & workshift
            $validator = Validator::make([
                'organization_id' => $org_id,
                'organization_work_shift_id' => $workshift_id,
            ], [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_work_shift_id' => 'required|integer|exists:organization_work_shifts,organization_work_shift_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Fetch all days for this workshift
            $workshiftDays = OrganizationWorkShiftDays::with(['Workshift'])
                ->where('organization_id', $org_id)
                ->where('organization_work_shift_id', $workshift_id)
                ->orderByRaw("FIELD(day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')")
                ->get();

            if ($workshiftDays->isEmpty()) {
                return response()->json([
                    'message' => 'No work shift days found for this work shift.',
                    'data' => [],
                ], 404);
            }

            // Format response
            $mapped = $workshiftDays->map(function ($day) {
                return [
                    'organization_work_shift_day_id' => $day->organization_work_shift_day_id,
                    'day_of_week' => $day->day_of_week,
                    'is_working_day' => (bool) $day->is_working_day,
                    'working_hours' => $day->working_hours,
                    'remarks' => $day->remarks ?? '',
                    'work_shift_name' => $day->Workshift->work_shift_name ?? '',
                    'work_shift_start_time' => $day->Workshift->work_shift_start_time ?? '',
                    'work_shift_end_time' => $day->Workshift->work_shift_end_time ?? '',
                    'break_duration_minutes' => $day->Workshift->break_duration_minutes ?? '',
                    'work_duration_minutes' => $day->Workshift->work_duration_minutes ?? '',
                ];
            });

            return response()->json([
                'message' => 'OK',
                'data' => $mapped,
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage(),
            ], 500);
        }
    }
}
