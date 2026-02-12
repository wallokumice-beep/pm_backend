<?php
namespace App\Models\SkillModels;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SkillCategory extends Model
{
    protected $table = 'organization_skill_categories';
    protected $primaryKey = 'organization_skill_category_id';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_configuration_template_id',
        'skill_category_name',
        'skill_category_short_name',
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
        return $this->hasMany(SkillSubCategory::class, 'organization_skill_category_id', 'organization_skill_category_id');
    }

}

