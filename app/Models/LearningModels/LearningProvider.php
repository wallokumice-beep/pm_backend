<?php
namespace App\Models\LearningModels;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class LearningProvider extends Model
{
    use HasFactory;
    protected $table = 'organization_learning_providers';
    protected $primaryKey = 'organization_learning_provider_id';
     public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_learning_provider_type_id',
        'provider_name',
        'provider_short_name',
        'website_url',
        'description',
        'created_by',
    ];

    

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }


    public function SkillProviderType()
    {
        return $this->belongsTo(LearningProviderType::class, 'organization_learning_provider_type_id', 'organization_learning_provider_type_id');


    }

    

    

    
    

    
   
}
