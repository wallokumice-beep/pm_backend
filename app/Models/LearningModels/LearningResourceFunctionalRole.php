<?php
namespace App\Models\LearningModels;
use App\Models\FunctionalModels\FunctionalRoleSpecifization;
use App\Models\FunctionalModels\OrganizationFunctionalRoles;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LearningResourceFunctionalRole extends Model
{
    use HasFactory;
    protected $table = 'organization_learning_resource_functional_roles';
    protected $primaryKey = 'organization_learning_resource_functional_role_id';
     public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_learning_resource_id',
        'organization_functional_role_id',
        'organization_functional_role_specialization_id',
        'importance_level',
        'created_by',
    ];

    

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function Resources()
    {
        return $this->belongsTo(LearningResources::class, 'organization_learning_resource_id', 'organization_learning_resource_id');
    }

    public function FunctionalRole()
    {
        return $this->belongsTo(OrganizationFunctionalRoles::class, 'organization_functional_role_id', 'organization_functional_role_id');
    }
  
    public function Specialization()
    {
        return $this->belongsTo(FunctionalRoleSpecifization::class, 'organization_functional_role_specialization_id', 'organization_functional_role_specialization_id');
    }
   
}
