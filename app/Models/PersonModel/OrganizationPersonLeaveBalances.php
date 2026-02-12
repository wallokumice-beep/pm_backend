<?php

namespace App\Models\PersonModel;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationLeaveType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationPersonLeaveBalances extends Model
{
    use HasFactory;

    protected $table = 'organization_person_leave_balances';

    protected $primaryKey = 'organization_person_leave_balance_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_person_id',
        'organization_id',
        'organization_entity_id',
        'organization_leave_type_id',
        'leave_period_start_date',
        'leave_period_end_date',
        'entitled_days',
        'carry_forward_days',
        'leave_taken_days',
        'encashed_days',
        'adjusted_days',
        // Note: balance_days is a generated column, so it's not in fillable
        'last_updated_at'
    ];

    // Relationships
    public function organizationPerson()
    {
        return $this->belongsTo(OrganizationPerson::class, 'organization_person_id', 'organization_person_id');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function leaveType()
    {
        return $this->belongsTo(OrganizationLeaveType::class, 'organization_leave_type_id', 'organization_leave_type_id');
    }
}

