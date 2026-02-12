<?php

namespace App\Models\AttendenceModels;
use App\Models\EmployeesModel\Employees;
use App\Models\InterModel\Interns;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AttendenceOvertimeRecord extends Model
{
    use HasFactory;

    protected $table = 'organization_person_attendance_overtime_records';

    protected $primaryKey = 'organization_person_attendance_overtime_record_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_person_id',
        'organization_id',
        'organization_entity_id',
        'organization_person_attendance_timelog_id',
        'attendance_date',
        'start_time',
        'end_time',
        'overtime_minutes',
        'deviation_reason_id',
        'compensation_type',
        'is_approved',
        'approved_by_organization_person_id',
        'approved_at',
        'remarks'
    ];

    public function Employee()
    {
        return $this->belongsTo(Employees::class, 'organization_person_id', 'organization_person_id');
    }

    public function Intern()
    {
        return $this->belongsTo(Interns::class, 'organization_person_id', 'organization_person_id');
    }

}
