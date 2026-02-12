<?php
namespace App\Models\PersonModel;
use Illuminate\Database\Eloquent\Model;

class PersonType extends Model
{
    protected $table = 'person_types';
    protected $primaryKey = 'person_type_id';
    protected $fillable = [
        'person_type_name',
        'is_system_defined',
        'description',
        'is_active',
    ];

   
    public $timestamps = true;

  
    

}

