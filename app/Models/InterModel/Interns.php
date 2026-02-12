<?php

namespace App\Models\InterModel;

use App\Models\EmployeesModel\Employees;
use App\Models\OrganizationModel\Organization;
use App\Models\PersonModel\OrganizationPerson;
use App\Models\OrganizationModel\OrganizationDepartmentLocation;
use App\Models\OrganizationModel\OrganizationUnits;
use App\Models\OrganizationModel\OrganizationWorkShift;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Interns extends Model
{
    use HasFactory;

    protected $table = 'interns';

    protected $primaryKey = 'intern_id';

    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'intern_code',
        'first_name',
        'middle_name',
        'last_name',
        'date_of_birth',
        'gender',
        'marital_status',
        'profile_image_url',
        'organization_unit_id',
        'organization_department_location_id',
        'organization_internship_type_id',
        'organization_person_id',
        'organization_internship_stage_id',
        'organization_internship_status_id',
        'internship_start_date',
        'internship_end_date',
        'stipend_amount',
        'mentor_organization_person_id',
        'organization_user_id',
        'organization_work_shift_id',
        'is_paid'
    ];







    public function OrgPersons()
{
    return $this->belongsTo(OrganizationPerson::class, 'organization_person_id', 'organization_person_id');
}



    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }


    // profile_image_url is now stored in Person table, not interns table
    // public function getProfileImageUrlAttribute($value)
    // {
    //     return $value ? asset('storage/' . $value) : null;
    // }

    //   for online       

    // public function getProfileImageUrlAttribute($value)
    // {
    //     return $value ? asset('storage/app/public/interns/' . $value) : null;
    // }

    public function organizationUnit()
    {
        return $this->belongsTo(OrganizationUnits::class, 'organization_unit_id', 'organization_unit_id');
    }

    public function address()
    {
        return $this->belongsTo(InternAddress::class, 'organization_person_id', 'organization_person_id');
    }


    public function departmentLocation()
    {
        return $this->hasMany(OrganizationDepartmentLocation::class, 'organization_department_location_id', 'organization_department_location_id');
    }

    public function IntershipType()
    {
        return $this->belongsTo(IntershipTypes::class, 'organization_internship_type_id', 'organization_internship_type_id');
    }






    public function Attendance()
    {
        return $this->hasMany(\App\Models\AttendenceModels\EmployeeAttendenceTimeLog::class, 'organization_person_id', 'organization_person_id');
    }


    public function TodayLatestAttendance()
    {
        return $this->hasOne(\App\Models\AttendenceModels\EmployeeAttendenceTimeLog::class, 'organization_person_id', 'organization_person_id')
            ->whereDate('created_at', Carbon::today())
            ->latest('created_at');
    }


    public function TodayLatestAttendanceLatest()
    {
        return $this->hasMany(\App\Models\AttendenceModels\EmployeeAttendenceTimeLog::class, 'organization_person_id', 'organization_person_id')
            ->whereDate('created_at', Carbon::today())
            ->latest('created_at');
    }




    public function getTodayWorkedTimeAttribute()
    {
        $attendanceLogs = \App\Models\AttendenceModels\EmployeeAttendenceTimeLog::where('organization_person_id', $this->organization_person_id)
            ->whereDate('created_at', Carbon::today())
            ->orderBy('created_at')
            ->get();

        if ($attendanceLogs->isEmpty()) {
            return '00:00 hrs';
        }

        $clockIn = $attendanceLogs->where('attendance_log_type', 'Clock In')->first();
        $clockOut = $attendanceLogs->where('attendance_log_type', 'Cleock Out')->last();

        $startTime = $clockIn ? Carbon::parse($clockIn->created_at) : null;
        $endTime = $clockOut ? Carbon::parse($clockOut->created_at) : Carbon::now();

        if (!$startTime) {
            return '00:00 hrs';
        }

        $totalWorkedSeconds = $startTime->diffInSeconds($endTime);

        // Subtract all break durations
        $breakStarts = $attendanceLogs->where('attendance_log_type', 'Break Start');
        foreach ($breakStarts as $breakStart) {
            $breakEnd = $attendanceLogs
                ->where('attendance_log_type', 'Break End')
                ->where('created_at', '>', $breakStart->created_at)
                ->first();

            if ($breakEnd) {
                $totalWorkedSeconds -= Carbon::parse($breakStart->created_at)
                    ->diffInSeconds(Carbon::parse($breakEnd->created_at));
            }
        }

        $hours = floor($totalWorkedSeconds / 3600);
        $minutes = floor(($totalWorkedSeconds % 3600) / 60);

        return sprintf('%02d:%02d hrs', $hours, $minutes);
    }






    public function Status()
    {
        return $this->belongsTo(IntershipStatus::class, 'organization_internship_status_id', 'organization_internship_status_id');
    }

    public function Stages()
    {
        return $this->belongsTo(InternStages::class, 'organization_internship_stage_id', 'organization_internship_stage_id');
    }

    public function workShift()
    {
        return $this->belongsTo(OrganizationWorkShift::class, 'organization_work_shift_id', 'organization_work_shift_id');
    }

    public function Mentor()
    {
        return $this->belongsTo(Employees::class, 'mentor_organization_person_id', 'organization_person_id');
    }

    public function Education()
    {
        return $this->belongsTo(InternEducation::class, 'organization_person_id', 'organization_person_id');
    }


    public function FunctionRole()
    {
        return $this->belongsTo(InternFunctionRole::class, 'organization_person_id', 'organization_person_id');
    }




    public function contact()
    {
        return $this->belongsTo(InternContact::class, 'organization_person_id', 'organization_person_id');
    }
}
