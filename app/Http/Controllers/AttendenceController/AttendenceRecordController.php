<?php

namespace App\Http\Controllers\AttendenceController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\AttendenceModels\AttendenceRecord;
use App\Models\EmployeesModel\Employees;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class AttendenceRecordController extends Controller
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
                'module_id'       => 'organization_person_attendance_records',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_person_attendance_record_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_person_attendance_records');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for attendance records', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $total = AttendenceRecord::where('organization_id', $org_id)
                    ->whereHas('Employee', function ($q) use ($org_id) {
                        $q->where('organization_id', $org_id);
                        $q->where(function ($subQ) {
                            $subQ->whereNull('organization_employment_status_id')
                                 ->orWhereHas('employmentsatus', function ($statusQ) {
                                     $statusQ->where('employment_status_name', '!=', 'Exited');
                                 });
                        });
                    })
                    ->count();
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $records = AttendenceRecord::with('statusType', 'Employee.OrgPersons.Person')
                    ->where('organization_id', $org_id)
                    ->whereHas('Employee', function ($q) use ($org_id) {
                        $q->where('organization_id', $org_id);
                        $q->where(function ($subQ) {
                            $subQ->whereNull('organization_employment_status_id')
                                 ->orWhereHas('employmentsatus', function ($statusQ) {
                                     $statusQ->where('employment_status_name', '!=', 'Exited');
                                 });
                        });
                    })
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($records)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch attendance records data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $records = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($records), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($records)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            // Fetch employee and status type data
            $employeeIds = collect($records)->pluck('organization_person_id')->filter()->unique()->toArray();
            $statusTypeIds = collect($records)->pluck('attendance_status_type_id')->filter()->unique()->toArray();

            $employeeMap = [];
            $statusTypeMap = [];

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

            if (!empty($statusTypeIds)) {
                $statusTypeData = DB::table('organization_attendance_status_types')
                    ->whereIn('organization_attendance_status_type_id', $statusTypeIds)
                    ->where('organization_id', $org_id)
                    ->select('organization_attendance_status_type_id', 'attendance_status_type_name')
                    ->get()
                    ->keyBy('organization_attendance_status_type_id');
                $statusTypeMap = $statusTypeData->toArray();
            }

            $formattedRecords = collect($records)->map(function ($record) use ($employeeMap, $statusTypeMap) {
                $recordArray = is_array($record) ? $record : (array) $record;
                $employeeId = $recordArray['organization_person_id'] ?? null;
                $statusTypeId = $recordArray['attendance_status_type_id'] ?? null;

                $employee = $employeeId && isset($employeeMap[$employeeId]) ? (object)$employeeMap[$employeeId] : null;
                $statusType = $statusTypeId && isset($statusTypeMap[$statusTypeId]) ? (object)$statusTypeMap[$statusTypeId] : null;

                $employeeName = '';
                $employeeCode = '';
                if ($employee) {
                    $firstName = $employee->first_name ?? '';
                    $middleName = $employee->middle_name ?? '';
                    $lastName = $employee->last_name ?? '';
                    $employeeName = trim("{$firstName} {$middleName} {$lastName}");
                    $employeeCode = $employee->person_code ?? '';
                }

                $statusTypeName = $statusType->attendance_status_type_name ?? 'Present';

                $attendanceDate = $recordArray['attendance_date'] ?? null;
                $clockInTime = $recordArray['clock_in_time'] ?? null;
                $clockOutTime = $recordArray['clock_out_time'] ?? null;

                if ($attendanceDate) {
                    try {
                        $attendanceDate = Carbon::parse($attendanceDate)->format('Y-m-d');
                    } catch (\Exception $e) {
                        $attendanceDate = null;
                    }
                }

                if ($clockInTime) {
                    try {
                        $clockInTime = Carbon::parse($clockInTime)->format('Y-m-d H:i:s');
                    } catch (\Exception $e) {
                        $clockInTime = null;
                    }
                }

                if ($clockOutTime) {
                    try {
                        $clockOutTime = Carbon::parse($clockOutTime)->format('Y-m-d H:i:s');
                    } catch (\Exception $e) {
                        $clockOutTime = null;
                    }
                }

                return [
                    'organization_person_attendance_record_id' => $recordArray['organization_person_attendance_record_id'],
                    'organization_person_id' => $employeeId,
                    'attendance_date' => $attendanceDate,
                    'attendance_status_type_id' => $statusTypeId,
                    'clock_in_time' => $clockInTime,
                    'clock_out_time' => $clockOutTime,
                    'workshift_total_work_minutes' => $recordArray['workshift_total_work_minutes'] ?? null,
                    'actual_total_work_minutes' => $recordArray['actual_total_work_minutes'] ?? null,
                    'workshift_total_break_minutes' => $recordArray['workshift_total_break_minutes'] ?? null,
                    'actual_total_break_minutes' => $recordArray['actual_total_break_minutes'] ?? null,
                    'overtime_minutes' => $recordArray['overtime_minutes'] ?? null,
                    'has_deviations' => $recordArray['has_deviations'] ?? false,
                    'number_of_deviations' => $recordArray['number_of_deviations'] ?? 0,
                    'remarks' => $recordArray['remarks'] ?? '',
                    'employee_name' => $employeeName,
                    'employee_code' => $employeeCode,
                    'status_type_name' => $statusTypeName,
                    // Include relationships for backward compatibility
                    'employee' => $employee ? [
                        'org_persons' => [
                            'person_code' => $employeeCode,
                            'person' => [
                                'first_name' => $employee->first_name ?? '',
                                'middle_name' => $employee->middle_name ?? '',
                                'last_name' => $employee->last_name ?? '',
                            ]
                        ]
                    ] : null,
                    'status_type' => $statusType ? [
                        'attendance_status_type_name' => $statusTypeName
                    ] : null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedRecords,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for attendance records', [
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

    // here the filtering , sorting , seraching is not working because of the metadata engine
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

    //         $metadataRequest = new Request([
    //             'module_id'       => 'organization_person_attendance_records',
    //             'organization_id' => $org_id,
    //             'filters'         => $request->input('filters', []),
    //             'page'            => $request->input('page', 1),
    //             'limit'           => $request->input('pageSize', 10),
    //             'sort' => [
    //                 'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_person_attendance_record_id'),
    //                 'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
    //             ]
    //         ]);

    //         $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_person_attendance_records');
    //         $metaData = json_decode($metadataResponse->getContent(), true);

    //         if (!isset($metaData['success']) || $metaData['success'] === false) {
    //             \Log::error('Metadata engine failed for attendance records', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
    //             // Fallback: Manual query with filters
    //             $query = DB::table('organization_person_attendance_records as opar')
    //                 ->leftJoin('employees as e', 'opar.organization_person_id', '=', 'e.organization_person_id')
    //                 ->leftJoin('organization_persons as op', 'e.organization_person_id', '=', 'op.organization_person_id')
    //                 ->leftJoin('persons as p', 'op.person_id', '=', 'p.person_id')
    //                 ->leftJoin('organization_attendance_status_types as oast', 'opar.attendance_status_type_id', '=', 'oast.organization_attendance_status_type_id')
    //                 ->where('opar.organization_id', $org_id)
    //                 ->where('op.organization_id', $org_id)
    //                 ->where(function($q) {
    //                     $q->whereNull('e.organization_employment_status_id')
    //                       ->orWhereExists(function($subQ) {
    //                           $subQ->select(DB::raw(1))
    //                                ->from('organization_employment_statuses as oes')
    //                                ->whereColumn('oes.organization_employment_status_id', 'e.organization_employment_status_id')
    //                                ->where('oes.employment_status_name', '!=', 'Exited');
    //                       });
    //                 })
    //                 ->select(
    //                     'opar.*',
    //                     'p.first_name',
    //                     'p.middle_name',
    //                     'p.last_name',
    //                     'op.person_code',
    //                     'oast.attendance_status_type_name'
    //                 );

    //             $filters = $request->input('filters', []);
                
    //             // Apply filters
    //             foreach ($filters as $filter) {
    //                 $field = $filter['field'] ?? '';
    //                 $operator = $filter['operator'] ?? 'contains';
    //                 $value = $filter['value'] ?? '';

    //                 if (empty($field)) continue;

    //                 // Map field names to actual database columns
    //                 if ($field === 'employee_name' || (stripos($field, 'employee') !== false && stripos($field, 'name') !== false)) {
    //                     // Search in person name fields
    //                     if ($operator === 'contains' || $operator === 'like') {
    //                         if (!empty($value)) {
    //                             $query->where(function($q) use ($value) {
    //                                 $q->where('p.first_name', 'like', '%' . $value . '%')
    //                                   ->orWhere('p.middle_name', 'like', '%' . $value . '%')
    //                                   ->orWhere('p.last_name', 'like', '%' . $value . '%')
    //                                   ->orWhere(DB::raw("CONCAT(p.first_name, ' ', p.middle_name, ' ', p.last_name)"), 'like', '%' . $value . '%')
    //                                   ->orWhere(DB::raw("CONCAT(p.first_name, ' ', p.last_name)"), 'like', '%' . $value . '%');
    //                             });
    //                         }
    //                     }
    //                     continue;
    //                 } elseif ($field === 'employee_code' || (stripos($field, 'employee') !== false && stripos($field, 'code') !== false)) {
    //                     $field = 'op.person_code';
    //                 } elseif ($field === 'status_type_name' || stripos($field, 'status') !== false) {
    //                     $field = 'oast.attendance_status_type_name';
    //                 } elseif ($field === 'attendance_date') {
    //                     $field = 'opar.attendance_date';
    //                 } elseif ($field === 'clock_in_time') {
    //                     $field = 'opar.clock_in_time';
    //                 } elseif ($field === 'clock_out_time') {
    //                     $field = 'opar.clock_out_time';
    //                 } elseif (in_array($field, ['workshift_total_work_minutes', 'actual_total_work_minutes', 'workshift_total_break_minutes', 'actual_total_break_minutes', 'overtime_minutes', 'has_deviations', 'number_of_deviations', 'remarks'])) {
    //                     $field = 'opar.' . $field;
    //                 } else {
    //                     $field = 'opar.' . $field;
    //                 }

    //                 // Apply operator
    //                 if ($operator === 'contains' || $operator === 'like') {
    //                     if (!empty($value)) {
    //                         $query->where($field, 'like', '%' . $value . '%');
    //                     }
    //                 } elseif ($operator === 'equals' || $operator === '=') {
    //                     if (!empty($value)) {
    //                         if (is_array($value)) {
    //                             $query->whereIn($field, $value);
    //                         } else {
    //                             $query->where($field, '=', $value);
    //                         }
    //                     }
    //                 } elseif ($operator === 'not_equals' || $operator === '!=') {
    //                     if (!empty($value)) {
    //                         if (is_array($value)) {
    //                             $query->whereNotIn($field, $value);
    //                         } else {
    //                             $query->where($field, '!=', $value);
    //                         }
    //                     }
    //                 } elseif ($operator === 'greater_than' || $operator === '>') {
    //                     if (!empty($value)) {
    //                         $query->where($field, '>', $value);
    //                     }
    //                 } elseif ($operator === 'less_than' || $operator === '<') {
    //                     if (!empty($value)) {
    //                         $query->where($field, '<', $value);
    //                     }
    //                 } elseif ($operator === 'greater_than_or_equal' || $operator === '>=') {
    //                     if (!empty($value)) {
    //                         $query->where($field, '>=', $value);
    //                     }
    //                 } elseif ($operator === 'less_than_or_equal' || $operator === '<=') {
    //                     if (!empty($value)) {
    //                         $query->where($field, '<=', $value);
    //                     }
    //                 }
    //             }

    //             // Apply sorting
    //             $sortField = $request->input('sort.field') ?? $request->input('sortBy', 'organization_person_attendance_record_id');
    //             $sortDirection = $request->input('sort.direction') ?? $request->input('sortOrder', 'desc');
                
    //             // Map sort field to actual database column
    //             if ($sortField === 'employee_name') {
    //                 $query->orderBy('p.first_name', $sortDirection)
    //                       ->orderBy('p.last_name', $sortDirection);
    //             } elseif ($sortField === 'employee_code') {
    //                 $query->orderBy('op.person_code', $sortDirection);
    //             } elseif ($sortField === 'status_type_name') {
    //                 $query->orderBy('oast.attendance_status_type_name', $sortDirection);
    //             } elseif (in_array($sortField, ['attendance_date', 'clock_in_time', 'clock_out_time', 'workshift_total_work_minutes', 'actual_total_work_minutes', 'overtime_minutes', 'has_deviations', 'number_of_deviations', 'remarks', 'organization_person_attendance_record_id'])) {
    //                 $query->orderBy('opar.' . $sortField, $sortDirection);
    //             } else {
    //                 $query->orderBy('opar.organization_person_attendance_record_id', $sortDirection);
    //             }

    //             $page = $request->input('page', 1);
    //             $pageSize = $request->input('pageSize', 10);
    //             $total = $query->distinct()->count('opar.organization_person_attendance_record_id');
    //             $totalPages = ceil($total / $pageSize);
    //             $offset = ($page - 1) * $pageSize;

    //             $records = $query->distinct()
    //                 ->select(
    //                     'opar.*',
    //                     'p.first_name',
    //                     'p.middle_name',
    //                     'p.last_name',
    //                     'op.person_code',
    //                     'oast.attendance_status_type_name'
    //                 )
    //                 ->offset($offset)
    //                 ->limit($pageSize)
    //                 ->get()
    //                 ->toArray();

    //             if (empty($records)) {
    //                 return response()->json([
    //                     'success' => false,
    //                     'message' => $metaData['message'] ?? 'Failed to fetch attendance records data',
    //                     'error' => $metaData['error'] ?? 'Unknown error',
    //                     'data' => [],
    //                     'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
    //                 ], 200);
    //             }
    //             $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
    //         } else {
    //             $records = $metaData['data'] ?? [];
    //             if (!isset($metaData['pagination'])) {
    //                 $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($records), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
    //             }
    //         }

    //         if (empty($records)) {
    //             return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
    //         }

    //         // Fetch employee and status type data
    //         $employeeIds = collect($records)->pluck('organization_person_id')->filter()->unique()->toArray();
    //         $statusTypeIds = collect($records)->pluck('attendance_status_type_id')->filter()->unique()->toArray();

    //         $employeeMap = [];
    //         $statusTypeMap = [];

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

    //         if (!empty($statusTypeIds)) {
    //             $statusTypeData = DB::table('organization_attendance_status_types')
    //                 ->whereIn('organization_attendance_status_type_id', $statusTypeIds)
    //                 ->where('organization_id', $org_id)
    //                 ->select('organization_attendance_status_type_id', 'attendance_status_type_name')
    //                 ->get()
    //                 ->keyBy('organization_attendance_status_type_id');
    //             $statusTypeMap = $statusTypeData->toArray();
    //         }

    //         $formattedRecords = collect($records)->map(function ($record) use ($employeeMap, $statusTypeMap) {
    //             $recordArray = is_array($record) ? $record : (array) $record;
    //             $employeeId = $recordArray['organization_person_id'] ?? null;
    //             $statusTypeId = $recordArray['attendance_status_type_id'] ?? null;

    //             // Check if employee data is already in the record from fallback query
    //             $employee = null;
    //             if (isset($recordArray['first_name']) && isset($recordArray['person_code'])) {
    //                 // Data from fallback query
    //                 $employee = (object)[
    //                     'first_name' => $recordArray['first_name'] ?? '',
    //                     'middle_name' => $recordArray['middle_name'] ?? '',
    //                     'last_name' => $recordArray['last_name'] ?? '',
    //                     'person_code' => $recordArray['person_code'] ?? ''
    //                 ];
    //             } elseif ($employeeId && isset($employeeMap[$employeeId])) {
    //                 // Data from employee map
    //                 $employee = (object)$employeeMap[$employeeId];
    //             }

    //             // Check if status type is already in the record from fallback query
    //             $statusType = null;
    //             $statusTypeName = 'Present';
    //             if (isset($recordArray['attendance_status_type_name'])) {
    //                 // Data from fallback query
    //                 $statusTypeName = $recordArray['attendance_status_type_name'];
    //                 $statusType = (object)['attendance_status_type_name' => $statusTypeName];
    //             } elseif ($statusTypeId && isset($statusTypeMap[$statusTypeId])) {
    //                 // Data from status type map
    //                 $statusType = (object)$statusTypeMap[$statusTypeId];
    //                 $statusTypeName = $statusType->attendance_status_type_name ?? 'Present';
    //             }

    //             $employeeName = '';
    //             $employeeCode = '';
    //             if ($employee) {
    //                 $firstName = $employee->first_name ?? '';
    //                 $middleName = $employee->middle_name ?? '';
    //                 $lastName = $employee->last_name ?? '';
    //                 $employeeName = trim("{$firstName} {$middleName} {$lastName}");
    //                 $employeeCode = $employee->person_code ?? '';
    //             }

    //             $attendanceDate = $recordArray['attendance_date'] ?? null;
    //             $clockInTime = $recordArray['clock_in_time'] ?? null;
    //             $clockOutTime = $recordArray['clock_out_time'] ?? null;

    //             if ($attendanceDate) {
    //                 try {
    //                     $attendanceDate = Carbon::parse($attendanceDate)->format('Y-m-d');
    //                 } catch (\Exception $e) {
    //                     $attendanceDate = null;
    //                 }
    //             }

    //             if ($clockInTime) {
    //                 try {
    //                     $clockInTime = Carbon::parse($clockInTime)->format('Y-m-d H:i:s');
    //                 } catch (\Exception $e) {
    //                     $clockInTime = null;
    //                 }
    //             }

    //             if ($clockOutTime) {
    //                 try {
    //                     $clockOutTime = Carbon::parse($clockOutTime)->format('Y-m-d H:i:s');
    //                 } catch (\Exception $e) {
    //                     $clockOutTime = null;
    //                 }
    //             }

    //             return [
    //                 'organization_person_attendance_record_id' => $recordArray['organization_person_attendance_record_id'],
    //                 'organization_person_id' => $employeeId,
    //                 'attendance_date' => $attendanceDate,
    //                 'attendance_status_type_id' => $statusTypeId,
    //                 'clock_in_time' => $clockInTime,
    //                 'clock_out_time' => $clockOutTime,
    //                 'workshift_total_work_minutes' => $recordArray['workshift_total_work_minutes'] ?? null,
    //                 'actual_total_work_minutes' => $recordArray['actual_total_work_minutes'] ?? null,
    //                 'workshift_total_break_minutes' => $recordArray['workshift_total_break_minutes'] ?? null,
    //                 'actual_total_break_minutes' => $recordArray['actual_total_break_minutes'] ?? null,
    //                 'overtime_minutes' => $recordArray['overtime_minutes'] ?? null,
    //                 'has_deviations' => $recordArray['has_deviations'] ?? false,
    //                 'number_of_deviations' => $recordArray['number_of_deviations'] ?? 0,
    //                 'remarks' => $recordArray['remarks'] ?? '',
    //                 'employee_name' => $employeeName,
    //                 'employee_code' => $employeeCode,
    //                 'status_type_name' => $statusTypeName,
    //                 // Include relationships for backward compatibility
    //                 'employee' => $employee ? [
    //                     'org_persons' => [
    //                         'person_code' => $employeeCode,
    //                         'person' => [
    //                             'first_name' => $employee->first_name ?? '',
    //                             'middle_name' => $employee->middle_name ?? '',
    //                             'last_name' => $employee->last_name ?? '',
    //                         ]
    //                     ]
    //                 ] : null,
    //                 'status_type' => $statusType ? [
    //                     'attendance_status_type_name' => $statusTypeName
    //                 ] : null,
    //             ];
    //         });

    //         return response()->json([
    //             'success' => true,
    //             'data' => $formattedRecords,
    //             'pagination' => $metaData['pagination'],
    //             'filters' => $request->input('filters', [])
    //         ], 200);
    //     } catch (\Exception $e) {
    //         \Log::error('Error in indexWithFilters for attendance records', [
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

            // Start query
            $query = AttendenceRecord::with('statusType', 'Employee.OrgPersons.Person');

            // Filter by organization ID
            if (!empty($organizationId)) {
                $query->where('organization_id', $organizationId);
            }

            // Only get records where organization_person_id exists in employees table
            // and exclude employees with status "Exited" (include NULL statuses)
            $query->whereHas('Employee', function ($q) use ($organizationId) {
                if (!empty($organizationId)) {
                    $q->where('organization_id', $organizationId);
                }
                // Exclude "Exited" status, but include NULL statuses
                $q->where(function ($subQ) {
                    $subQ->whereNull('organization_employment_status_id')
                         ->orWhereHas('employmentsatus', function ($statusQ) {
                             $statusQ->where('employment_status_name', '!=', 'Exited');
                         });
                });
            });

            // Apply search filter
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('remarks', 'like', '%' . $search . '%')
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


            return response()->json([
                'message' => 'Attendance Record  fetched successfully',
                'attendance_records' => $statusTypes
            ]);
        } catch (\Exception $e) {
            \Log::error('Error fetching attendance Record: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            return response()->json([
                'message' => 'Failed to fetch attendance Record',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    
    public function reportdata(Request $request, $org_id)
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

            // Yesterday's date
            $yesterday = Carbon::yesterday()->toDateString();

            // Fetch employees who are PRESENT (have attendance record for yesterday)
            $presentQuery = AttendenceRecord::with(['statusType', 'Employee.OrgPersons.Person'])
                ->where('organization_id', $organizationId)
                ->whereDate('attendance_date', $yesterday)
                // ✅ Exclude employees with status "Exited"
                ->whereHas('Employee.employmentsatus', function ($q) {
                    $q->where('employment_status_name', '!=', 'Exited');
                });

            if (!empty($search)) {
                $presentQuery->where(function ($q) use ($search) {
                    $q->where('remarks', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%');
                });
            }

            $presentEmployees = $presentQuery->get();

            // Get IDs of employees who are present
            $presentEmployeeIds = $presentEmployees->pluck('organization_person_id')->toArray();

            // Fetch employees who are ABSENT (no record in attendance table for yesterday)
            $absentEmployees = Employees::with('OrgPersons.Person')
                ->where('organization_id', $organizationId)
                ->whereNotIn('organization_person_id', $presentEmployeeIds)
                // ✅ Exclude employees with status "Exited"
                ->whereHas('employmentsatus', function ($query) {
                    $query->where('employment_status_name', '!=', 'Exited');
                })
                ->get()
                ->map(function ($emp) {
                    // Get employee name from Employee.OrgPersons.Person
                    $person = $emp->OrgPersons->Person ?? null;
                    $employeeName = $person ? trim(implode(' ', array_filter([
                        $person->first_name ?? '',
                        $person->middle_name ?? '',
                        $person->last_name ?? ''
                    ]))) : '';
                    
                    // Get employee code from Employee.OrgPersons.person_code
                    $employeeCode = $emp->OrgPersons->person_code ?? $emp->employee_code ?? '';
                    
                    return [
                        'employee_id' => $emp->organization_person_id,
                        'employee_code' => $employeeCode,
                        'employee_name' => $employeeName,
                        'attendance_status' => 'Absent',
                        'attendance_date' => Carbon::yesterday()->toDateString(),
                        'actual_total_work_minutes' => 0
                    ];
                });

            // Format present employees with attendance status
            $presentData = $presentEmployees->map(function ($record) {
                // Get employee name from Employee.OrgPersons.Person
                $person = $record->Employee->OrgPersons->Person ?? null;
                $employeeName = $person ? trim(implode(' ', array_filter([
                    $person->first_name ?? '',
                    $person->middle_name ?? '',
                    $person->last_name ?? ''
                ]))) : '';
                
                // Get employee code from Employee.OrgPersons.person_code
                $employeeCode = $record->Employee->OrgPersons->person_code ?? $record->Employee->employee_code ?? '';
                
                return [
                    'employee_id' => $record->Employee->organization_person_id,
                    'employee_code' => $employeeCode,
                    'employee_name' => $employeeName,
                    'attendance_status' => 'Present',
                    'attendance_date' => $record->attendance_date,
                    'attendance_status_type' => optional($record->statusType)->attendance_status_type ?? null,
                    'clock_in_time' => $record->clock_in_time,
                    'clock_out_time' => $record->clock_out_time,
                    'actual_total_work_minutes' => $record->actual_total_work_minutes ?? 0,
                    'remarks' => $record->remarks,
                ];
            });

            // Combine both present + absent employees
            $attendanceData = $presentData->merge($absentEmployees);

            // Paginate if required
            if ($perPage === 'all') {
                $paginatedData = $attendanceData;
            } elseif (!empty($perPage) && is_numeric($perPage)) {
                $perPage = (int) $perPage;
                $offset = ($page - 1) * $perPage;
                $paginatedData = $attendanceData->slice($offset, $perPage)->values();
            } else {
                $paginatedData = $attendanceData;
            }

            return response()->json([
                'message' => 'Attendance data fetched successfully',
                'date' => $yesterday,
                'total_records' => $attendanceData->count(),
                'attendance_records' => $paginatedData->values()
            ]);
        } catch (\Exception $e) {
            \Log::error('Error fetching attendance Record: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to fetch attendance Record'
            ], 500);
        }
    }
}
