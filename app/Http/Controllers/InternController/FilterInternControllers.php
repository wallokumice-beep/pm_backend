<?php
namespace App\Http\Controllers\InternController;
use App\Models\InterModel\Interns;
use App\Http\Controllers\Controller;
use App\Models\AttendenceModels\EmployeeAttendenceTimeLog;
use Illuminate\Http\Request;
use Carbon\Carbon;

class FilterInternControllers extends Controller
{


    public function Timelogs($type)
    {

        try {

            switch ($type) {
                case "Break Start":
                    return [

                        'clockin' => false,
                        'breakstart' => false,
                        'breakend' => true,
                        'clockout' => false,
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



public function getTodayWorkedTimeAttribute($intern_id)
{
    // Set timezone to IST
    $timezone = 'Asia/Kolkata';

    // Get the most recent "Clock In" for this employee
    $lastClockIn = EmployeeAttendenceTimeLog::where('organization_person_id', $intern_id)
        ->where('attendance_log_type', 'Clock In')
        ->orderByDesc('attendance_log_time')
        ->first();

    if (!$lastClockIn) {
        return '00:00:00 hrs';
    }

    // Get all logs after this last Clock In
    $attendanceLogs = EmployeeAttendenceTimeLog::where('organization_person_id', $intern_id)
        ->where('attendance_log_time', '>=', $lastClockIn->attendance_log_time)
        ->orderBy('attendance_log_time')
        ->get();

    // Find last "Clock Out" after that clock in
    $clockOut = $attendanceLogs->where('attendance_log_type', 'Clock Out')->last();

    $startTime = Carbon::parse($lastClockIn->attendance_log_time, $timezone);
    $endTime = $clockOut
        ? Carbon::parse($clockOut->attendance_log_time, $timezone)
        : Carbon::now($timezone);

    $totalWorkedSeconds = $startTime->diffInSeconds($endTime);

    // Subtract break durations within this period
    $breakStarts = $attendanceLogs->where('attendance_log_type', 'Break Start');
    foreach ($breakStarts as $breakStart) {
        $breakEnd = $attendanceLogs
            ->where('attendance_log_type', 'Break End')
            ->where('attendance_log_time', '>', $breakStart->attendance_log_time)
            ->first();

        if ($breakEnd) {
            $totalWorkedSeconds -= Carbon::parse($breakStart->attendance_log_time, $timezone)
                ->diffInSeconds(Carbon::parse($breakEnd->attendance_log_time, $timezone));
        }
    }

    $hours = floor($totalWorkedSeconds / 3600);
    $minutes = floor(($totalWorkedSeconds % 3600) / 60);
    $seconds = $totalWorkedSeconds % 60;

    return sprintf('%02d:%02d:%02d hrs', $hours, $minutes, $seconds);
}





public function getBreakTimeSinceLastClockInAttribute($intern_id)
{
    $timezone = 'Asia/Kolkata';

    // Find the most recent "Clock In"
    $lastClockIn = EmployeeAttendenceTimeLog::where('organization_person_id', $intern_id)
        ->where('attendance_log_type', 'Clock In')
        ->orderByDesc('attendance_log_time')
        ->first();

    if (!$lastClockIn) {
        return '00:00:00 hrs';
    }

    // Get all logs after this clock in
    $attendanceLogs = EmployeeAttendenceTimeLog::where('organization_person_id', $intern_id)
        ->where('attendance_log_time', '>=', $lastClockIn->attendance_log_time)
        ->orderBy('attendance_log_time')
        ->get();

    $totalBreakSeconds = 0;

    // Loop through each "Break Start" and find corresponding "Break End"
    $breakStarts = $attendanceLogs->where('attendance_log_type', 'Break Start');
    foreach ($breakStarts as $breakStart) {
        $breakEnd = $attendanceLogs
            ->where('attendance_log_type', 'Break End')
            ->where('attendance_log_time', '>', $breakStart->attendance_log_time)
            ->first();

        $breakStartTime = Carbon::parse($breakStart->attendance_log_time, $timezone);
        $breakEndTime = $breakEnd
            ? Carbon::parse($breakEnd->attendance_log_time, $timezone)
            : Carbon::now($timezone); // still on break

        $totalBreakSeconds += $breakStartTime->diffInSeconds($breakEndTime);
    }

    $hours = floor($totalBreakSeconds / 3600);
    $minutes = floor(($totalBreakSeconds % 3600) / 60);
    $seconds = $totalBreakSeconds % 60;

    return sprintf('%02d:%02d:%02d hrs', $hours, $minutes, $seconds);
}



public function getStopCalculateBreakAttribute($intern_id)
{
    $lastBreakLog = EmployeeAttendenceTimeLog::where('organization_person_id', $intern_id)
        ->whereIn('attendance_log_type', ['Break Start', 'Break End'])
        ->orderByDesc('attendance_log_time')
        ->first();

    // If no break logs exist, not on break
    if (!$lastBreakLog) {
        return true; // Stop calculating break
    }

    // If the last log is "Break Start", employee is still on break
    if ($lastBreakLog->attendance_log_type === 'Break Start') {
        return false; // Continue calculating break
    }

    // If the last log is "Break End", stop calculating break
    return true;
}




public function getStopCalculateWorkAttribute($intern_id)
{
    $lastWorkLog = EmployeeAttendenceTimeLog::where('organization_person_id', $intern_id)
        ->whereIn('attendance_log_type', ['Clock In', 'Clock Out'])
        ->orderByDesc('attendance_log_time')
        ->first();

    // If no clock logs exist, stop the work calculation
    if (!$lastWorkLog) {
        return true; // Stop calculating work time
    }

    // If the last log is "Clock In", employee is still working
    if ($lastWorkLog->attendance_log_type === 'Clock In') {
        return false; // Continue calculating work time
    }

    // If the last log is "Clock Out", stop calculating work
    return true;
}


   

    public function getallFilterEmployee(Request $request, $org_id)
    {
        try {
            // Main employee data
            $employee = Interns::with([
               'address.city',
                'organization',
                'OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                },
                'OrgPersons.Person',
                'Mentor' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                },
                'Mentor.OrgPersons.Person',
                'contact',
                'IntershipType',
                'organizationunit',
                'workshift',
                'departmentLocation.department',
                'TodayLatestAttendance',
                'Status',
                'FunctionRole.functionRole',
                'Stages'

            ])->where('organization_id', $org_id)
                ->whereHas('Status', function ($query) {
                    $query->where('internship_status_name', '!=', 'Exited');
                })
                ->get();
            

            if ($employee->isEmpty()) {
                return response()->json([
                    'message' => 'Intern not found.'
                ], 404);
            }


            $mappedEmployees = $employee->map(function ($emp) {
                // Get Person data from OrgPersons.Person relationship
                $person = $emp->OrgPersons?->Person;
                $orgPerson = $emp->OrgPersons;
                
                // Get Mentor Person data
                $mentorPerson = $emp->Mentor?->OrgPersons?->Person;

                // Use Person data for personal information (primary source)
                $firstName = $person?->first_name ?? '';
                $middleName = $person?->middle_name ?? '';
                $lastName = $person?->last_name ?? '';
                $fullName = trim("$firstName $middleName $lastName");
                $gender = $person?->gender ?? '';
                $dateOfBirth = $person?->date_of_birth ?? null;
                $maritalStatus = $person?->marital_status ?? '';
                $profileImageUrl = $person?->profile_image_url ?? '';
                
                // Use person_code from organization_persons (primary source)
                $internCode = $orgPerson?->person_code ?? '';

                $dob = $dateOfBirth ? Carbon::parse($dateOfBirth) : null;
                $joiningDate = $emp->internship_start_date ? Carbon::parse($emp->internship_start_date) : null;

                $age = $dob ? $dob->age : null;
                $workingSince = $joiningDate ? $joiningDate->diff(Carbon::now()) : null;
                
                // Get mentor name from Person data (primary source)
                $mentorFirstName = $mentorPerson?->first_name ?? '';
                $mentorMiddleName = $mentorPerson?->middle_name ?? '';
                $mentorLastName = $mentorPerson?->last_name ?? '';
                $mentorName = trim("$mentorFirstName $mentorMiddleName $mentorLastName");

                $dd = $emp && $emp->TodayLatestAttendance ? $this->Timelogs($emp->TodayLatestAttendance["attendance_log_type"]) : [
                    'clockin' => true,
                    'breakstart' => false,
                    'breakend' => false,
                    'clockout' => false,
                ];





                // return $dd;


                return array_merge([
                    'intern_id' => $emp->intern_id ?? '',
                    'organization_person_id' => $emp->organization_person_id ?? '',
                    'Intern_Code' => $internCode,
                    'Name' => $fullName,
                    'Department' => $emp->departmentLocation->first()?->department?->department_name ?? '',
                    'Gender' => $gender,
                    'Date_of_Birth' => $dateOfBirth,
                    'Age' => $age ?? '',
                    'organization_user_id' => $emp->organization_user_id ?? '',
                    'Marital_Status' => $maritalStatus,
                    'Date_of_Joining' => $emp->internship_start_date
                        ? Carbon::parse($emp->internship_start_date)->format('d-M-Y')
                        : null,
                    'Working_Since' => $workingSince
                        ? $workingSince->y . ' years ' . $workingSince->m . ' months ' . $workingSince->d . ' days'
                        : null,
                    'Organization_Unit' => $emp->organizationunit->unit_name ?? '',
                    'Internship_Type' => $emp->IntershipType->internship_type_name ?? '',
                    'Work_Shift' => $emp->workshift->work_shift_name ?? '',
                    'Personal_Email' => $emp->contact->personal_email ?? '',
                    'Functional_Role' => $emp->FunctionRole->functionRole->functional_role_name ?? '',
                  
                  
                  
                    'Location' => $emp->address?->city?->city_name ?? '',
                    'Mentor' => $mentorName,
                    'profile_image_url' => $profileImageUrl,
                    'Stages' => $emp->Stages->internship_stage_name ?? '',
                    'Status' => $emp->Status->internship_status_name ?? '',
                    'Total_Worked_Time' => $this->getTodayWorkedTimeAttribute($emp->organization_person_id),
                    'Today_Attendance' => $emp->TodayLatestAttendanceLatest,
                    'Total_Breaks'=> $this->getBreakTimeSinceLastClockInAttribute($emp->organization_person_id),
                    'Should_Stop_BreakCal'=> $this->getStopCalculateBreakAttribute($emp->organization_person_id),
                    'Stop_Cal_Work'=> $this->getStopCalculateWorkAttribute($emp->organization_person_id)

                ], $dd);
            });

            return response()->json($mappedEmployees);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage()
            ], 500);
        }
    }




}
