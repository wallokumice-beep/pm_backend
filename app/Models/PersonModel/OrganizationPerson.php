<?php
namespace App\Models\PersonModel;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class OrganizationPerson extends Model
{
    use HasFactory;

    // Table name (optional if Laravel can't infer it)
    protected $table = 'organization_persons';

    // Primary key
    protected $primaryKey = 'organization_person_id';

    public $incrementing = true;
    protected $keyType = 'int';

    // Fillable fields
    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'person_id',
        'person_type_id',
        'person_code',
        'organization_join_date',
        'organization_exit_date',
        'is_active',
        'organization_user_id',
    ];

    // Relationships
   
    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }


    public function OrganizationUser()
    {
        return $this->belongsTo(OrganizationUser::class, 'organization_user_id', 'organization_user_id');
    }


    public function Person()
    {
        return $this->belongsTo(Person::class, 'person_id', 'person_id');
    }

    /**
     * Employee record linked to this organization person (employees.organization_person_id = organization_persons.organization_person_id)
     */
    public function employee()
    {
        return $this->hasOne(\App\Models\EmployeesModel\Employees::class, 'organization_person_id', 'organization_person_id');
    }

    /**
     * Intern record linked to this organization person (interns.organization_person_id = organization_persons.organization_person_id)
     */
    public function intern()
    {
        return $this->hasOne(\App\Models\InterModel\Interns::class, 'organization_person_id', 'organization_person_id');
    }
}
