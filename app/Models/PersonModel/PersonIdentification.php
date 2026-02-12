<?php

namespace App\Models\PersonModel;

use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationPersonIdentificationType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PersonIdentification extends Model
{
    use HasFactory;

    protected $table = 'person_identifications';

    protected $primaryKey = 'person_identification_id';
    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_person_id',
        'organization_entity_id',
        'organization_id',
        'organization_person_identification_type_id',
        'identification_number',
        'issuing_authority',
        'effective_date',
        'valid_till',
        'is_primary',
        'is_verified',
        'verified_by',
        'verified_at',
        'person_document_id',
        'remarks',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'valid_till' => 'date',
        'verified_at' => 'datetime',
        'is_primary' => 'boolean',
        'is_verified' => 'boolean',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

    public function organizationPerson()
    {
        return $this->belongsTo(OrganizationPerson::class, 'organization_person_id', 'organization_person_id');
    }

    public function identificationType()
    {
        return $this->belongsTo(OrganizationPersonIdentificationType::class, 'organization_person_identification_type_id', 'organization_person_identification_type_id');
    }

    /**
     * Document linked to this identification (only when is_identification = 1 on person_documents).
     */
    public function personDocument()
    {
        return $this->belongsTo(PersonDocument::class, 'person_document_id', 'person_document_id');
    }
}
