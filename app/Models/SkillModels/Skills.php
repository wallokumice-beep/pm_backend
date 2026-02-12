<?php
namespace App\Models\SkillModels;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Skills extends Model
{
    protected $table = 'organization_skills';
    protected $primaryKey = 'organization_skill_id';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_configuration_template_id',
        'organization_skill_subcategory_id',
        'skill_name',
        'skill_short_name',
        'description',
        'created_by',
       
    ];


    public $timestamps = true;

    // Relationships

    

    public function Organization(): HasMany
    {
        return $this->hasMany(Organization::class, 'organization_id');
    }

    public function SubCategory()
    {
        return $this->belongsTo(SkillSubCategory::class, 'organization_skill_subcategory_id', 'organization_skill_subcategory_id');
    }


}

