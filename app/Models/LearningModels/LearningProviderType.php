<?php
namespace App\Models\LearningModels;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LearningProviderType extends Model
{
    use HasFactory;
    protected $table = 'organization_learning_provider_types';
    protected $primaryKey = 'organization_learning_provider_type_id';
     public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'provider_type_name',
        'provider_type_short_name',
        'description',
        'created_by',
    ];

    

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    

    

    
    

    
   
}
