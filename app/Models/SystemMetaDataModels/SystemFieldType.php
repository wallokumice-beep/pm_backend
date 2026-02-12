<?php

namespace App\Models\SystemMetaDataModels;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemFieldType extends Model
{
    use HasFactory;

    protected $table = 'system_field_types';
    protected $primaryKey = 'field_type_id';

    protected $fillable = [
        'type_name',
        'type_label',
        'ui_component',
        'default_allowed_operators',
        'default_operator',
        'description',
        'is_active',
    ];

    protected $casts = [
        'default_allowed_operators' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Get all metadata fields using this field type
     */
    public function metadataFields()
    {
        return $this->hasMany(SystemMetaData::class, 'field_type_id', 'field_type_id');
    }
}
