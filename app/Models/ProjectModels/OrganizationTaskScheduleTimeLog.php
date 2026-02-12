<?php

namespace App\Models\ProjectModels;
use App\Models\PersonModel\OrganizationPerson;
use Illuminate\Database\Eloquent\Model;

class OrganizationTaskScheduleTimeLog extends Model
{
    protected $table = 'organization_project_task_schedule_time_logs';
    protected $primaryKey = 'organization_project_task_schedule_time_log_id';

    protected $fillable = [
        'organization_project_task_schedule_id',
        'organization_person_id',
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

    public function taskSchedule()
    {
        return $this->belongsTo(OrganizationProjectTaskSchedule::class, 'organization_project_task_schedule_id');
    }

    public function organizationPerson()
    {
        return $this->belongsTo(OrganizationPerson::class, 'organization_person_id');
    }
    public function taskType()
    {
        return $this->belongsTo(OrganizationProjectTaskType::class, 'organization_project_task_type_id');
    }

    
}
