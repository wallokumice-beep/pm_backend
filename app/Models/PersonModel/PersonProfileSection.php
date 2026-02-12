<?php
namespace App\Models\PersonModel;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PersonProfileSection extends Model
{
    use HasFactory;
    protected $table = 'organization_person_profile_sections';
    protected $primaryKey = 'organization_person_profile_section_id';
    public $incrementing = true;
    protected $keyType = 'int';
    protected $fillable = [
        'organization_id',
        'organization_configuration_template_id',
        'organization_entity_id',
        'person_profile_section_name',
        'is_applicable',
        'created_by'
    ];
    
    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }


  
}
