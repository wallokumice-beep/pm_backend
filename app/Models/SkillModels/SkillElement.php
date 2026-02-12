<?php
namespace App\Models\SkillModels;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SkillElement extends Model
{
    protected $table = 'organization_skill_elements';
    protected $primaryKey = 'organization_skill_element_id';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_configuration_template_id',
        'organization_skill_element_group_id',
        'skill_element_short_name',
        'skill_element_name',
        'description',
        'created_by',
       
    ];

   
    public $timestamps = true;

    // Relationships
    public function Organization(): HasMany
    {
        return $this->hasMany(Organization::class, 'organization_id');
    }

     public function ElementsGroups()
    {
        return $this->hasMany(SkillElementGroup::class, 'organization_skill_element_group_id', 'organization_skill_element_group_id');
    }


}

