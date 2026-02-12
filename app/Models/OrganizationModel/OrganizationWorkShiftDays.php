<?php
namespace App\Models\OrganizationModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationWorkShiftDays extends Model
{
    use HasFactory;
    protected $table = 'organization_work_shift_days';
    protected $primaryKey = 'organization_work_shift_day_id';
    public $timestamps = true;

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_work_shift_id',
        'day_of_week',
        'is_working_day',
        'working_hours',
        'remarks'
    ];
    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

     public function Workshift()
    {
        return $this->belongsTo(OrganizationWorkShift::class, 'organization_work_shift_id', 'organization_work_shift_id');
    }


   

}
