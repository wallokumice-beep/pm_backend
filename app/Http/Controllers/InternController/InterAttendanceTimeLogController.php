<?php

namespace App\Http\Controllers\InternController;
use App\Http\Controllers\Controller;
use App\Models\AttendenceModels\AttendenceDeviationRecord;
use App\Models\AttendenceModels\AttendenceRecord;
use App\Models\AttendenceModels\AttendenceOvertimeRecord;
use App\Models\AttendenceModels\EmployeeAttendenceTimeLog;
use App\Models\EmployeesModel\Employees;
use App\Models\InterModel\Interns;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class InterAttendanceTimeLogController extends Controller
{
   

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


            if ($request->input('mode') == 1) {
                $timelog = EmployeeAttendenceTimeLog::with('Intern.OrgPersons.Person','breakType')
                    ->where('organization_id', $org_id)
                    ->whereHas('Intern', function($query) use ($org_id) {
                        $query->where('organization_id', $org_id);
                    })
                    ->get();

                if ($timelog->isEmpty()) {
                    return response()->json([
                        'message' => 'Timelogs not found.'
                    ], 404);
                }
                $mappedWorkshift = $timelog->map(function ($dep) {
                    $person = $dep->Intern?->OrgPersons?->Person;
                    $internFirstName = $person?->first_name ?? '';
                    $internLastName = $person?->last_name ?? '';
                    $internName = trim("$internFirstName $internLastName");
                    
                    return [
                        'intern_name' => $internName,
                        'intern_code' => $person?->person_code ?? '',
                        'attendance_date' => $dep->attendance_date ?? '',
                        'attendance_log_type' => $dep->attendance_log_type ?? '',
                        'attendance_log_time' => $dep->attendance_log_time ?? '',
                        'break_type' => $dep->breakType->attendance_break_type_name?? '',
                        'remarks' => $dep->remarks  ?? '',
                    ];
                });
                return response()->json($mappedWorkshift);
            }


            // Fetch all logs for the organization without search or pagination
            // Only get records where organization_person_id exists in interns table
            $attendanceTimeLogs = EmployeeAttendenceTimeLog::with('Intern.OrgPersons.Person')
                ->where('organization_id', $org_id)
                ->whereHas('Intern', function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                })
                ->get();

            return response()->json([
                'message' => 'Intern Attendance Time logs fetched successfully',
                'attendance_time_logs' => $attendanceTimeLogs
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching attendance status types: ' . $e->getMessage());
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
                'organization_person_id' => 'required|integer|exists:interns,organization_person_id',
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

            $logs = EmployeeAttendenceTimeLog::create($request->all());

            if (
                in_array($request->attendance_log_type, ['Clock In', 'Clock Out']) &&
                $request->filled('deviation_reason_type_id') && $request->filled('deviation_reason_id')
            ) {
                $interns = Interns::with('workShift')->where('organization_person_id', $request->organization_person_id)->first();

                if (!$interns || !$interns->workShift) {
                    return response()->json([
                        'message' => 'Employee work shift not found.'
                    ], 404);
                }

                $workShift = $interns->workShift;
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
                        'remarks' => $request->remarks
                    ]);
                }
            }



            if ($request->attendance_log_type === 'Clock Out') {
                $clockIn = EmployeeAttendenceTimeLog::where('organization_person_id', $request->organization_person_id)
                    ->where('attendance_date', $request->attendance_date)
                    ->where('attendance_log_type', 'Clock In')
                    ->orderBy('attendance_log_time', 'asc')
                    ->first();

                if ($clockIn) {

                    $intern = Interns::with('workShift')->where('organization_person_id', $request->organization_person_id)->first();

                    $clockInTime = \Carbon\Carbon::parse($clockIn->attendance_log_time);
                    $clockOutTime = \Carbon\Carbon::parse($request->attendance_log_time);

                    if ($clockOutTime->lessThanOrEqualTo($clockInTime)) {
                        return response()->json([
                            'error' => 'Clock-out time must be after clock-in time.'
                        ], 422);
                    }

                    $totalWorkedMinutes = $clockInTime->diffInMinutes($clockOutTime);
                    $actualWorkMinutes = $totalWorkedMinutes;

                    // $workShiftMinutes = null;
                    // $workShiftBreak = null;

                    // $workShiftStart = \Carbon\Carbon::parse($intern->workShift->work_shift_start_time);
                    // $workShiftEnd = \Carbon\Carbon::parse($intern->workShift->work_shift_end_time);

                    // $workShiftBreak = $intern->workShift->break_duration_minutes ?? 0;
                    // $workShiftMinutes = $workShiftStart->diffInMinutes($workShiftEnd) - $workShiftBreak;


                    // Check if work shift exists
                    if (!$intern || !$intern->workShift) {
                        return response()->json([
                            'error' => 'Work shift not found for this intern.'
                        ], 404);
                    }

                    // Use the model's accessor for accurate calculation (handles overnight shifts)
                    $workShiftMinutes = $intern->workShift->total_work_minutes;
                    $workShiftBreak = $intern->workShift->total_break_minutes;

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

                    // 🔹 Deduct actual breaks from actual work minutes
                    $actualWorkMinutes = $totalWorkedMinutes - $actualBreakMinutes;

                    $deviationCount = AttendenceDeviationRecord::where('organization_person_id', $request->organization_person_id)
                        ->where('attendance_date', $request->attendance_date)
                        ->count();

                    // 🔹 Use updateOrCreate to prevent duplicate entries
                    $data = AttendenceRecord::updateOrCreate(
                        [
                            'organization_person_id' => $request->organization_person_id,
                            'attendance_date' => $request->attendance_date
                        ],
                        [
                            'organization_id' => $org_id,
                            'organization_entity_id' => $request->organization_entity_id,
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
                            'remarks' => $request->remarks
                        ]
                    );



                    if ($data->overtime_minutes > 0) {
                        // make its entry in overtime record tabel (use updateOrCreate to prevent duplicates)
                        AttendenceOvertimeRecord::updateOrCreate(
                            [
                                'organization_person_id' => $request->organization_person_id,
                                'attendance_date' => $request->attendance_date
                            ],
                            [
                                'organization_id' => $org_id,
                                'organization_entity_id' => $request->organization_entity_id,
                                'organization_person_attendance_timelog_id' => $logs->organization_person_attendance_timelog_id,
                                'overtime_minutes' => $data->overtime_minutes,
                                'start_time' => $data->clock_in_time,
                                'end_time' => $data->clock_out_time
                            ]
                        );
                    } else {
                        // Delete overtime record if no overtime
                        AttendenceOvertimeRecord::where('organization_person_id', $request->organization_person_id)
                            ->where('attendance_date', $request->attendance_date)
                            ->delete();
                    }




                }
            }


            return response()->json([
                'message' => 'Attendance log stored successfully.',
                'Attendencelogs' => $logs,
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
            $logs = EmployeeAttendenceTimeLog::whereHas('Intern', function($q) use ($org_id) {
                $q->where('organization_id', $org_id);
            })->find($log_id);
            
            if (!$logs) {
                return response()->json([
                    'error' => 'Intern Attendance Time Log not found or does not belong to an intern.'
                ], 404);
            }
            
            return response()->json([
                'message' => 'Intern Attendence Time Log Type Found',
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
                return response()->json(['message' => 'Unauthenticated'], 401);
            }

            // Default attendance date & time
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
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_person_id' => 'nullable|integer|exists:interns,organization_person_id',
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

            // 🔹 Find log and ensure it belongs to an intern
            $log = EmployeeAttendenceTimeLog::whereHas('Intern', function($q) use ($org_id) {
                $q->where('organization_id', $org_id);
            })->find($log_id);
            
            if (!$log) {
                return response()->json([
                    'error' => 'Intern Attendance Time Log not found or does not belong to an intern.'
                ], 404);
            }

            // 🔹 Update log
            $log->update($request->only([
                'organization_entity_id',
                'organization_person_id',
                'attendance_date',
                'attendance_log_type',
                'attendance_log_time',
                'attendance_break_type_id',
                'attendance_source_type_id',
                'remarks'
            ]));

            // 🔹 Fetch intern + work shift
            $intern = Interns::with('workShift')->where('organization_person_id', $log->organization_person_id)->first();
            if (!$intern || !$intern->workShift) {
                return response()->json(['message' => 'Intern work shift not found.'], 404);
            }

            $workShift = $intern->workShift;

            // 🔹 Handle deviation records
            if (
                in_array($log->attendance_log_type, ['Clock In', 'Clock Out']) &&
                $request->filled('deviation_reason_type_id') &&
                $request->filled('deviation_reason_id')
            ) {
                $expectedTime = $log->attendance_log_type === 'Clock In'
                    ? $workShift->work_shift_start_time
                    : $workShift->work_shift_end_time;

                $reference = $log->attendance_log_type;
                $expectedDateTime = Carbon::parse($log->attendance_date . ' ' . $expectedTime);
                $actualDateTime = Carbon::parse($log->attendance_log_time);
                $deviationMinutes = $expectedDateTime->diffInMinutes($actualDateTime, false);

                if ($deviationMinutes !== 0) {
                    AttendenceDeviationRecord::updateOrCreate(
                        ['organization_person_attendance_timelog_id' => $log->organization_person_attendance_timelog_id],
                        [
                            'organization_id' => $org_id,
                            'organization_entity_id' => $log->organization_entity_id,
                            'organization_person_id' => $log->organization_person_id,
                            'deviation_reason_type_id' => $request->deviation_reason_type_id,
                            'deviation_reason_id' => $request->deviation_reason_id,
                            'attendance_date' => $log->attendance_date,
                            'expected_time' => $expectedDateTime->format('Y-m-d H:i:s'),
                            'actual_time' => $actualDateTime->format('Y-m-d H:i:s'),
                            'deviation_minutes' => $deviationMinutes,
                            'reference_point' => $reference,
                            'remarks' => $log->remarks
                        ]
                    );
                } else {
                    AttendenceDeviationRecord::where('organization_person_attendance_timelog_id', $log->organization_person_attendance_timelog_id)->delete();
                }
            }

            // 🔹 Find Clock In & Clock Out logs for this intern and date
            $clockIn = EmployeeAttendenceTimeLog::where('organization_person_id', $log->organization_person_id)
                ->where('attendance_date', $log->attendance_date)
                ->where('attendance_log_type', 'Clock In')
                ->orderBy('attendance_log_time', 'asc')
                ->first();

            $clockOut = EmployeeAttendenceTimeLog::where('organization_person_id', $log->organization_person_id)
                ->where('attendance_date', $log->attendance_date)
                ->where('attendance_log_type', 'Clock Out')
                ->orderBy('attendance_log_time', 'desc')
                ->first();

            if ($clockIn && $clockOut) {
                $clockInTime = Carbon::parse($clockIn->attendance_log_time);
                $clockOutTime = Carbon::parse($clockOut->attendance_log_time);

                if ($clockOutTime->lessThanOrEqualTo($clockInTime)) {
                    return response()->json(['error' => 'Clock-out time must be after clock-in time.'], 422);
                }

                $totalWorkedMinutes = $clockInTime->diffInMinutes($clockOutTime);

                $workShiftStart = Carbon::parse($workShift->work_shift_start_time);
                $workShiftEnd = Carbon::parse($workShift->work_shift_end_time);
                $workShiftBreak = $workShift->break_duration_minutes ?? 0;
                $workShiftMinutes = $workShiftStart->diffInMinutes($workShiftEnd) - $workShiftBreak;

                // 🔹 Calculate actual breaks
                $breakLogs = EmployeeAttendenceTimeLog::where('organization_person_id', $log->organization_person_id)
                    ->where('attendance_date', $log->attendance_date)
                    ->whereIn('attendance_log_type', ['Break Start', 'Break End'])
                    ->orderBy('attendance_log_time', 'asc')
                    ->get();

                $actualBreakMinutes = 0;
                $lastBreakStart = null;
                foreach ($breakLogs as $breakLog) {
                    if ($breakLog->attendance_log_type === 'Break Start') {
                        $lastBreakStart = Carbon::parse($breakLog->attendance_log_time);
                    } elseif ($breakLog->attendance_log_type === 'Break End' && $lastBreakStart) {
                        $breakEnd = Carbon::parse($breakLog->attendance_log_time);
                        if ($breakEnd->greaterThan($lastBreakStart)) {
                            $actualBreakMinutes += $lastBreakStart->diffInMinutes($breakEnd);
                        }
                        $lastBreakStart = null;
                    }
                }

                $actualWorkMinutes = $totalWorkedMinutes - $actualBreakMinutes;

                $deviationCount = AttendenceDeviationRecord::where('organization_person_id', $log->organization_person_id)
                    ->where('attendance_date', $log->attendance_date)
                    ->count();

                // 🔹 Update or create attendance record
                $attendanceRecord = AttendenceRecord::updateOrCreate(
                    [
                        'organization_person_id' => $log->organization_person_id,
                        'attendance_date' => $log->attendance_date
                    ],
                    [
                        'organization_id' => $org_id,
                        'organization_entity_id' => $log->organization_entity_id,
                        'attendance_status_type_id' => null,
                        'clock_in_time' => $clockInTime->format('Y-m-d H:i:s'),
                        'clock_out_time' => $clockOutTime->format('Y-m-d H:i:s'),
                        'workshift_total_work_minutes' => +$workShiftMinutes,
                        'actual_total_work_minutes' => +$actualWorkMinutes,
                        'workshift_total_break_minutes' => +$workShiftBreak,
                        'actual_total_break_minutes' => +$actualBreakMinutes,
                        'overtime_minutes' => ($workShiftMinutes !== null)
                            ? max(0, $actualWorkMinutes - $workShiftMinutes)
                            : 0,
                        'has_deviations' => $deviationCount > 0,
                        'number_of_deviations' => $deviationCount,
                        'remarks' => $log->remarks
                    ]
                );


                $overtimeMinutes = max(0, $actualWorkMinutes - $workShiftMinutes);
                if ($overtimeMinutes > 0) {
                    AttendenceOvertimeRecord::updateOrCreate(
                        [
                            'organization_person_id' => $log->organization_person_id,
                            'attendance_date' => $log->attendance_date
                        ],
                        [
                            'organization_id' => $org_id,
                            'organization_entity_id' => $log->organization_entity_id,
                            'organization_person_attendance_timelog_id' => $log->organization_person_attendance_timelog_id,
                            'start_time' => $clockInTime->format('Y-m-d H:i:s'),
                            'end_time' => $clockOutTime->format('Y-m-d H:i:s'),
                            'overtime_minutes' => $overtimeMinutes,
                            'remarks' => $log->remarks
                        ]
                    );
                } else {
                    AttendenceOvertimeRecord::where('organization_person_id', $log->organization_person_id)
                        ->where('attendance_date', $log->attendance_date)
                        ->delete();
                }
            }

            return response()->json([
                'message' => 'Intern Attendance Time Log & Records updated successfully.',
                'attendance_log' => $log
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
            $log = EmployeeAttendenceTimeLog::whereHas('Intern', function($q) use ($org_id) {
                $q->where('organization_id', $org_id);
            })->find($log_id);
            
            if (!$log) {
                return response()->json([
                    'error' => 'Intern Attendance Time Log not found or does not belong to an intern.'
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
                        ->where('attendance_date', $attendanceDate)
                        ->delete();
                    AttendenceRecord::where('organization_person_id', $organizationPersonId)
                        ->where('attendance_date', $attendanceDate)
                        ->delete();
                    AttendenceOvertimeRecord::where('organization_person_id', $organizationPersonId)
                        ->where('attendance_date', $attendanceDate)
                        ->delete();
                    break;

                case 'Clock Out':
                    // Delete only this Clock Out log
                    $log->delete();

                    // Delete overtime linked to this date (overtime is linked by date, not timelog_id)
                    AttendenceOvertimeRecord::where('organization_person_id', $organizationPersonId)
                        ->where('attendance_date', $attendanceDate)
                        ->delete();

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
                    // Note: Overtime records are linked by date, not individual timelog_id
                    // They will be recalculated when attendance record is updated
                    break;

                case 'Break End':
                    // Delete only this Break End
                    $log->delete();
                    // Note: Overtime records are linked by date, not individual timelog_id
                    // They will be recalculated when attendance record is updated
                    break;

                default:
                    $log->delete();
                    // Note: Overtime records are linked by date, not individual timelog_id
                    // They will be recalculated when attendance record is updated
                    break;
            }

            DB::commit();

            return response()->json([
                'message' => 'Intern attendance log and related overtime deleted successfully.'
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