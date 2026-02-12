<?php

namespace App\Models\SystemMetaDataModels;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemMetaData extends Model
{
    use HasFactory;

    protected $table = 'system_filter_metadata';

    protected $primaryKey = 'metadata_id';

    protected $fillable = [
        'module_id',
        'module_name', // Column name in database
        'model_name', // Keep for backward compatibility (alias)
        'field_key',
        'label',
        'table_name',
        'column_name',
        'field_type_id',
        'field_type', // Keep for backward compatibility
        'allowed_operators',
        'default_operator',
        'fk_table',
        'fk_key_column',
        'fk_label_column',
        'lookup_api_endpoint', // API endpoint for foreign key lookups
        'join_alias',
        'join_path_id', // Reference to reusable join path
        'is_filterable',
        'is_display_field', // Always show this field
        'filter_order',
        'enum_options', // Enum values for enum fields
    ];

    protected $casts = [
        'allowed_operators' => 'array',
        'is_filterable' => 'boolean',
        'is_display_field' => 'boolean',
        'enum_options' => 'array',
    ];

    /**
     * Get the module that owns this metadata
     */
    public function module()
    {
        return $this->belongsTo(SystemModule::class, 'module_id', 'module_id');
    }

    /**
     * Get the field type for this metadata
     */
    public function fieldType()
    {
        return $this->belongsTo(SystemFieldType::class, 'field_type_id', 'field_type_id');
    }

    /**
     * Get field type name (from relationship or fallback to field_type column)
     */
    public function getFieldTypeNameAttribute()
    {
        return $this->fieldType?->type_name ?? $this->field_type;
    }

    /**
     * Get allowed operators (from field type or metadata)
     */
    public function getAllowedOperatorsAttribute($value)
    {
        // If we have a field type relationship, use its default operators
        if ($this->fieldType && $this->fieldType->default_allowed_operators) {
            return $this->fieldType->default_allowed_operators;
        }
       
        // Otherwise, use the stored value
        return $value ? (is_string($value) ? json_decode($value, true) : $value) : [];
    }

    /**
     * Get the join path for this metadata
     */
    public function joinPath()
    {
        return $this->belongsTo(SystemJoinPath::class, 'join_path_id', 'join_path_id');
    }

}