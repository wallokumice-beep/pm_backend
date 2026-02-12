<?php
namespace App\Models\OrganizationModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrganizationPersonIdentificationType extends Model
{
    use HasFactory;
    protected $table = 'organization_person_identification_types';
    protected $primaryKey = 'organization_person_identification_type_id';
    public $incrementing = true;
    protected $keyType = 'int';
    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_configuration_template_id',
        'identification_type_name',
        'min_length',
        'max_length',
        'description',

    ];


    public function organization()
    {
        return $this->belongsTo(Organization::class, 'organization_id', 'organization_id');
    }

}
