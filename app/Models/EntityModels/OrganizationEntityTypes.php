<?php
namespace App\Models\EntityModels;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationEntities;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationEntityTypes extends Model
{
    use HasFactory;
    protected $table = 'organization_entity_types';
    protected $primaryKey = 'organization_entity_type_id';
     public $incrementing = true;
    protected $keyType = 'int';
    protected $fillable = [
        'organization_entity_id',
        'organization_configuration_template_id',
        'entity_type_name',
        'description',
        'created_by'
    ];

    public function Entity()
    {
        return $this->belongsTo(OrganizationEntities::class, 'organization_entity_id', 'organization_entity_id');
    }
   
}
