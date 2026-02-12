<?php

namespace App\Models\ProjectModels;

use App\Models\PersonModel\OrganizationPerson;
use Illuminate\Database\Eloquent\Model;

class OrganizationProjectTaskSchedule extends Model
{
    protected $table = 'organization_project_task_schedules';
    protected $primaryKey = 'organization_project_task_schedule_id';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_project_task_id',
        'scheduled_date',
        'scheduled_time',
        'organization_person_id',
        'allocated_minutes',
        'is_reassigned',
        'task_status',
        'status_remarks',
    ];

    protected $casts = [
    'scheduled_date' => 'date:Y-m-d',
        'scheduled_time' => 'datetime:H:i:s',
        'is_reassigned' => 'boolean',
        'allocated_minutes' => 'integer',
    ];

    public $timestamps = true;

    // The project task
    public function timeLogs()
    {
        return $this->hasMany(
            OrganizationTaskScheduleTimeLog::class,
            'organization_project_task_schedule_id',
            'organization_project_task_schedule_id'
        );
    }

    public function task()
    {
        return $this->belongsTo(
            OrganizationProjectTask::class,
            'organization_project_task_id',
            'organization_project_task_id'
        );
    }

    // The employee assigned for that day
    public function employee()
    {
        return $this->belongsTo(\App\Models\EmployeesModel\Employees::class, 'employee_id');
    }

    // Get organization person through employee
    public function organizationPerson()
    {
        return $this->belongsTo(OrganizationPerson::class, 'organization_person_id');
    }
}
