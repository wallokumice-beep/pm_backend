<?php

namespace App\Models\OrganizationModel;

use App\Models\EntityModels\GeneralOrganizationEntityTypes;
use App\Models\GeneralModel\GeneralIndustry;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationEntities extends Model
{
    use HasFactory;

    protected $table = 'organization_entities';

    // Define the primary key
    protected $primaryKey = 'organization_entity_id';

    // Enable timestamps (created_at and updated_at)
    public $timestamps = true;

    // Mass assignable fields
    protected $fillable = [
        'organization_id',
        'organization_configuration_template_id',
        'organization_location_id',
        'entity_name',
        'general_organization_entity_type_id',
        'entity_code',
        'general_industry_id',
        'parent_entity_id'
    ];

    // Relationship to the organization (optional)
    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }


    public function Location()
    {
        return $this->belongsTo(OrganizationLocation::class, 'organization_location_id', 'organization_location_id');
    }

     public function Industry()
    {
        return $this->belongsTo(GeneralIndustry::class, 'general_industry_id', 'general_industry_id');
    }

     public function EntityType()
    {
        return $this->belongsTo(GeneralOrganizationEntityTypes::class, 'general_organization_entity_type_id', 'general_organization_entity_type_id');
    }



  
}
