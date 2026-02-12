<?php
namespace App\Models\SkillModels;

use App\Models\FunctionalModels\FunctionalRoleSpecifization;
use App\Models\FunctionalModels\OrganizationFunctionalRoles;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FunctionRoleSkillElement extends Model
{
    protected $table = 'organization_functional_role_skill_elements';
    protected $primaryKey = 'organization_functional_role_skill_element_id';
    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_functional_role_id',
        'organization_functional_role_specialization_id',
        'organization_skill_element_id',
        'requirement_type',
        'proficiency_level_required',
       
    ];

   
    public $timestamps = true;

    // Relationships
    public function Organization(): HasMany
    {
        return $this->hasMany(Organization::class, 'organization_id');
    }


     public function SkillElement()
    {
        return $this->belongsTo(SkillElement::class, 'organization_skill_element_id', 'organization_skill_element_id');
    }

    
     public function RoleSpec()
    {
        return $this->belongsTo(FunctionalRoleSpecifization::class, 'organization_functional_role_specialization_id', 'organization_functional_role_specialization_id');
    }

      public function Role()
    {
        return $this->belongsTo(OrganizationFunctionalRoles::class, 'organization_functional_role_id', 'organization_functional_role_id');
    }

}

