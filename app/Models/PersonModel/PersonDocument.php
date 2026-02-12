<?php
namespace App\Models\PersonModel;
use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\PersonModel\OrganizationPerson;
use App\Models\PersonModel\PersonDocumentSectionLink;
use App\Models\PersonModel\PersonDocumentTypes;
use Illuminate\Database\Eloquent\Model;

class PersonDocument extends Model
{
    use HasFactory;
    protected $table = 'person_documents';
    protected $primaryKey = 'person_document_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_id',
        'organization_person_id',
        'organization_entity_id',
        'document_name',
        'document_url',
        'person_document_type_id',
        'document_size_kb',
        'is_identification',
    ];



    /**
     * Document URL accessor.
     * - If value is already a full URL (http/https), return as-is (e.g. online mode / from API).
     * - Otherwise treat as relative path and build full URL via storage.
     */
    public function getDocumentUrlAttribute($value)
    {
        if (empty($value)) {
            return null;
        }
        // Already a full URL — avoid duplicating base URL (e.g. when shown again via API)
        if (strpos($value, 'http://') === 0 || strpos($value, 'https://') === 0) {
            return $value;
        }
        // Relative path (e.g. documents/xxx.pdf): use storage/app/public for server URL
        $path = ltrim(str_replace('\\', '/', $value), '/');
        return asset('storage/app/public/' . $path);
    }


    public function OrganizationPerson()
    {
        return $this->belongsTo(OrganizationPerson::class, 'organization_person_id', 'organization_person_id');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function SectionLink()
    {
        return $this->hasMany(PersonDocumentSectionLink::class, 'person_document_id', 'person_document_id');
    }

    public function DocumentType()
    {
        return $this->belongsTo(PersonDocumentTypes::class, 'person_document_type_id', 'person_document_type_id');
    }
}
