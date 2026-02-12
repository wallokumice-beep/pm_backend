<?php
namespace App\Models\InterModel;
use App\Models\FunctionalModels\FunctionalRoleSpecifization;
use App\Models\FunctionalModels\OrganizationFunctionalRoles;
use App\Models\InterModel\Interns;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InternFunctionRole extends Model
{
    use HasFactory;
    protected $table = 'intern_functional_roles';
    protected $primaryKey = 'intern_functional_role_id';
     public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_person_id',
        'organization_functional_role_id',
        'organization_functional_role_specialization_id',
        'is_primary',
        'is_active',
        'assigned_on',
        'unassigned_on',
        'organization_id',
        'organization_entity_id'
    ];

    

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function functionRole()
    {
        return $this->belongsTo(OrganizationFunctionalRoles::class, 'organization_functional_role_id', 'organization_functional_role_id');
    }


    


        public function RoleSpecialization()
    {
        return $this->belongsTo(FunctionalRoleSpecifization::class, 'organization_functional_role_specialization_id', 'organization_functional_role_specialization_id');
    }

    


       public function Intern()
    {
        return $this->belongsTo(Interns::class, 'organization_person_id', 'organization_person_id');
    }
    
    

    
   
}
