<?php
namespace App\Models\EmployeesModel;
use App\Models\AttendenceModels\EmployeeAttendenceTimeLog;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationBusinessDivision;
use App\Models\OrganizationModel\OrganizationBusinessUnit;
use App\Models\OrganizationModel\OrganizationDepartment;
use App\Models\OrganizationModel\OrganizationDepartmentLocation;
use App\Models\OrganizationModel\OrganizationDesignation;
use App\Models\OrganizationModel\OrganizationEmployementStatus;
use App\Models\OrganizationModel\OrganizationEmployementType;
use App\Models\OrganizationModel\OrganizationEmploymentCategory;
use App\Models\OrganizationModel\OrganizationEmploymentStages;
use App\Models\OrganizationModel\OrganizationUnits;
use App\Models\OrganizationModel\OrganizationWorkModel;
use App\Models\OrganizationModel\OrganizationWorkShift;
use App\Models\EmployeesModel\EmployeeAddress;
use App\Models\EmployeesModel\EmployeeExperience;
use App\Models\EmployeesModel\EmployeeContact;
use App\Models\EmployeesModel\EmployeeFamilyMember;
use App\Models\EmployeesModel\EmployeeEducation;
use App\Models\PersonModel\OrganizationPerson;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class Employees extends Model
{
    use HasFactory;
    protected $table = 'employees';
    protected $primaryKey = 'employee_id';
    public $incrementing = true;
    protected $keyType = 'int';
    protected $fillable = [
        'organization_id',
        'employee_code',
        'first_name',
        'middle_name',
        'last_name',
        'date_of_birth',
        'gender',
        'marital_status',
        'profile_image_url',
        'organization_entity_id',
        'organization_unit_id',
        'organization_department_location_id',
        'organization_designation_id',
        'organization_employment_type_id',
        'organization_work_model_id',
        'organization_work_shift_id',
        'organization_employment_status_id',
        'organization_employment_stage_id',
        'organization_employment_category_id',
        'date_of_joining',
        'reporting_manager_id',
        'organization_user_id',
        'is_deleted',
        'organization_person_id'
    ];

    protected $casts = [
        // 'date_of_birth' => 'date',
        // 'date_of_joining' => 'date',
        'disability_flag' => 'boolean',
    ];



    // Example relationships
    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function leaveBalances()
    {
        return $this->hasMany(\App\Models\PersonModel\OrganizationPersonLeaveBalances::class, 'organization_person_id', 'organization_person_id');
    }


    public function Attendance()
    {
        return $this->hasMany(EmployeeAttendenceTimeLog::class, 'organization_person_id', 'organization_person_id');
    }


    public function TodayLatestAttendance()
    {
        return $this->hasOne(EmployeeAttendenceTimeLog::class, 'organization_person_id', 'organization_person_id')
            ->whereDate('created_at', Carbon::today())
            ->latest('created_at');
    }


    public function TodayLatestAttendanceLatest()
    {
        return $this->hasMany(EmployeeAttendenceTimeLog::class, 'organization_person_id', 'organization_person_id')
            ->whereDate('created_at', Carbon::today())
            ->latest('created_at');
    }




    public function getTodayWorkedTimeAttribute()
{
    $attendanceLogs = EmployeeAttendenceTimeLog::where('organization_person_id', $this->organization_person_id)
        ->whereDate('created_at', Carbon::today())
        ->orderBy('created_at')
        ->get();

    if ($attendanceLogs->isEmpty()) {
        return '00:00 hrs';
    }

    $clockIn = $attendanceLogs->where('attendance_log_type', 'clock_in')->first();
    $clockOut = $attendanceLogs->where('attendance_log_type', 'clock_out')->last();

    $startTime = $clockIn ? Carbon::parse($clockIn->created_at) : null;
    $endTime = $clockOut ? Carbon::parse($clockOut->created_at) : Carbon::now();

    if (!$startTime) {
        return '00:00 hrs';
    }

    $totalWorkedSeconds = $startTime->diffInSeconds($endTime);

    // Subtract all break durations
    $breakStarts = $attendanceLogs->where('attendance_log_type', 'break_start');
    foreach ($breakStarts as $breakStart) {
        $breakEnd = $attendanceLogs
            ->where('attendance_log_type', 'break_end')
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




    public function businessunit()
    {
        return $this->belongsTo(OrganizationBusinessUnit::class, 'organization_business_unit_id', 'organization_business_unit_id');
    }

    public function Stages()
    {
        return $this->belongsTo(OrganizationEmploymentStages::class, 'organization_employment_stage_id', 'organization_employment_stage_id');
    }

    // profile_image_url is now stored in Person table, not employees table
    // public function getProfileImageUrlAttribute($value)
    // {
    //     return $value ? asset('storage/' . $value) : null;
    // }

    //   for online       

    //    public function getProfileImageUrlAttribute($value)
    // {
    //     return $value ? asset('storage/app/public/employees/' . $value) : null;
    // }



    public function departmentLocation()
    {
        return $this->hasMany(OrganizationDepartmentLocation::class, 'organization_department_location_id', 'organization_department_location_id');
    }


    public function address()
    {
        return $this->belongsTo(EmployeeAddress::class, 'organization_person_id', 'organization_person_id');
    }

    public function Category()
    {
        return $this->belongsTo(OrganizationEmploymentCategory::class, 'organization_employment_category_id', 'organization_employment_category_id');
    }


    public function businessdivision()
    {
        return $this->belongsTo(OrganizationBusinessDivision::class, 'organization_business_division_id', 'organization_business_division_id');
    }

     public function Education()
    {
        return $this->hasMany(EmployeeEducation::class, 'organization_person_id', 'organization_person_id');
    }



    public function contact()
    {
        return $this->belongsTo(EmployeeContact::class, 'organization_person_id', 'organization_person_id');
    }



    public function designation()
    {
        return $this->belongsTo(OrganizationDesignation::class, 'organization_designation_id', 'organization_designation_id');
    }

    public function employemnettype()
    {
        return $this->belongsTo(OrganizationEmployementType::class, 'organization_employment_type_id', 'organization_employment_type_id');
    }

    public function workmodel()
    {
        return $this->belongsTo(OrganizationWorkModel::class, 'organization_work_model_id', 'organization_work_model_id');
    }

    public function organizationunit()
    {
        return $this->belongsTo(OrganizationUnits::class, 'organization_unit_id', 'organization_unit_id');
    }



    public function OrgPersons()
    {
        return $this->belongsTo(OrganizationPerson::class, 'organization_person_id', 'organization_person_id');
    }




        /**
     * Scope to search employees
     */
    public function scopeSearch($query, $search)
    {
        if (!$search) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('organization_person_id', 'LIKE', "%{$search}%")
                ->orWhere('employee_code', 'LIKE', "%{$search}%")
                ->orWhere('full_name', 'LIKE', "%{$search}%")
                ->orWhere('middle_name', 'LIKE', "%{$search}%")
                ->orWhere('last_name', 'LIKE', "%{$search}%");
        });
    }

    /**
     * Scope to filter by gender
     */
    public function scopeByGender($query, $gender)
    {
        if (!$gender) {
            return $query;
        }
        return $query->where('gender', $gender);
    }

    /**
     * Scope to filter by marital status
     */
    public function scopeByMaritalStatus($query, $status)
    {
        if (!$status) {
            return $query;
        }
        return $query->where('marital_status', $status);
    }

    /**
     * Scope to get active employees
     */
    public function scopeActive($query)
    {
        return $query->whereHas('employmentsatus', function ($q) {
            $q->where('employment_status_name', 'Active');
        });
    }




    public function workshift()
    {
        return $this->belongsTo(OrganizationWorkShift::class, 'organization_work_shift_id', 'organization_work_shift_id');
    }

    public function employmentsatus()
    {
        return $this->belongsTo(OrganizationEmployementStatus::class, 'organization_employment_status_id', 'organization_employment_status_id');
    }

    


    public function manager()
    {
        // reporting_manager_id stores organization_person_id, get manager employee
        return $this->belongsTo(Employees::class, 'reporting_manager_id', 'organization_person_id');
    }

    /**
     * Get reporting manager's OrganizationPerson (direct relation)
     * Flow: reporting_manager_id (organization_person_id) -> organization_persons
     */
    public function reportingManagerOrgPerson()
    {
        return $this->belongsTo(OrganizationPerson::class, 'reporting_manager_id', 'organization_person_id');
    }

    /**
     * Get reporting manager's Person data through OrganizationPerson
     * Flow: reporting_manager_id (organization_person_id) -> OrganizationPerson -> Person
     */
    public function reportingManagerPerson()
    {
        return $this->hasOneThrough(
            \App\Models\PersonModel\Person::class,
            OrganizationPerson::class,
            'organization_person_id', // FK on organization_persons
            'person_id', // FK on persons
            'reporting_manager_id', // Local key on employees
            'person_id' // Local key on organization_persons
        );
    }


        public function experience()
    {
        return $this->belongsTo(EmployeeExperience::class, 'organization_person_id', 'organization_person_id');
    }


        public function family()
    {
        return $this->hasMany(EmployeeFamilyMember::class, 'organization_person_id', 'organization_person_id');
    }




    protected static function booted()
{
    // This handles both create and update
    static::saved(function ($employee) {
        $originalLocationId = $employee->getOriginal('organization_department_location_id');
        $currentLocationId  = $employee->organization_department_location_id;

        // If department changed (or first time created), decrement old department
        if ($originalLocationId && $originalLocationId != $currentLocationId) {
            $oldLocation = OrganizationDepartmentLocation::find($originalLocationId);
            if ($oldLocation) {
                OrganizationDepartment::where('organization_department_id', $oldLocation->organization_department_id)
                    ->decrement('department_employees_count');
            }
        }

        // Increment count for new department
        if ($currentLocationId && $originalLocationId != $currentLocationId) {
            $newLocation = OrganizationDepartmentLocation::find($currentLocationId);
            if ($newLocation) {
                OrganizationDepartment::where('organization_department_id', $newLocation->organization_department_id)
                    ->increment('department_employees_count');
            }
        }
    });

    // Handle delete
    static::deleted(function ($employee) {
        $locationId = $employee->getOriginal('organization_department_location_id') 
                      ?? $employee->organization_department_location_id;

        if ($locationId) {
            $loc = OrganizationDepartmentLocation::find($locationId);
            if ($loc) {
                OrganizationDepartment::where('organization_department_id', $loc->organization_department_id)
                    ->decrement('department_employees_count');
            }
        }
    });
}


   




}
