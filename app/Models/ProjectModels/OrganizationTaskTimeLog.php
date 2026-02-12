<?php

namespace App\Models\ProjectModels;
use App\Models\PersonModel\OrganizationPerson;
use Illuminate\Database\Eloquent\Model;

class OrganizationTaskTimeLog extends Model
{
    protected $table = 'organization_project_task_time_logs';
    protected $primaryKey = 'organization_project_task_time_log_id';

    protected $fillable = [
        'organization_project_task_id',
        'employee_id', // Database column name (will convert from organization_person_id in controller)
        'organization_id',
        'organization_entity_id',
        'organization_project_task_type_id',
        'log_date',
        'start_time',
        'end_time',
        'total_minutes',
        'remarks'
    ];

    protected $casts = [
        'log_date' => 'date',
        // 'start_time' => 'time',
        // 'end_time' => 'time',
        'hours_logged' => 'float',
    ];

    public function task()
    {
        return $this->belongsTo(OrganizationProjectTask::class, 'organization_project_task_id');
    }

    public function employee()
    {
        return $this->belongsTo(\App\Models\EmployeesModel\Employees::class, 'employee_id');
    }

    public function organizationPerson()
    {
        return $this->hasOneThrough(
            OrganizationPerson::class,
            \App\Models\EmployeesModel\Employees::class,
            'employee_id', // Foreign key on employees table
            'organization_person_id', // Foreign key on organization_persons table
            'employee_id', // Local key on organization_project_task_time_logs table
            'organization_person_id' // Local key on employees table
        );
    }
    public function taskType()
    {
        return $this->belongsTo(OrganizationProjectTaskType::class, 'organization_project_task_type_id');
    }
}
