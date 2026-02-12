<?php
namespace App\Models\SkillModels;

use App\Models\FunctionalModels\FunctionalRoleSpecifization;
use App\Models\FunctionalModels\OrganizationFunctionalRoles;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FunctionalRoleSkill extends Model
{
    protected $table = 'organization_functional_role_skills';
    protected $primaryKey = 'organization_functional_role_skill_id';
    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_functional_role_id',
        'organization_functional_role_specialization_id',
        'organization_skill_id',
        'is_mandatory',
        'proficiency_level_required',
        'created_by',
       
    ];

   
    public $timestamps = true;

    // Relationships
    public function Organization(): HasMany
    {
        return $this->hasMany(Organization::class, 'organization_id');
    }


     public function Skill()
    {
        return $this->belongsTo(Skills::class, 'organization_skill_id', 'organization_skill_id');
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

