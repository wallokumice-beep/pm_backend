<?php

namespace App\Models\LearningModels;

use App\Models\OrganizationModel\Organization;
use App\Models\SkillModels\SkillElement;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LearningResourceSkillElement extends Model
{
    use HasFactory;
    protected $table = 'organization_learning_resource_skill_elements';
    protected $primaryKey = 'organization_learning_resource_skill_element_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_learning_resource_id',
        'organization_skill_element_id',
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

     public function SkillElement()
    {
        return $this->belongsTo(SkillElement::class, 'organization_skill_element_id', 'organization_skill_element_id');
    }





}
