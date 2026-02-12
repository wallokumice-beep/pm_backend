<?php

namespace App\Models\SkillModels;

use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SkillSubCategory extends Model
{
    protected $table = 'organization_skill_subcategories';
    protected $primaryKey = 'organization_skill_subcategory_id';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_configuration_template_id',
        'organization_skill_category_id',
        'skill_subcategory_name',
        'skill_subcategory_short_name',
        'description',
        'created_by',

    ];


    public $timestamps = true;

    // Relationships



    public function Organization(): HasMany
    {
        return $this->hasMany(Organization::class, 'organization_id');
    }

    public function SkillCategory()
    {
        return $this->hasOne(SkillCategory::class, 'organization_skill_category_id', 'organization_skill_category_id');
    }

    public function skills()
    {
        return $this->hasMany(Skills::class, 'organization_skill_subcategory_id', 'organization_skill_subcategory_id');
    }
}
