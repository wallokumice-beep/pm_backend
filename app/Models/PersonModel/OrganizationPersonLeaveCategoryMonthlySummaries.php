<?php

namespace App\Models\PersonModel;

use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationLeaveCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationPersonLeaveCategoryMonthlySummaries extends Model
{
    use HasFactory;

    protected $table = 'organization_person_leave_category_monthly_summaries';

    protected $primaryKey = 'organization_person_leave_category_monthly_summary_id';

    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_person_id',
        'organization_id',
        'organization_entity_id',
        'year',
        'month',
        'organization_leave_category_id',
        'total_leaves',
        'approved_leaves',
        'unapproved_leaves',
        'rejected_leaves',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function organizationPerson()
    {
        return $this->belongsTo(OrganizationPerson::class, 'organization_person_id', 'organization_person_id');
    }

    public function leaveCategory()
    {
        return $this->belongsTo(OrganizationLeaveCategory::class, 'organization_leave_category_id', 'organization_leave_category_id');
    }
}

