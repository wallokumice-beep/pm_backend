<?php

namespace App\Models\OrganizationModel;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationWorkModelDays extends Model
{
    use HasFactory;
    protected $table = 'organization_work_model_days';
    protected $primaryKey = 'organization_work_model_day_id';
    public $timestamps = true;

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_work_model_id',
        'day_of_week',
        'is_working_day',
        'remarks'
    ];
    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function WorkModel()
    {
        return $this->belongsTo(OrganizationWorkModel::class, 'organization_work_model_id', 'organization_work_model_id');
    }
}
