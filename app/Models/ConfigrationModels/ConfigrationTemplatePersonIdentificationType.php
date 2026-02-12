<?php
namespace App\Models\ConfigrationModels;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConfigrationTemplatePersonIdentificationType extends Model
{
    use HasFactory;
    protected $table = 'configuration_template_person_identification_types';
    protected $primaryKey = 'configuration_template_person_identification_type_id';
    public $incrementing = true;
    protected $keyType = 'int';
    protected $fillable = [
        'identification_type_name',
        'configuration_template_id',
        'min_length',
        'max_length',
        'description'

    ];

}
