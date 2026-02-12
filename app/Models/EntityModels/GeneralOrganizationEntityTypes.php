<?php
namespace App\Models\EntityModels;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GeneralOrganizationEntityTypes extends Model
{
    use HasFactory;
    protected $table = 'general_organization_entity_types';
    protected $primaryKey = 'general_organization_entity_type_id';
     public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_entity_type_name ',
        'description',
        'parent_organization_entity_type_id ',
    ];

    

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }
   
}
