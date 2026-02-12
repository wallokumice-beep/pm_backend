<?php
namespace App\Models\LearningModels;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LearningResources extends Model
{
    use HasFactory;
    protected $table = 'organization_learning_resources';
    protected $primaryKey = 'organization_learning_resource_id';
     public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_learning_provider_id',
        'resource_title',
        'resource_type',
        'difficulty_level',
        'resource_url',
        'duration_minutes',
        'resource_cost_type',
        'cost',
        'certification_available',
        'tags',
        'description'
    ];

    

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    

      public function Provider()
    {
        return $this->belongsTo(LearningProvider::class, 'organization_learning_provider_id', 'organization_learning_provider_id');
    }

    

    

    
    

    
   
}
