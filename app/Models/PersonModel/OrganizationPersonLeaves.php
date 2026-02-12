<?php
namespace App\Models\PersonModel;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationLeaveCategory;
use App\Models\OrganizationModel\OrganizationLeaveReason;
use App\Models\OrganizationModel\OrganizationLeaveReasonType;
use App\Models\OrganizationModel\OrganizationLeaveType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationPersonLeaves extends Model
{
    use HasFactory;

    protected $table = 'organization_person_leaves';

    protected $primaryKey = 'organization_person_leave_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_person_id',
        'organization_id',
        'organization_leave_type_id',
        'organization_leave_category_id',
        'organization_leave_reason_id',
        'leave_duration_type',
        'total_leave_days',
        'leave_start_date',
        'leave_end_date',
        'total_leave_hours',
        'person_remarks',
        'leave_start_time',
        'leave_end_time',
        'leave_status',
        'approved_by',
        'approval_date',
        'supporting_document_url',
        'rejection_date',
        'rejected_by',
        'leave_rejection_reason',
        'organization_leave_reason_type_id'
    ];

    protected $casts = [
        'leave_start_date' => 'date',
        'leave_end_date' => 'date',
        'approval_date' => 'date',
        'leave_start_time' => 'datetime:H:i:s',
        'leave_end_time' => 'datetime:H:i:s',
        'total_leave_days' => 'decimal:2',
        'total_leave_hours' => 'decimal:2',
    ];

    // Relationships
    public function organizationPerson()
    {
        return $this->belongsTo(OrganizationPerson::class, 'organization_person_id', 'organization_person_id');
    }

    public function RejectedBy()
    {
        return $this->belongsTo(OrganizationPerson::class, 'rejected_by', 'organization_person_id');
    }

    public function ApprovedBy()
    {
        return $this->belongsTo(OrganizationPerson::class, 'approved_by', 'organization_person_id');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function leaveType()
    {
        return $this->belongsTo(OrganizationLeaveType::class, 'organization_leave_type_id', 'organization_leave_type_id');
    }

    public function leaveReasonType()
    {
        return $this->belongsTo(OrganizationLeaveReasonType::class, 'organization_leave_reason_type_id', 'organization_leave_reason_type_id');
    }

    public function leaveCategory()
    {
        return $this->belongsTo(OrganizationLeaveCategory::class, 'organization_leave_category_id', 'organization_leave_category_id');
    }

    public function leaveReason()
    {
        return $this->belongsTo(OrganizationLeaveReason::class, 'organization_leave_reason_id', 'organization_leave_reason_id');
    }

    public function approver()
    {
        return $this->belongsTo(OrganizationPerson::class, 'approved_by', 'organization_person_id');
    }

    protected static function booted()
    {
        static::saving(function ($leave) {
            // Ensure total_leave_days is correctly set
            if ($leave->leave_duration_type === 'half_day') {
                $leave->total_leave_days = 0.5;
            } elseif ($leave->leave_duration_type === 'full_day') {
                // If start and end date are same, 1 day; otherwise calculate days
                $start = \Carbon\Carbon::parse($leave->leave_start_date);
                $end = \Carbon\Carbon::parse($leave->leave_end_date);
                $leave->total_leave_days = $start->diffInDays($end) + 1; // inclusive
            }
        });
    }
}

