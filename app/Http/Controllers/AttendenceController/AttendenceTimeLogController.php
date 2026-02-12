<?php

namespace App\Http\Controllers\AttendenceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\AttendenceModels\AttendenceDeviationRecord;
use App\Models\AttendenceModels\AttendenceOvertimeRecord;
use App\Models\AttendenceModels\AttendenceRecord;
use App\Models\AttendenceModels\EmployeeAttendenceTimeLog;
use App\Models\EmployeesModel\Employees;
use App\Models\InterModel\InternAttendanceDeviationRecord;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class AttendenceTimeLogController extends Controller
{
    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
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

    //         // Get filters from request
    //         $filters = $request->input('filters', []);
            
    //         // Remove any organization_person_id filter to ensure we get data for ALL employees
    //         // The metadata engine should return all employees' attendance timelogs for the organization
    //         if (is_array($filters)) {
    //             $filters = array_filter($filters, function($filter) {
    //                 // Remove filters that target organization_person_id
    //                 if (isset($filter['field']) && $filter['field'] === 'organization_person_id') {
    //                     return false;
    //                 }
    //                 // Also check for nested organization_person_id
    //                 if (isset($filter['organization_person_id'])) {
    //                     return false;
    //                 }
    //                 return true;
    //             });
    //             // Re-index array after filtering
    //             $filters = array_values($filters);
    //         }
            
    //         // Log filters being sent to metadata engine for debugging
    //         \Log::info('AttendanceTimelog indexWithFilters - Filters being sent to metadata engine', [
    //             'original_filters' => $request->input('filters', []),
    //             'processed_filters' => $filters,
    //             'org_id' => $org_id
    //         ]);

    //         $metadataRequest = new Request([
    //             'module_id'       => 'organization_person_attendance_timelogs',
    //             'organization_id' => $org_id,
    //             'filters'         => $filters,
    //             'page'            => $request->input('page', 1),
    //             'limit'           => $request->input('pageSize', 10),
    //             'sort' => [
    //                 'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_person_attendance_timelog_id'),
    //                 'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
    //             ]
    //         ]);

    //         $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_person_attendance_timelogs');
    //         $metaData = json_decode($metadataResponse->getContent(), true);

    //         // Log metadata response for debugging
    //         if (isset($metaData['data']) && is_array($metaData['data'])) {
    //             $uniqueEmployees = collect($metaData['data'])->pluck('organization_person_id')->unique()->toArray();
    //             \Log::info('AttendanceTimelog indexWithFilters - Metadata engine response', [
    //                 'total_records' => count($metaData['data']),
    //                 'unique_employees' => count($uniqueEmployees),
    //                 'employee_ids' => $uniqueEmployees,
    //                 'success' => $metaData['success'] ?? false
    //             ]);
    //         }

    //         if (!isset($metaData['success']) || $metaData['success'] === false) {
    //             \Log::error('Metadata engine failed for attendance time logs', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
    //             $page = $request->input('page', 1);
    //             $pageSize = $request->input('pageSize', 10);
    //             $total = EmployeeAttendenceTimeLog::where('organization_id', $org_id)
    //                 ->whereHas('Employee', function($q) use ($org_id) {
    //                     $q->where('organization_id', $org_id);
    //                 })
    //                 ->count();
    //             $totalPages = ceil($total / $pageSize);
    //             $offset = ($page - 1) * $pageSize;

    //             $timeLogs = EmployeeAttendenceTimeLog::with(['Employee.OrgPersons.Person', 'breakType'])
    //                 ->where('organization_id', $org_id)
    //                 ->whereHas('Employee', function($q) use ($org_id) {
    //                     $q->where('organization_id', $org_id);
    //                 })
    //                 ->offset($offset)
    //                 ->limit($pageSize)
    //                 ->get()
    //                 ->toArray();

    //             if (empty($timeLogs)) {
    //                 return response()->json([
    //                     'success' => false,
    //                     'message' => $metaData['message'] ?? 'Failed to fetch attendance time logs data',
    //                     'error' => $metaData['error'] ?? 'Unknown error',
    //                     'data' => [],
    //                     'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
    //                 ], 200);
    //             }
    //             $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
    //         } else {
    //             $timeLogs = $metaData['data'] ?? [];
    //             if (!isset($metaData['pagination'])) {
    //                 $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($timeLogs), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //             }
    //         }

    //         if (empty($timeLogs)) {
    //             return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
    //         }

    //         // Fetch employee data
    //         $employeeIds = collect($timeLogs)->pluck('organization_person_id')->filter()->unique()->toArray();

    //         $employeeMap = [];

    //         if (!empty($employeeIds)) {
    //             $employeeData = DB::table('employees')
    //                 ->join('organization_persons', 'employees.organization_person_id', '=', 'organization_persons.organization_person_id')
    //                 ->leftJoin('persons', 'organization_persons.person_id', '=', 'persons.person_id')
    //                 ->whereIn('employees.organization_person_id', $employeeIds)
    //                 ->where('organization_persons.organization_id', $org_id)
    //                 ->select(
    //                     'employees.organization_person_id',
    //                     'organization_persons.person_code',
    //                     'persons.first_name',
    //                     'persons.middle_name',
    //                     'persons.last_name'
    //                 )
    //                 ->get()
    //                 ->keyBy('organization_person_id');
    //             $employeeMap = $employeeData->toArray();
    //         }

    //         $formattedTimeLogs = collect($timeLogs)->map(function ($timeLog) use ($employeeMap) {
    //             $timeLogArray = is_array($timeLog) ? $timeLog : (array) $timeLog;
    //             $employeeId = $timeLogArray['organization_person_id'] ?? null;

    //             $employee = $employeeId && isset($employeeMap[$employeeId]) ? (object)$employeeMap[$employeeId] : null;

    //             $employeeName = '';
    //             $employeeCode = '';
    //             if ($employee) {
    //                 $firstName = $employee->first_name ?? '';
    //                 $middleName = $employee->middle_name ?? '';
    //                 $lastName = $employee->last_name ?? '';
    //                 $employeeName = trim("{$firstName} {$middleName} {$lastName}");
    //                 $employeeCode = $employee->person_code ?? '';
    //             }

    //             $attendanceDate = $timeLogArray['attendance_date'] ?? null;
    //             $attendanceLogTime = $timeLogArray['attendance_log_time'] ?? null;

    //             if ($attendanceDate) {
    //                 try {
    //                     $attendanceDate = Carbon::parse($attendanceDate)->format('Y-m-d');
    //                 } catch (\Exception $e) {
    //                     $attendanceDate = null;
    //                 }
    //             }

    //             if ($attendanceLogTime) {
    //                 try {
    //                     $attendanceLogTime = Carbon::parse($attendanceLogTime)->format('Y-m-d H:i:s');
    //                 } catch (\Exception $e) {
    //                     $attendanceLogTime = null;
    //                 }
    //             }

    //             return [
    //                 'organization_person_attendance_timelog_id' => $timeLogArray['organization_person_attendance_timelog_id'],
    //                 'organization_person_id' => $employeeId,
    //                 'attendance_date' => $attendanceDate,
    //                 'attendance_log_type' => $timeLogArray['attendance_log_type'] ?? '',
    //                 'attendance_log_time' => $attendanceLogTime,
    //                 'attendance_break_type_id' => $timeLogArray['attendance_break_type_id'] ?? null,
    //                 'attendance_source_type_id' => $timeLogArray['attendance_source_type_id'] ?? null,
    //                 'remarks' => $timeLogArray['remarks'] ?? '',
    //                 'employee_name' => $employeeName,
    //                 'employee_code' => $employeeCode,
    //                 // Include relationships for backward compatibility
    //                 'employee' => $employee ? [
    //                     'first_name' => $employee->first_name ?? '',
    //                     'middle_name' => $employee->middle_name ?? '',
    //                     'last_name' => $employee->last_name ?? '',
    //                     'org_persons' => [
    //                         'person_code' => $employeeCode,
    //                         'person' => [
    //                             'first_name' => $employee->first_name ?? '',
    //                             'middle_name' => $employee->middle_name ?? '',
    //                             'last_name' => $employee->last_name ?? '',
    //                         ]
    //                     ]
    //                 ] : null,
    //             ];
    //         });

    //         return response()->json([
    //             'success' => true,
    //             'data' => $formattedTimeLogs,
    //             'pagination' => $metaData['pagination'],
    //             'filters' => $request->input('filters', [])
    //         ], 200);
    //     } catch (\Exception $e) {
    //         \Log::error('Error in indexWithFilters for attendance time logs', [
    //             'error' => $e->getMessage(),
    //             'trace' => $e->getTraceAsString(),
    //             'org_id' => $org_id
    //         ]);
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

        // Get filters from request
        $filters = $request->input('filters', []);
        
        // Log filters being sent to metadata engine for debugging
        \Log::info('AttendanceTimelog indexWithFilters - Request parameters', [
            'filters' => $filters,
            'org_id' => $org_id,
            'search' => $request->input('search'),
            'sort' => $request->input('sort'),
            'page' => $request->input('page', 1),
            'pageSize' => $request->input('pageSize', 10)
        ]);

        $metadataRequest = new Request([
            'module_id'       => 'organization_person_attendance_timelogs',
            'organization_id' => $org_id,
            'filters'         => $filters,
            'search'          => $request->input('search'),
            'page'            => $request->input('page', 1),
            'limit'           => $request->input('pageSize', 10),
            'sort'            => $request->input('sort', [
                'field'     => $request->input('sortBy', 'organization_person_attendance_timelog_id'),
                'direction' => $request->input('sortOrder', 'desc')
            ])
        ]);

        $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_person_attendance_timelogs');
        $metaData = json_decode($metadataResponse->getContent(), true);

        // Log metadata response for debugging
        if (isset($metaData['data']) && is_array($metaData['data'])) {
            $uniqueEmployees = collect($metaData['data'])->pluck('organization_person_id')->unique()->toArray();
            \Log::info('AttendanceTimelog indexWithFilters - Metadata engine response', [
                'total_records' => count($metaData['data']),
                'unique_employees' => count($uniqueEmployees),
                'employee_ids' => $uniqueEmployees,
                'success' => $metaData['success'] ?? false
            ]);
        }

        if (!isset($metaData['success']) || $metaData['success'] === false) {
            \Log::error('Metadata engine failed for attendance time logs', [
                'response' => $metaData,
                'request' => $metadataRequest->all()
            ]);
            
            // FALLBACK QUERY WITH FILTERS, SEARCH, AND SORTING
            $query = EmployeeAttendenceTimeLog::with(['Employee.OrgPersons.Person', 'breakType'])
                ->where('organization_id', $org_id)
                ->whereHas('Employee', function($q) use ($org_id) {
                    $q->where('organization_id', $org_id);
                });

            // Apply filters
            if (!empty($filters) && is_array($filters)) {
                foreach ($filters as $filter) {
                    if (isset($filter['field']) && isset($filter['value'])) {
                        $field = $filter['field'];
                        $value = $filter['value'];
                        $operator = $filter['operator'] ?? '=';
                        
                        // Handle different operators
                        if (strtolower($operator) === 'like') {
                            $query->where($field, 'like', "%{$value}%");
                        } elseif (strtolower($operator) === 'in' && is_array($value)) {
                            $query->whereIn($field, $value);
                        } elseif (strtolower($operator) === 'between' && is_array($value) && count($value) === 2) {
                            $query->whereBetween($field, $value);
                        } else {
                            $query->where($field, $operator, $value);
                        }
                    }
                }
            }

            // Apply search
            if ($search = $request->input('search')) {
                $query->where(function($q) use ($search) {
                    $q->where('remarks', 'like', "%{$search}%")
                      ->orWhere('attendance_log_type', 'like', "%{$search}%")
                      ->orWhereHas('Employee.OrgPersons.Person', function($personQuery) use ($search) {
                          $personQuery->where('first_name', 'like', "%{$search}%")
                                      ->orWhere('middle_name', 'like', "%{$search}%")
                                      ->orWhere('last_name', 'like', "%{$search}%");
                      })
                      ->orWhereHas('Employee.OrgPersons', function($orgPersonQuery) use ($search) {
                          $orgPersonQuery->where('person_code', 'like', "%{$search}%");
                      });
                });
            }

            // Apply sorting
            $sortField = $request->input('sort.field') ?? $request->input('sortBy', 'organization_person_attendance_timelog_id');
            $sortDirection = $request->input('sort.direction') ?? $request->input('sortOrder', 'desc');
            
            // Validate sort direction
            $sortDirection = in_array(strtolower($sortDirection), ['asc', 'desc']) ? $sortDirection : 'desc';
            
            $query->orderBy($sortField, $sortDirection);

            // Pagination
            $page = $request->input('page', 1);
            $pageSize = $request->input('pageSize', 10);
            $total = $query->count();
            $totalPages = ceil($total / $pageSize);
            $offset = ($page - 1) * $pageSize;

            $timeLogs = $query->offset($offset)->limit($pageSize)->get()->toArray();

            if (empty($timeLogs)) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'pagination' => [
                        'page' => $page,
                        'limit' => $pageSize,
                        'total' => 0,
                        'totalPages' => 0,
                        'hasPrev' => false,
                        'hasNext' => false
                    ],
                    'filters' => $filters
                ], 200);
            }
            
            $metaData['pagination'] = [
                'page' => $page,
                'limit' => $pageSize,
                'total' => $total,
                'totalPages' => $totalPages,
                'hasPrev' => $page > 1,
                'hasNext' => $page < $totalPages
            ];
        } else {
            $timeLogs = $metaData['data'] ?? [];
            if (!isset($metaData['pagination'])) {
                $metaData['pagination'] = [
                    'page' => $request->input('page', 1),
                    'limit' => $request->input('pageSize', 10),
                    'total' => count($timeLogs),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ];
            }
        }

        if (empty($timeLogs)) {
            return response()->json([
                'success' => true,
                'data' => [],
                'pagination' => $metaData['pagination'],
                'filters' => $filters
            ], 200);
        }

        // Fetch employee data
        $employeeIds = collect($timeLogs)->pluck('organization_person_id')->filter()->unique()->toArray();

        $employeeMap = [];

        if (!empty($employeeIds)) {
            $employeeData = DB::table('employees')
                ->join('organization_persons', 'employees.organization_person_id', '=', 'organization_persons.organization_person_id')
                ->leftJoin('persons', 'organization_persons.person_id', '=', 'persons.person_id')
                ->whereIn('employees.organization_person_id', $employeeIds)
                ->where('organization_persons.organization_id', $org_id)
                ->select(
                    'employees.organization_person_id',
                    'organization_persons.person_code',
                    'persons.first_name',
                    'persons.middle_name',
                    'persons.last_name'
                )
                ->get()
                ->keyBy('organization_person_id');
            $employeeMap = $employeeData->toArray();
        }

        $formattedTimeLogs = collect($timeLogs)->map(function ($timeLog) use ($employeeMap) {
            $timeLogArray = is_array($timeLog) ? $timeLog : (array) $timeLog;
            $employeeId = $timeLogArray['organization_person_id'] ?? null;

            $employee = $employeeId && isset($employeeMap[$employeeId]) ? (object)$employeeMap[$employeeId] : null;

            $employeeName = '';
            $employeeCode = '';
            if ($employee) {
                $firstName = $employee->first_name ?? '';
                $middleName = $employee->middle_name ?? '';
                $lastName = $employee->last_name ?? '';
                $employeeName = trim("{$firstName} {$middleName} {$lastName}");
                $employeeCode = $employee->person_code ?? '';
            }

            $attendanceDate = $timeLogArray['attendance_date'] ?? null;
            $attendanceLogTime = $timeLogArray['attendance_log_time'] ?? null;

            if ($attendanceDate) {
                try {
                    $attendanceDate = Carbon::parse($attendanceDate)->format('Y-m-d');
                } catch (\Exception $e) {
                    $attendanceDate = null;
                }
            }

            if ($attendanceLogTime) {
                try {
                    $attendanceLogTime = Carbon::parse($attendanceLogTime)->format('Y-m-d H:i:s');
                } catch (\Exception $e) {
                    $attendanceLogTime = null;
                }
            }

            return [
                'organization_person_attendance_timelog_id' => $timeLogArray['organization_person_attendance_timelog_id'] ?? null,
                'organization_person_id' => $employeeId,
                'attendance_date' => $attendanceDate,
                'attendance_log_type' => $timeLogArray['attendance_log_type'] ?? '',
                'attendance_log_time' => $attendanceLogTime,
                'attendance_break_type_id' => $timeLogArray['attendance_break_type_id'] ?? null,
                'attendance_source_type_id' => $timeLogArray['attendance_source_type_id'] ?? null,
                'remarks' => $timeLogArray['remarks'] ?? '',
                'employee_name' => $employeeName,
                'employee_code' => $employeeCode,
                // Include relationships for backward compatibility
                'employee' => $employee ? [
                    'first_name' => $employee->first_name ?? '',
                    'middle_name' => $employee->middle_name ?? '',
                    'last_name' => $employee->last_name ?? '',
                    'org_persons' => [
                        'person_code' => $employeeCode,
                        'person' => [
                            'first_name' => $employee->first_name ?? '',
                            'middle_name' => $employee->middle_name ?? '',
                            'last_name' => $employee->last_name ?? '',
                        ]
                    ]
                ] : null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $formattedTimeLogs,
            'pagination' => $metaData['pagination'],
            'filters' => $filters
        ], 200);
        
    } catch (\Exception $e) {
        \Log::error('Error in indexWithFilters for attendance time logs', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
            'org_id' => $org_id,
            'line' => $e->getLine(),
            'file' => $e->getFile()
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


            if ($request->input('mode') == 1) {
                $workshift = EmployeeAttendenceTimeLog::with([
                    'Employee.OrgPersons.Person',
                    'breakType'
                ])
                ->where('organization_id', $org_id)
                ->whereHas('Employee', function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                })
                ->get();

                if ($workshift->isEmpty()) {
                    return response()->json([
                        'message' => 'workshift not found.'
                    ], 404);
                }
                $mappedWorkshift = $workshift->map(function ($dep) {
                    // Get employee name from nested relationship: Employee -> OrgPersons -> Person
                    $person = $dep->Employee?->OrgPersons?->Person;
                    $employeeFirstName = $person->first_name ?? $dep->Employee->first_name ?? '';
                    $employeeMiddleName = $person->middle_name ?? $dep->Employee->middle_name ?? '';
                    $employeeLastName = $person->last_name ?? $dep->Employee->last_name ?? '';
                    $employeeName = trim($employeeFirstName . ' ' . $employeeMiddleName . ' ' . $employeeLastName);
                    
                    // Get employee code from OrgPersons (preferred) or fallback to employee_code
                    $employeeCode = $dep->Employee?->OrgPersons?->person_code ;
                    
                    return [
                        'employee_name' => $employeeName,
                        'employee_code' => $employeeCode,
                        'attendance_date' => $dep->attendance_date ?? '',
                        'attendance_log_type' => $dep->attendance_log_type ?? '',
                        'attendance_log_time' => $dep->attendance_log_time ?? '',
                        'break_type' => $dep->breakType->attendance_break_type_name ?? '',
                    ];
                });
                return response()->json($mappedWorkshift);
            }


            // Start query
            $query = EmployeeAttendenceTimeLog::with([
                'Employee.OrgPersons.Person',
                'breakType'
            ]);

            // Filter by organization ID
            if (!empty($organizationId)) {
                $query->where('organization_id', $organizationId);
            }

            // Only get records where organization_person_id exists in employees table
            $query->whereHas('Employee', function($q) use ($organizationId) {
                if (!empty($organizationId)) {
                    $q->where('organization_id', $organizationId);
                }
            });

            // Apply search filter
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where(
                        'deviation_reason_type_name',
                        'like',
                        '%' . $search . '%'
                    )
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

            // Map the data to include employee_code and employee_name from OrgPersons.Person
            $mapItems = function ($items) {
                return $items->map(function ($item) {
                    // Get employee name from nested relationship: Employee -> OrgPersons -> Person
                    $person = $item->Employee?->OrgPersons?->Person;
                    $employeeFirstName = $person->first_name ?? $item->Employee->first_name ?? '';
                    $employeeMiddleName = $person->middle_name ?? $item->Employee->middle_name ?? '';
                    $employeeLastName = $person->last_name ?? $item->Employee->last_name ?? '';
                    $employeeName = trim($employeeFirstName . ' ' . $employeeMiddleName . ' ' . $employeeLastName);
                    
                    // Get employee code from OrgPersons (preferred) or fallback to employee_code
                    $employeeCode = $item->Employee?->OrgPersons?->person_code ?? $item->Employee->employee_code ?? '';
                    
                    // Add employee_code and employee_name to the item
                    $item->employee_code = $employeeCode;
                    $item->employee_name = $employeeName;
                    
                    return $item;
                });
            };

            // Handle paginated or collection results
            if (method_exists($statusTypes, 'getCollection')) {
                // It's a paginated result
                $statusTypes->setCollection($mapItems($statusTypes->getCollection()));
            } else {
                // It's a regular collection
                $statusTypes = $mapItems($statusTypes);
            }

            return response()->json([
                'message' => 'Attendance Time logs fetched successfully',
                'attendance_time_logs' => $statusTypes
            ]);
        } catch (\Exception $e) {
          
            Log::error('Error fetching attendance status types: ' .
                $e->getMessage());
            return response()->json([
                'message' => 'Failed to fetch attendance status types'
            ], 500);
        }
    }


    public function Timelogs($type)
    {
        try {

            switch ($type) {
                case "Break Start":
                    return [

                        'clockin' => false,
                        'breakstart' => false,
                        'breakend' => true,
                        'clockout' => true,

                    ];
                case "Clock Out":
                    return [

                        'clockin' => true,
                        'breakstart' => false,
                        'breakend' => false,
                        'clockout' => false,

                    ];

                default:

                    return [

                        'clockin' => false,
                        'breakstart' => true,
                        'breakend' => false,
                        'clockout' => true,

                    ];

            }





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
            $request->merge(['organization_id' => $org_id]);
            $user = Auth::guard('applicationusers')->user();
            // Get all organization IDs linked to the user
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 401);
            }
            if (!$request->has('attendance_date')) {
                $request->merge(['attendance_date' => now()->format('Y-m-d')]);
            }
            if (!$request->has('attendance_log_time')) {
                $request->merge([
                    'attendance_log_time' => Carbon::now('Asia/Kolkata')->format('Y-m-d H:i:s')
                ]);
            }

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_person_id' => 'required|integer|exists:employees,organization_person_id',
                'attendance_date' => 'required|date_format:Y-m-d',
                'attendance_log_type' => 'required|in:Clock In,Clock Out,Break Start,Break End',
                'attendance_log_time' => 'required|date_format:Y-m-d H:i:s',
                'attendance_break_type_id' => 'nullable|integer|exists:organization_attendance_break_types,organization_attendance_break_type_id',
                'attendance_source_type_id' => 'nullable|integer|exists:organization_attendance_sources,organization_attendance_source_id',
                'remarks' => 'nullable|string|max:255',
                'deviation_reason_type_id' => 'nullable|integer',
                'deviation_reason_id' => 'nullable|integer'
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Get organization_person_id FIRST and validate it
            $organizationPersonId = $request->input('organization_person_id');

            $logDateTime = Carbon::parse($request->attendance_log_time);

            $logs = new EmployeeAttendenceTimeLog($request->all());
            $logs->created_at = $logDateTime;
            $logs->updated_at = $logDateTime;
            $logs->save();
            
            // Validate that organization_person_id is not empty BEFORE casting
            if (empty($organizationPersonId) || !is_numeric($organizationPersonId) || (int)$organizationPersonId <= 0) {
                return response()->json([
                    'error' => 'organization_person_id is required and must be a valid integer',
                    'received_value' => $organizationPersonId,
                    'request_all_keys' => array_keys($request->all()),
                    'request_all' => $request->all()
                ], 422);
            }
            
            // Build data array manually to ensure organization_person_id is included
            $data = [
                'organization_person_id' => (int) $organizationPersonId,
                'organization_id' => (int) $org_id,
                'organization_entity_id' => $request->input('organization_entity_id') ?: null,
                'attendance_date' => $request->input('attendance_date'),
                'attendance_log_type' => $request->input('attendance_log_type'),
                'attendance_log_time' => $request->input('attendance_log_time'),
                'attendance_break_type_id' => $request->input('attendance_break_type_id') ?: null,
                'attendance_source_type_id' => $request->input('attendance_source_type_id') ?: null,
                'remarks' => $request->input('remarks') ?: null,
                'created_at' => $logDateTime,
                'updated_at' => $logDateTime,
            ];
            
            // Debug logging
            \Log::info('AttendenceTimeLog Store - Request Data:', [
                'organization_person_id_from_request' => $request->organization_person_id,
                'organization_person_id_after_cast' => $data['organization_person_id'],
                'organization_id' => $org_id,
                'all_request_data' => $request->all(),
                'data_to_create' => $data
            ]);
            
            // Use setAttribute to explicitly set organization_person_id
            $logs = new EmployeeAttendenceTimeLog();
            
            // Set each attribute explicitly
            $logs->organization_person_id = (int) $organizationPersonId;
            $logs->organization_id = (int) $org_id;
            $logs->organization_entity_id = $request->input('organization_entity_id') ?: null;
            $logs->attendance_date = $request->input('attendance_date');
            $logs->attendance_log_type = $request->input('attendance_log_type');
            $logs->attendance_log_time = $request->input('attendance_log_time');
            $logs->attendance_break_type_id = $request->input('attendance_break_type_id') ?: null;
            $logs->attendance_source_type_id = $request->input('attendance_source_type_id') ?: null;
            $logs->remarks = $request->input('remarks') ?: null;
            
            \Log::info('BEFORE SAVE:', [
                'organization_person_id' => $logs->organization_person_id,
                'organization_id' => $logs->organization_id,
                'attributes' => $logs->getAttributes(),
                'isDirty' => $logs->isDirty(),
                'dirtyAttributes' => $logs->getDirty()
            ]);
            
            // Save the model
            $saved = $logs->save();
            
            if (!$saved) {
                \Log::error('AttendenceTimeLog Save Failed:', [
                    'organization_person_id' => $logs->organization_person_id,
                    'organization_id' => $logs->organization_id,
                    'errors' => $logs->getErrors() ?? 'No errors available'
                ]);
                return response()->json([
                    'error' => 'Failed to save attendance log',
                    'details' => 'The attendance log could not be saved to the database'
                ], 500);
            }
            
            // Refresh to get the actual saved data from database
            $logs->refresh();
            
            // Verify organization_person_id was saved
            if (is_null($logs->organization_person_id)) {
                \Log::error('AttendenceTimeLog organization_person_id is NULL after save:', [
                    'organization_person_attendance_timelog_id' => $logs->organization_person_attendance_timelog_id,
                    'organization_id' => $logs->organization_id,
                    'all_attributes' => $logs->getAttributes(),
                    'original_organization_person_id' => $organizationPersonId
                ]);
                
                // Try to update it directly via DB
                DB::table('organization_person_attendance_timelogs')
                    ->where('organization_person_attendance_timelog_id', $logs->organization_person_attendance_timelog_id)
                    ->update(['organization_person_id' => (int) $organizationPersonId]);
                
                $logs->refresh();
            }
            
            // Log after creation
            \Log::info('AttendenceTimeLog Created:', [
                'organization_person_attendance_timelog_id' => $logs->organization_person_attendance_timelog_id,
                'organization_person_id' => $logs->organization_person_id,
                'organization_id' => $logs->organization_id,
                'all_attributes' => $logs->getAttributes()
            ]);

            if (
                in_array($request->attendance_log_type, ['Clock In', 'Clock Out']) &&
                $request->filled('deviation_reason_type_id') && $request->filled('deviation_reason_id')
            ) {
                $employee = Employees::with('workShift')->where('organization_person_id', $request->organization_person_id)->first();

                if (!$employee || !$employee->workShift) {
                    return response()->json([
                        'message' => 'Employee work shift not found.'
                    ], 404);
                }

                $workShift = $employee->workShift;
                $expectedTime = $request->attendance_log_type === 'Clock In'
                    ? $workShift->work_shift_start_time
                    : $workShift->work_shift_end_time;

                $expectedDateTime = \Carbon\Carbon::parse($request->attendance_date . ' ' . $expectedTime);
                $actualDateTime = \Carbon\Carbon::parse($request->attendance_log_time);

                // Calculate deviation in minutes
                $deviationMinutes = $expectedDateTime->diffInMinutes($actualDateTime, false);

                if ($deviationMinutes !== 0) {
                    AttendenceDeviationRecord::create([
                        'organization_id' => $org_id,
                        'organization_person_attendance_timelog_id' => $logs->organization_person_attendance_timelog_id,
                        'organization_person_id' => $request->organization_person_id,
                        'organization_entity_id' => $request->organization_entity_id,
                        'deviation_reason_type_id' => $request->deviation_reason_type_id,
                        'deviation_reason_id' => $request->deviation_reason_id,
                        'attendance_date' => $request->attendance_date,
                        'expected_time' => $expectedDateTime->format('Y-m-d H:i:s'),
                        'actual_time' => $actualDateTime->format('Y-m-d H:i:s'),
                        'deviation_minutes' => $deviationMinutes,
                        'reference_point' => $request->attendance_log_type,
                        'remarks' => $request->remarks,
                        'created_at' => $logDateTime,
                        'updated_at' => $logDateTime,
                    ]);
                }
            }

            // 🔹 NEW LOGIC: Handle multiple clock-in/out cycles per day
            if ($request->attendance_log_type === 'Clock Out') {

                $employee = Employees::with('workShift')->where('organization_person_id', $request->organization_person_id)->first();

                // Get all clock-in and clock-out logs for the day
                $clockLogs = EmployeeAttendenceTimeLog::where('organization_person_id', $request->organization_person_id)
                    ->where('attendance_date', $request->attendance_date)
                    ->whereIn('attendance_log_type', ['Clock In', 'Clock Out'])
                    ->orderBy('attendance_log_time', 'asc')
                    ->get();

                // Calculate total worked time from all clock-in/out pairs
                $totalWorkedMinutes = 0;
                $lastClockIn = null;
                $firstClockInTime = null;
                $lastClockOutTime = null;

                foreach ($clockLogs as $log) {
                    if ($log->attendance_log_type === 'Clock In') {
                        $lastClockIn = \Carbon\Carbon::parse($log->attendance_log_time);
                        if (!$firstClockInTime) {
                            $firstClockInTime = $lastClockIn;
                        }
                    } elseif ($log->attendance_log_type === 'Clock Out' && $lastClockIn) {
                        $clockOut = \Carbon\Carbon::parse($log->attendance_log_time);

                        if ($clockOut->greaterThan($lastClockIn)) {
                            $totalWorkedMinutes += $lastClockIn->diffInMinutes($clockOut);
                            $lastClockOutTime = $clockOut;
                        }
                        $lastClockIn = null;
                    }
                }

                if (!$firstClockInTime) {
                    return response()->json([
                        'error' => 'No clock-in found for this clock-out.'
                    ], 422);
                }

                // Calculate work shift details
                $workShiftMinutes = null;
                $workShiftBreak = null;

                if ($employee && $employee->workShift) {
                    $workShiftStart = \Carbon\Carbon::parse($employee->workShift->work_shift_start_time);
                    $workShiftEnd = \Carbon\Carbon::parse($employee->workShift->work_shift_end_time);
                    $workShiftBreak = $employee->workShift->break_duration_minutes ?? 0;
                    $workShiftMinutes = $workShiftStart->diffInMinutes($workShiftEnd) - $workShiftBreak;
                }

                // 🔹 Calculate actual break minutes from Break Start / Break End logs
                $breakLogs = EmployeeAttendenceTimeLog::where('organization_person_id', $request->organization_person_id)
                    ->where('attendance_date', $request->attendance_date)
                    ->whereIn('attendance_log_type', ['Break Start', 'Break End'])
                    ->orderBy('attendance_log_time', 'asc')
                    ->get();

                $actualBreakMinutes = 0;
                $lastBreakStart = null;

                foreach ($breakLogs as $breakLog) {
                    if ($breakLog->attendance_log_type === 'Break Start') {
                        $lastBreakStart = \Carbon\Carbon::parse($breakLog->attendance_log_time);
                    } elseif ($breakLog->attendance_log_type === 'Break End' && $lastBreakStart) {
                        $breakEnd = \Carbon\Carbon::parse($breakLog->attendance_log_time);
                        if ($breakEnd->greaterThan($lastBreakStart)) {
                            $actualBreakMinutes += $lastBreakStart->diffInMinutes($breakEnd);
                        }
                        $lastBreakStart = null;
                    }
                }

                // 🔹 Deduct actual breaks from total worked minutes
                $actualWorkMinutes = $totalWorkedMinutes - $actualBreakMinutes;

                $deviationCount = AttendenceDeviationRecord::where('organization_person_id', $request->organization_person_id)
                    ->where('attendance_date', $request->attendance_date)
                    ->count();

                // 🔹 Use updateOrCreate to prevent duplicate entries
                $attendanceData = [
                    'organization_id' => $org_id,
                    'organization_entity_id' => $request->organization_entity_id,
                    'organization_person_id' => $request->organization_person_id,
                    'attendance_date' => $request->attendance_date,
                    'attendance_status_type_id' => null,
                    'clock_in_time' => $firstClockInTime->format('Y-m-d H:i:s'),
                    'clock_out_time' => $lastClockOutTime->format('Y-m-d H:i:s'),
                    'workshift_total_work_minutes' => +$workShiftMinutes,
                    'actual_total_work_minutes' => +$actualWorkMinutes,
                    'workshift_total_break_minutes' => +$workShiftBreak,
                    'actual_total_break_minutes' => +$actualBreakMinutes,
                    'overtime_minutes' => +$workShiftMinutes ? max(0, $actualWorkMinutes - $workShiftMinutes) : 0,
                    'has_deviations' => $deviationCount > 0,
                    'number_of_deviations' => $deviationCount,
                    'remarks' => $request->remarks,
                    'created_at' => $logDateTime,
                    'updated_at' => $logDateTime,
                ];

                // 🔹 Update or create attendance record (prevents duplicate entry errors)
                $attendanceRecord = AttendenceRecord::updateOrCreate(
                    [
                        'organization_person_id' => $request->organization_person_id,
                        'attendance_date' => $request->attendance_date
                    ],
                    $attendanceData
                );

                // 🔹 Create overtime record if overtime exists
                $overtimeMinutes = $attendanceData['overtime_minutes'] ?? 0;
                if ($overtimeMinutes > 0) {
                    AttendenceOvertimeRecord::updateOrCreate(
                        [
                            'organization_person_id' => $request->organization_person_id,
                            'attendance_date' => $request->attendance_date
                        ],
                        [
                            'organization_id' => $org_id,
                            'organization_entity_id' => $request->organization_entity_id,
                            'organization_person_attendance_timelog_id' => $logs->organization_person_attendance_timelog_id,
                            'start_time' => $firstClockInTime->format('Y-m-d H:i:s'),
                            'end_time' => $lastClockOutTime->format('Y-m-d H:i:s'),
                            'overtime_minutes' => $overtimeMinutes,
                            'remarks' => $request->remarks
                        ]
                    );
                } else {
                    // Delete overtime record if no overtime
                    AttendenceOvertimeRecord::where('organization_person_id', $request->organization_person_id)
                        ->where('attendance_date', $request->attendance_date)
                        ->delete();
                }
            }

            // Load relationships before returning
            $logs->load([
                'Employee' => function($q) {
                    $q->with('OrgPersons.Person', 'designation');
                },
                'breakType',
                'sourceType'
            ]);
            
            
            
            // Manually construct response to ensure employee data is included
            $responseData = $logs->toArray();
            
            // Add employee data explicitly
            if ($logs->Employee) {
                $responseData['employee'] = $logs->Employee;
            } else {
                // If relationship didn't load, try to fetch directly
                $employee = \App\Models\EmployeesModel\Employees::with('OrgPersons.Person', 'designation')
                    ->where('organization_person_id', $logs->organization_person_id)
                    ->where('organization_id', $org_id)
                    ->first();
                
                if ($employee) {
                    $responseData['employee'] = $employee;
                    \Log::info('Employee fetched directly:', [
                        'organization_person_id' => $logs->organization_person_id,
                        'employee_found' => true
                    ]);
                } else {
                    \Log::warning('Employee not found:', [
                        'organization_person_id' => $logs->organization_person_id,
                        'organization_id' => $org_id
                    ]);
                }
            }
            
            // Add break_type and source_type explicitly
            if ($logs->breakType) {
                $responseData['break_type'] = $logs->breakType;
            }
            if ($logs->sourceType) {
                $responseData['source_type'] = $logs->sourceType;
            }
            
            return response()->json([
                'message' => 'Attendance log stored successfully.',
                'Attendencelogs' => $responseData,
                'metadata' => $this->Timelogs($request->attendance_log_type)
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $log_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_person_attendance_timelog_id' => $log_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_attendance_timelog_id' => 'required|integer|exists:organization_person_attendance_timelogs,organization_person_attendance_timelog_id',
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'errors' =>
                        $validator->errors()
                ], 422);
            }
            $logs = EmployeeAttendenceTimeLog::with([
                'Employee' => function($q) {
                    $q->with('OrgPersons.Person');
                },
                'breakType',
                'sourceType'
            ])
            ->whereHas('Employee', function($q) use ($org_id) {
                $q->where('organization_id', $org_id);
            })
            ->find($log_id);
            
            if (!$logs) {
                return response()->json([
                    'error' => 'Employee Attendance Time Log not found or does not belong to an employee.'
                ], 404);
            }
            
            // Get employee name from nested relationship: Employee -> OrgPersons -> Person
            $person = $logs->Employee?->OrgPersons?->Person;
            $employeeFirstName = $person->first_name ?? $logs->Employee->first_name ?? '';
            $employeeMiddleName = $person->middle_name ?? $logs->Employee->middle_name ?? '';
            $employeeLastName = $person->last_name ?? $logs->Employee->last_name ?? '';
            $employeeName = trim($employeeFirstName . ' ' . $employeeMiddleName . ' ' . $employeeLastName);
            
            // Get employee code from OrgPersons (preferred) or fallback to employee_code
            $employeeCode = $logs->Employee?->OrgPersons?->person_code ?? $logs->Employee->employee_code ?? '';
            
            // Add employee_code and employee_name to the logs object
            $logs->employee_code = $employeeCode;
            $logs->employee_name = $employeeName;
            
            return response()->json([
                'message' => 'Employee Attendence Time Log Type Found',
                'timeLogs' => $logs
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $log_id)
    {
        try {
            $request->merge(['organization_id' => $org_id]);
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthenticated'
                ], 401);
            }
            if (!$request->has('attendance_date')) {
                $request->merge(['attendance_date' => now()->format('Y-m-d')]);
            }

            if (!$request->has('attendance_log_time')) {
                $request->merge([
                    'attendance_log_time' => Carbon::now('Asia/Kolkata')->format('Y-m-d H:i:s')
                ]);
            }

            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_attendance_timelog_id' => 'required|integer|exists:organization_person_attendance_timelogs,organization_person_attendance_timelog_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'attendance_date' => 'nullable|date_format:Y-m-d',
                'attendance_log_type' => 'nullable|in:Clock In,Clock Out,Break Start,Break End',
                'attendance_log_time' => 'nullable|date_format:Y-m-d H:i:s',
                'attendance_break_type_id' => 'nullable|integer|exists:organization_attendance_break_types,organization_attendance_break_type_id',
                'attendance_source_type_id' => 'nullable|integer|exists:organization_attendance_sources,organization_attendance_source_id',
                'remarks' => 'nullable|string|max:255',
                'deviation_reason_type_id' => 'nullable|integer',
                'deviation_reason_id' => 'nullable|integer'
            ];

            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Find the attendance log and ensure it belongs to an employee
            $logs = EmployeeAttendenceTimeLog::whereHas('Employee', function($q) use ($org_id) {
                $q->where('organization_id', $org_id);
            })->find($log_id);
            
            if (!$logs) {
                return response()->json([
                    'error' => 'Employee Attendance Time Log not found or does not belong to an employee.'
                ], 404);
            }

            // Update the attendance log fields
            $logs->update($request->only([
                'organization_entity_id',
                'organization_person_id',
                'attendance_date',
                'attendance_log_type',
                'attendance_log_time',
                'attendance_break_type_id',
                'attendance_source_type_id',
                'remarks'
            ]));

            // Get employee + work shift details
            $employee = Employees::with('workShift')->where('organization_person_id', $logs->organization_person_id)->first();

            if (!$employee || !$employee->workShift) {
                return response()->json([
                    'message' => 'Employee work shift not found.'
                ], 404);
            }

            $workShift = $employee->workShift;


            if (
                in_array($logs->attendance_log_type, ['Clock In', 'Clock Out']) &&
                $request->filled('deviation_reason_type_id') &&
                $request->filled('deviation_reason_id')
            ) {
                $expectedTime = $logs->attendance_log_type === 'Clock In'
                    ? $workShift->work_shift_start_time
                    : $workShift->work_shift_end_time;

                $reference = $logs->attendance_log_type;
                $expectedDateTime = \Carbon\Carbon::parse($logs->attendance_date . ' ' . $expectedTime);
                $actualDateTime = \Carbon\Carbon::parse($logs->attendance_log_time);
                $deviationMinutes = $expectedDateTime->diffInMinutes($actualDateTime, false);

                if ($deviationMinutes !== 0) {
                    AttendenceDeviationRecord::updateOrCreate(
                        ['organization_person_attendance_timelog_id' => $logs->organization_person_attendance_timelog_id],
                        [
                            'organization_id' => $org_id,
                            'organization_person_id' => $logs->organization_person_id,
                            'organization_entity_id' => $logs->organization_entity_id,
                            'deviation_reason_type_id' => $request->deviation_reason_type_id,
                            'deviation_reason_id' => $request->deviation_reason_id,
                            'attendance_date' => $logs->attendance_date,
                            'expected_time' => $expectedDateTime->format('Y-m-d H:i:s'),
                            'actual_time' => $actualDateTime->format('Y-m-d H:i:s'),
                            'deviation_minutes' => $deviationMinutes,
                            'reference_point' => $reference,
                            'remarks' => $logs->remarks
                        ]
                    );
                } else {

                    AttendenceDeviationRecord::where('organization_person_attendance_timelog_id', $logs->organization_person_attendance_timelog_id)->delete();
                }
            }


            $clockIn = EmployeeAttendenceTimeLog::where('organization_person_id', $logs->organization_person_id)
                ->where('attendance_date', $logs->attendance_date)
                ->where('attendance_log_type', 'Clock In')
                ->orderBy('attendance_log_time', 'asc')
                ->first();

            $clockOut = EmployeeAttendenceTimeLog::where('organization_person_id', $logs->organization_person_id)
                ->where('attendance_date', $logs->attendance_date)
                ->where('attendance_log_type', 'Clock Out')
                ->orderBy('attendance_log_time', 'desc')
                ->first();

            // if ($clockIn && $clockOut) {
            //     $clockInTime = \Carbon\Carbon::parse($clockIn->attendance_log_time);
            //     $clockOutTime = \Carbon\Carbon::parse($clockOut->attendance_log_time);

            //     // Validate clock-out > clock-in
            //     if ($clockOutTime->lessThanOrEqualTo($clockInTime)) {
            //         return response()->json([
            //             'error' => 'Clock-out time must be after clock-in time.'
            //         ], 422);
            //     }

            //     $totalWorkedMinutes = $clockInTime->diffInMinutes($clockOutTime);


            //     $workShiftStart = \Carbon\Carbon::parse($employee->workShift->work_shift_start_time);
            //     $workShiftEnd = \Carbon\Carbon::parse($employee->workShift->work_shift_end_time);
            //     $workShiftBreak = $employee->workShift->break_duration_minutes ?? 0;
            //     $workShiftMinutes = $workShiftStart->diffInMinutes($workShiftEnd) - $workShiftBreak;
            //     $actualWorkMinutes = $totalWorkedMinutes-$workShiftBreak;

            //     $deviationCount = AttendenceDeviationRecord::where('employee_id', $logs->employee_id)
            //         ->where('attendance_date', $logs->attendance_date)
            //         ->count();


            //     AttendenceRecord::updateOrCreate(
            //         [
            //             'employee_id' => $logs->employee_id,
            //             'attendance_date' => $logs->attendance_date
            //         ],
            //         [
            //             'organization_id' => $org_id,
            //             'organization_entity_id' => $logs->organization_entity_id,
            //             'attendance_status_type_id' => null,
            //             'clock_in_time' => $clockInTime->format('Y-m-d H:i:s'),
            //             'clock_out_time' => $clockOutTime->format('Y-m-d H:i:s'),
            //             'workshift_total_work_minutes' => +$workShiftMinutes,
            //             'actual_total_work_minutes' => +$actualWorkMinutes,
            //             'workshift_total_break_minutes' => +$workShiftBreak,
            //             'actual_total_break_minutes' => 0,
            //             // 'overtime_minutes' => +$workShiftMinutes ? max(0, $actualWorkMinutes - $workShiftMinutes) : 0,
            //              'overtime_minutes' => +$workShiftMinutes ? max(0, $actualWorkMinutes - $workShiftMinutes - $workShiftBreak) : 0,
            //             'has_deviations' => $deviationCount > 0,
            //             'number_of_deviations' => $deviationCount,
            //             'remarks' => $logs->remarks
            //         ]
            //     );
            // }


            if ($clockIn && $clockOut) {
                $clockInTime = \Carbon\Carbon::parse($clockIn->attendance_log_time);
                $clockOutTime = \Carbon\Carbon::parse($clockOut->attendance_log_time);

                // Validate clock-out > clock-in
                if ($clockOutTime->lessThanOrEqualTo($clockInTime)) {
                    return response()->json([
                        'error' => 'Clock-out time must be after clock-in time.'
                    ], 422);
                }

                $totalWorkedMinutes = $clockInTime->diffInMinutes($clockOutTime);

                $workShiftStart = \Carbon\Carbon::parse($employee->workShift->work_shift_start_time);
                $workShiftEnd = \Carbon\Carbon::parse($employee->workShift->work_shift_end_time);
                $workShiftBreak = $employee->workShift->break_duration_minutes ?? 0;
                $workShiftMinutes = $workShiftStart->diffInMinutes($workShiftEnd) - $workShiftBreak;

                // 🔹 Calculate actual break minutes from Break Start / Break End logs
                $breakLogs = EmployeeAttendenceTimeLog::where('organization_person_id', $logs->organization_person_id)
                    ->where('attendance_date', $logs->attendance_date)
                    ->whereIn('attendance_log_type', ['Break Start', 'Break End'])
                    ->orderBy('attendance_log_time', 'asc')
                    ->get();

                $actualBreakMinutes = 0;
                $lastBreakStart = null;

                foreach ($breakLogs as $breakLog) {
                    if ($breakLog->attendance_log_type === 'Break Start') {
                        $lastBreakStart = \Carbon\Carbon::parse($breakLog->attendance_log_time);
                    } elseif ($breakLog->attendance_log_type === 'Break End' && $lastBreakStart) {
                        $breakEnd = \Carbon\Carbon::parse($breakLog->attendance_log_time);
                        if ($breakEnd->greaterThan($lastBreakStart)) {
                            $actualBreakMinutes += $lastBreakStart->diffInMinutes($breakEnd);
                        }
                        $lastBreakStart = null;
                    }
                }

                // 🔹 Deduct actual breaks from total worked minutes
                $actualWorkMinutes = $totalWorkedMinutes - $actualBreakMinutes;

                $deviationCount = AttendenceDeviationRecord::where('organization_person_id', $logs->organization_person_id)
                    ->where('attendance_date', $logs->attendance_date)
                    ->count();

                $attendanceRecord = AttendenceRecord::updateOrCreate(
                    [
                        'organization_person_id' => $logs->organization_person_id,
                        'attendance_date' => $logs->attendance_date
                    ],
                    [
                        'organization_id' => $org_id,
                        'organization_entity_id' => $logs->organization_entity_id,
                        'attendance_status_type_id' => null,
                        'clock_in_time' => $clockInTime->format('Y-m-d H:i:s'),
                        'clock_out_time' => $clockOutTime->format('Y-m-d H:i:s'),
                        'workshift_total_work_minutes' => +$workShiftMinutes,
                        'actual_total_work_minutes' => +$actualWorkMinutes,
                        'workshift_total_break_minutes' => +$workShiftBreak,
                        'actual_total_break_minutes' => +$actualBreakMinutes,
                        'overtime_minutes' => +$workShiftMinutes ? max(0, $actualWorkMinutes - $workShiftMinutes) : 0,
                        'has_deviations' => $deviationCount > 0,
                        'number_of_deviations' => $deviationCount,
                        'remarks' => $logs->remarks
                    ]
                );

                // 🔹 Create overtime record if overtime exists
                $overtimeMinutes = +$workShiftMinutes ? max(0, $actualWorkMinutes - $workShiftMinutes) : 0;
                if ($overtimeMinutes > 0) {
                    AttendenceOvertimeRecord::updateOrCreate(
                        [
                            'organization_person_id' => $logs->organization_person_id,
                            'attendance_date' => $logs->attendance_date
                        ],
                        [
                            'organization_id' => $org_id,
                            'organization_entity_id' => $logs->organization_entity_id,
                            'start_time' => $clockInTime->format('Y-m-d H:i:s'),
                            'end_time' => $clockOutTime->format('Y-m-d H:i:s'),
                            'overtime_minutes' => $overtimeMinutes,
                            'remarks' => $logs->remarks
                        ]
                    );
                } else {
                    // Delete overtime record if no overtime
                    AttendenceOvertimeRecord::where('organization_person_id', $logs->organization_person_id)
                        ->where('attendance_date', $logs->attendance_date)
                        ->delete();
                }
            }


            return response()->json([
                'message' => 'Employee Attendance Time Log & Records updated successfully.',
                'Attendencelogs' => $logs
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function destroy(Request $request, $org_id, $log_id)
    {
        DB::beginTransaction();

        try {
            // Merge organization_id & log_id into request
            $request->merge([
                'organization_id' => $org_id,
                'organization_person_attendance_timelog_id' => $log_id
            ]);

            // Validate request
            $validator = Validator::make($request->all(), [
                'organization_id' =>
                    'required|integer|exists:organizations,organization_id',
                'organization_person_attendance_timelog_id' =>
                    'required|integer|exists:organization_person_attendance_timelogs,organization_person_attendance_timelog_id',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            // Find the specific log first and ensure it belongs to an employee
            $log = EmployeeAttendenceTimeLog::whereHas('Employee', function($q) use ($org_id) {
                $q->where('organization_id', $org_id);
            })->find($log_id);

            if (!$log) {
                return response()->json([
                    'error' => 'Employee Attendance Time Log not found or does not belong to an employee.'
                ], 404);
            }

            $organizationPersonId = $log->organization_person_id;
            $attendanceDate = $log->attendance_date;
            $logType = $log->attendance_log_type;



             switch ($logType) {
                case 'Clock In':
                    // Delete everything for this intern & date
                    EmployeeAttendenceTimeLog::where('organization_person_id', $organizationPersonId)
                        ->where('attendance_date', $attendanceDate)
                        ->delete();
                    AttendenceDeviationRecord::where('organization_person_id', $organizationPersonId)
                        ->whereDate('attendance_date', $attendanceDate)
                        ->delete();
                    AttendenceRecord::where('organization_person_id', $organizationPersonId)
                        ->whereDate('attendance_date', $attendanceDate)
                        ->delete();
                    break;

                case 'Clock Out':
                    // Delete only this Clock Out log
                    $log->delete();

                    // // Delete overtime linked to this log
                    // OverTimeRecords::where('intern_attendance_timelog_id', $log_id)->delete();

                    // Update or delete attendance record if needed
                    AttendenceRecord::where('organization_person_id', $organizationPersonId)
                        ->where('attendance_date', $attendanceDate)
                        ->delete();

                    // Delete deviation record for this log if exists
                    AttendenceDeviationRecord::where('organization_person_attendance_timelog_id', $log_id)
                        ->delete();
                    break;

                case 'Break Start':
                    // Delete this Break Start
                    $log->delete();

                    // Delete paired Break End if exists (first one after this Break Start)
                    $pairedBreakEnd = EmployeeAttendenceTimeLog::where('organization_person_id', $organizationPersonId)
                        ->where('attendance_date', $attendanceDate)
                        ->where('attendance_log_type', 'Break End')
                        ->where('attendance_log_time', '>', $log->attendance_log_time)
                        ->orderBy('attendance_log_time', 'asc')
                        ->first();
                    if ($pairedBreakEnd) {
                        $pairedBreakEnd->delete();
                    }
                    break;

                case 'Break End':
                    // Delete only this Break End
                    $log->delete();
                    break;

                default:
                    $log->delete();
                    break;
            }

            // EmployeeAttendenceTimeLog::where('employee_id', $employeeId)
            //     ->where('attendance_date', $attendanceDate)
            //     ->delete();
            // AttendenceDeviationRecord::where('employee_id', $employeeId)
            //     ->whereDate('attendance_date', $attendanceDate)
            //     ->delete();
            // AttendenceRecord::where('employee_id', $employeeId)
            //     ->whereDate('attendance_date', $attendanceDate)
            //     ->delete();
            DB::commit();
            return response()->json([
                'message' => 'Employee attendance logs and related records for this date deleted successfully.'
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


}
