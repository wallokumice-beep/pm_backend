<?php

namespace App\Models\AttendenceModels;
use App\Models\EmployeesModel\Employees;
use App\Models\InterModel\Interns;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AttendenceDeviationRecord extends Model
{
    use HasFactory;
    protected $table = 'organization_person_attendance_deviation_records';
    protected $primaryKey = 'organization_person_attendance_deviation_record_id';
    public $incrementing = true;
    protected $keyType = 'int';
    protected $fillable = [
        'organization_id',
        'organization_person_attendance_timelog_id',
        'organization_person_id',
        'organization_entity_id',
        'attendance_date',
        'deviation_reason_type_id',
        'deviation_reason_id',
        'expected_time',
        'actual_time',
        'expected_time',
        'deviation_minutes',
        'reference_point',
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
