<?php
namespace App\Models\SkillModels;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SkillElementGroup extends Model
{
    protected $table = 'organization_skill_element_groups';
    protected $primaryKey = 'organization_skill_element_group_id';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_configuration_template_id',
        'skill_element_group_name',
        'skill_element_group_short_name',
        'description',
        'created_by',
       
    ];


    public $timestamps = true;

    // Relationships

    

    public function Organization(): HasMany
    {
        return $this->hasMany(Organization::class, 'organization_id');
    }

    public function Elements()
    {
        return $this->hasMany(SkillElement::class, 'organization_skill_element_group_id', 'organization_skill_element_group_id');
    }


}

