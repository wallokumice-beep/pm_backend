<?php

namespace App\Models\PayrollModels;
use App\Models\EmployeesModel\Employees;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollRunEmployeeComponent extends Model
{
    use HasFactory;
    protected $table = 'organization_payroll_run_employee_components';

    protected $primaryKey = 'organization_payroll_run_employee_component_id';

    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_entity_id',
        'organization_id',
        'organization_payroll_run_employee_id',
        'organization_payroll_component_id',
        'component_type',
        'amount',
        'remarks',
    ];


    public function Organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function PayrollRunEmployee()
    {
        return $this->belongsTo(PayrollRunEmployee::class, 'organization_payroll_run_employee_id', 'organization_payroll_run_employee_id');
    }
    public function PayrollComponent()
    {
        return $this->belongsTo(PayrollComponent::class, 'organization_payroll_component_id', 'organization_payroll_component_id');
    }

}
