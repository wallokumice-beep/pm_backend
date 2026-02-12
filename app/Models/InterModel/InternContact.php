<?php

namespace App\Models\InterModel;

use App\Models\OrganizationModel\Organization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InternContact extends Model
{
    use HasFactory;

    protected $table = 'person_contacts';

    protected $primaryKey = 'person_contact_id';

    public $incrementing = true;
    protected $keyType = 'int';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_person_id',
        'personal_phone_number',
        'alternate_personal_phone_number',
        'personal_email',
        'emergency_person_name_1',
        'emergency_person_relation_1',
        'emergency_person_phone_number_1'
    ];


    

    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

   
}
