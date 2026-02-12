<?php

namespace App\Http\Controllers\EmployeeController;
use App\Models\AttendenceModels\EmployeeAttendenceTimeLog;
use App\Models\EmployeesModel\Employees;
use App\Models\OrganizationModel\OrganizationEmployementType;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use PhpParser\Node\Stmt\Return_;

class EmployeeFilterControler extends Controller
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


    public function getTodayWorkedTimeAttribute($employee_id)
    {
        // Set timezone to IST
        $timezone = 'Asia/Kolkata';
        // Get the most recent "Clock In" for this employee
        $lastClockIn = EmployeeAttendenceTimeLog::where('organization_person_id', $employee_id)
            ->where('attendance_log_type', 'Clock In')
            ->orderByDesc('attendance_log_time')
            ->first();

        if (!$lastClockIn) {
            return '00:00:00 hrs';
        }

        // Get all logs after this last Clock In
        $attendanceLogs = EmployeeAttendenceTimeLog::where('organization_person_id', $employee_id)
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



    public function getBreakTimeSinceLastClockInAttribute($employee_id)
    {
        $timezone = 'Asia/Kolkata';

        // Find the most recent "Clock In"
        $lastClockIn = EmployeeAttendenceTimeLog::where('organization_person_id', $employee_id)
            ->where('attendance_log_type', 'Clock In')
            ->orderByDesc('attendance_log_time')
            ->first();

        if (!$lastClockIn) {
            return '00:00:00 hrs';
        }

        // Get all logs after this clock in
        $attendanceLogs = EmployeeAttendenceTimeLog::where('organization_person_id', $employee_id)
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



public function getStopCalculateBreakAttribute($employee_id)
{
    $lastBreakLog = EmployeeAttendenceTimeLog::where('organization_person_id', $employee_id)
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




public function getStopCalculateWorkAttribute($employee_id)
{
    $lastWorkLog = EmployeeAttendenceTimeLog::where('organization_person_id', $employee_id)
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
            $employee = Employees::with(
                'workmodel',
                'address.city',
                'organization',
                'OrgPersons.Person',
                'manager.OrgPersons.Person',
                'contact',
                'designation',
                'employemnettype',
                'organizationunit',
                'workshift',
                'departmentLocation.department',
                'TodayLatestAttendance',
                'employmentsatus',
                'Stages'
            )->where('organization_id', $org_id)
                ->where(function ($query) {
                    // Include employees with NULL employment status OR status that is not 'Exited'
                    $query->whereNull('organization_employment_status_id')
                          ->orWhereHas('employmentsatus', function ($statusQuery) {
                              $statusQuery->where('employment_status_name', '!=', 'Exited');
                          });
                })
                ->get();

            if ($employee->isEmpty()) {
                return response()->json([
                    'message' => 'No employees found.',
                    'data' => []
                ], 200);
            }


            $mappedEmployees = $employee->map(function ($emp) {
                // Get Person data from OrgPersons.Person relationship
                $person = $emp->OrgPersons?->Person;
                $orgPerson = $emp->OrgPersons;
                
                // Calculate age from Person date_of_birth
                $dob = $person?->date_of_birth ? Carbon::parse($person->date_of_birth) : null;
                $joiningDate = $emp->date_of_joining ? Carbon::parse($emp->date_of_joining) : null;

                $age = $dob ? $dob->age : null;
                $workingSince = $joiningDate ? $joiningDate->diff(Carbon::now()) : null;

                $dd = $emp && $emp->TodayLatestAttendance ? $this->Timelogs($emp->TodayLatestAttendance["attendance_log_type"]) : [
                    'clockin' => true,
                    'breakstart' => false,
                    'breakend' => false,
                    'clockout' => false,
                ];

                // return $dd;
                return array_merge([
                    'employee_id' => $emp->employee_id ?? '',
                    'id' => $emp->organization_person_id ?? '',
                    'Employee_Code' => $orgPerson?->person_code ?? '',
                    'Name' => trim(($person?->first_name ?? '') . ' ' . ($person?->middle_name ?? '') . ' ' . ($person?->last_name ?? '')),
                    'Department' => $emp->departmentLocation->first()?->department?->department_name ?? '',
                    'Department_Short_Name' => $emp->departmentLocation->first()?->department?->department_short_name ?? '',
                    'Designation' => $emp->designation->designation_name ?? '',
                    'Designation_Short_Name' => $emp->designation->designation_short_name ?? '',
                    'Gender' => $person?->gender ?? '',
                    'Date_of_Birth' => $person?->date_of_birth ?? '',
                    'Age' => $age ?? '',
                    'organization_user_id' => $emp->organization_user_id ?? '',
                    'Marital_Status' => $person?->marital_status ?? '',
                    'Date_of_Joining' => $emp->date_of_joining
                        ? Carbon::parse($emp->date_of_joining)->format('d-M-Y')
                        : null,
                    'Working_Since' => $workingSince
                        ? $workingSince->y . ' years ' . $workingSince->m . ' months ' . $workingSince->d . ' days'
                        : null,
                    'Organization_Unit' => $emp->organizationunit->unit_name ?? '',
                    'Employment_Type' => $emp->employemnettype->employment_type_name ?? '',
                    'Work_Model' => $emp->workmodel->work_model_name ?? '',
                    'Work_Shift' => $emp->workshift->work_shift_name ?? '',
                    'Personal_Email' => $emp->contact->personal_email ?? '',
                    'Personal_Phone_No.' => $emp->contact->personal_phone_number ?? '',
                    'Work_Email' => $emp->contact->work_email ?? '',
                    'Work_Phone_No' => $emp->contact->work_phone_number ?? '',
                    'Location' => $emp->address?->city?->city_name ?? '',
                    'Reporting_Manager' => trim(($emp->manager?->OrgPersons?->Person?->first_name ?? '') . ' ' . ($emp->manager?->OrgPersons?->Person?->middle_name ?? '') . ' ' . ($emp->manager?->OrgPersons?->Person?->last_name ?? '')),
                    'profile_image_url' => $person?->profile_image_url ?? '',
                    'Stages' => $emp->Stages->employment_stage_name ?? '',
                    'Status' => $emp->employmentsatus->employment_status_name ?? '',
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


public function getFreelanceEmployees(Request $request, $org_id)
{
    try {
        // Find the Freelance employment type for this organization
        $freelanceType = OrganizationEmployementType::where('organization_id', $org_id)
            ->where(function($query) {
                $query->where('employment_type_name', 'Freelance')
                      ->orWhere('employment_type_name', 'LIKE', '%freelance%');
            })
            ->first();

        if (!$freelanceType) {
            return response()->json([
                'message' => 'Freelance employment type not found.'
            ], 404);
        }

        // Get all freelance employees
        $employees = Employees::with(
            'workmodel',
            'address.city',
            'organization',
            'OrgPersons.Person',
            'manager.OrgPersons.Person',
            'contact',
            'designation',
            'employemnettype',
            'organizationunit',
            'workshift',
            'departmentLocation.department',
            'TodayLatestAttendance',
            'employmentsatus'
        )
        ->where('organization_id', $org_id)
        ->where('organization_employment_type_id', $freelanceType->organization_employment_type_id)
        ->where(function ($query) {
            // Include employees with NULL employment status OR status that is not 'Exited'
            $query->whereNull('organization_employment_status_id')
                  ->orWhereHas('employmentsatus', function ($statusQuery) {
                      $statusQuery->where('employment_status_name', '!=', 'Exited');
                  });
        })
        ->get();

        if ($employees->isEmpty()) {
            return response()->json([
                'message' => 'No freelance employees found.',
                'data' => []
            ], 200);
        }

        // Format the data
        $mappedEmployees = $employees->map(function ($emp) {
            // Get Person data from OrgPersons.Person relationship
            $person = $emp->OrgPersons?->Person;
            $orgPerson = $emp->OrgPersons;
            
            // Calculate age from Person date_of_birth
            $dob = $person?->date_of_birth ? Carbon::parse($person->date_of_birth) : null;
            $joiningDate = $emp->date_of_joining ? Carbon::parse($emp->date_of_joining) : null;

            $age = $dob ? $dob->age : null;
            $workingSince = $joiningDate ? $joiningDate->diff(Carbon::now()) : null;

            $dd = $emp && $emp->TodayLatestAttendance
                ? $this->Timelogs($emp->TodayLatestAttendance["attendance_log_type"])
                : [
                    'clockin' => true,
                    'breakstart' => false,
                    'breakend' => false,
                    'clockout' => false,
                ];

            return array_merge([
                'Employee_Code' => $orgPerson?->person_code ?? '',
                'Name' => trim(($person?->first_name ?? '') . ' ' . ($person?->middle_name ?? '') . ' ' . ($person?->last_name ?? '')),
                'Department' => $emp->departmentLocation->first()?->department?->department_name ?? '',
                'Designation' => $emp->designation->designation_name ?? '',
                'Gender' => $person?->gender ?? '',
                'Date_of_Birth' => $person?->date_of_birth ?? '',
                'Age' => $age,
                'organization_user_id' => $emp->organization_user_id ?? '',
                'Marital_Status' => $person?->marital_status ?? '',
                'Date_of_Joining' => $emp->date_of_joining
                    ? Carbon::parse($emp->date_of_joining)->format('d-M-Y')
                    : null,
                'Working_Since' => $workingSince
                    ? $workingSince->y . ' years ' . $workingSince->m . ' months ' . $workingSince->d . ' days'
                    : null,
                'Organization_Unit' => $emp->organizationunit->unit_name ?? '',
                'Employment_Type' => $emp->employemnettype->employment_type_name ?? '',
                'Work_Model' => $emp->workmodel->work_model_name ?? '',
                'Work_Shift' => $emp->workshift->work_shift_name ?? '',
                'Personal_Email' => $emp->contact->personal_email ?? '',
                'Personal_Phone_No.' => $emp->contact->personal_phone_number ?? '',
                'Work_Email' => $emp->contact->work_email ?? '',
                'Work_Phone_No' => $emp->contact->work_phone_number ?? '',
                'Location' => $emp->address?->city?->city_name ?? '',
                'Reporting_Manager' => trim(($emp->manager?->OrgPersons?->Person?->first_name ?? '') . ' ' . ($emp->manager?->OrgPersons?->Person?->middle_name ?? '') . ' ' . ($emp->manager?->OrgPersons?->Person?->last_name ?? '')),
                'profile_image_url' => $person?->profile_image_url ?? ''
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


public function getallFilterEmployeewithFreelance(Request $request, $org_id)
{
    try {
        // Find the Freelance employment type ID to exclude
        $freelanceType = OrganizationEmployementType::where('organization_id', $org_id)
            ->where(function($query) {
                $query->where('employment_type_name', 'Freelance')
                      ->orWhere('employment_type_name', 'LIKE', '%freelance%');
            })
            ->first();

        // Build query for all employees EXCEPT freelance
        $query = Employees::with(
            'workmodel',
            'address.city',
            'organization',
            'OrgPersons.Person',
            'manager.OrgPersons.Person',
            'contact',
            'designation',
            'employemnettype',
            'organizationunit',
            'workshift',
            'departmentLocation.department',
            'TodayLatestAttendance',
            'employmentsatus'
        )->where('organization_id', $org_id);

        // Exclude freelance employees if freelance type exists
        if ($freelanceType) {
            $query->where('organization_employment_type_id', '!=', $freelanceType->organization_employment_type_id);
        }

        // Include employees with NULL employment status OR status that is not 'Exited'
        $query->where(function ($q) {
            $q->whereNull('organization_employment_status_id')
              ->orWhereHas('employmentsatus', function ($statusQuery) {
                  $statusQuery->where('employment_status_name', '!=', 'Exited');
              });
        });

        $employee = $query->get();

        if ($employee->isEmpty()) {
            return response()->json([
                'message' => 'No employees found.',
                'data' => []
            ], 200);
        }

        $mappedEmployees = $employee->map(function ($emp) {
            // Get Person data from OrgPersons.Person relationship
            $person = $emp->OrgPersons?->Person;
            $orgPerson = $emp->OrgPersons;
            
            // Calculate age from Person date_of_birth
            $dob = $person?->date_of_birth ? Carbon::parse($person->date_of_birth) : null;
            $joiningDate = $emp->date_of_joining ? Carbon::parse($emp->date_of_joining) : null;

            $age = $dob ? $dob->age : null;
            $workingSince = $joiningDate ? $joiningDate->diff(Carbon::now()) : null;

            $dd = $emp && $emp->TodayLatestAttendance 
                ? $this->Timelogs($emp->TodayLatestAttendance["attendance_log_type"]) 
                : [
                    'clockin' => true,
                    'breakstart' => false,
                    'breakend' => false,
                    'clockout' => false,
                ];

            return array_merge([
                'Employee_Code' => $orgPerson?->person_code ?? '',
                'Name' => trim(($person?->first_name ?? '') . ' ' . ($person?->middle_name ?? '') . ' ' . ($person?->last_name ?? '')),
                'Department' => $emp->departmentLocation->first()?->department?->department_name ?? '',
                'Designation' => $emp->designation->designation_name ?? '',
                'Gender' => $person?->gender ?? '',
                'Date_of_Birth' => $person?->date_of_birth ?? '',
                'Age' => $age,
                'organization_user_id' => $emp->organization_user_id ?? '',
                'Marital_Status' => $person?->marital_status ?? '',
                'Date_of_Joining' => $emp->date_of_joining
                    ? Carbon::parse($emp->date_of_joining)->format('d-M-Y')
                    : null,
                'Working_Since' => $workingSince
                    ? $workingSince->y . ' years ' . $workingSince->m . ' months ' . $workingSince->d . ' days'
                    : null,
                'Organization_Unit' => $emp->organizationunit->unit_name ?? '',
                'Employment_Type' => $emp->employemnettype->employment_type_name ?? '',
                'Work_Model' => $emp->workmodel->work_model_name ?? '',
                'Work_Shift' => $emp->workshift->work_shift_name ?? '',
                'Personal_Email' => $emp->contact->personal_email ?? '',
                'Personal_Phone_No.' => $emp->contact->personal_phone_number ?? '',
                'Work_Email' => $emp->contact->work_email ?? '',
                'Work_Phone_No' => $emp->contact->work_phone_number ?? '',
                'Location' => $emp->address?->city?->city_name ?? '',
                'Reporting_Manager' => trim(($emp->manager?->OrgPersons?->Person?->first_name ?? '') . ' ' . ($emp->manager?->OrgPersons?->Person?->middle_name ?? '') . ' ' . ($emp->manager?->OrgPersons?->Person?->last_name ?? '')),
                'profile_image_url' => $person?->profile_image_url ?? ''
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
