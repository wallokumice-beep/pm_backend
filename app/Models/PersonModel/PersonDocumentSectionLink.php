<?php
namespace App\Models\PersonModel;
use App\Models\OrganizationModel\Organization;
use App\Models\PersonModel\PersonProfileSection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PersonDocumentSectionLink extends Model
{
    use HasFactory;

    protected $table = 'person_document_section_links';

    protected $primaryKey = 'person_document_section_link_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'person_document_id',
        'organization_id',
        'organization_entity_id',
        'organization_person_profile_section_id'
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function ProfileSection()
    {
        return $this->belongsTo(PersonProfileSection::class, 'organization_person_profile_section_id', 'organization_person_profile_section_id');
    }
}
