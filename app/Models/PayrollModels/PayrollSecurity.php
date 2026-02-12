<?php

namespace App\Models\PayrollModels;
use App\Models\EmployeesModel\Employees;
use App\Models\OrganizationModel\Organization;
use App\Models\PersonModel\OrganizationPerson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollSecurity extends Model
{
    use HasFactory;
    protected $table = 'organization_payroll_securities';
    protected $primaryKey = 'organization_payroll_security_id';
    public $incrementing = true;
    protected $keyType = 'int';
    protected $fillable = [
        'organization_entity_id',
        'organization_id',
        'organization_person_id',
        'security_amount',
        'balance_amount',
        'recovery_months',
        'installment_amount',
        'recovery_start_month',
        'status',
        'remarks',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function OrganizationPerson()
    {
        return $this->belongsTo(OrganizationPerson::class, 'organization_person_id', 'organization_person_id');
    }

}
