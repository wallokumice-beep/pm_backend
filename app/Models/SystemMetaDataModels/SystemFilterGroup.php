<?php

namespace App\Models\SystemMetaDataModels;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemFilterGroup extends Model
{
    use HasFactory;

    protected $table = 'system_filter_groups';
   
    protected $primaryKey = 'filter_group_id';

    protected $fillable = [
        'module_id',
        'parent_group_id',
        'group_name',
        'group_label',
        'icon',
        'description',
        'display_order',
        'is_collapsible',
        'is_expanded_by_default',
        'is_active',
    ];

    protected $casts = [
        'is_collapsible' => 'boolean',
        'is_expanded_by_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Get the module that owns this filter group
     */
    public function module()
    {
        return $this->belongsTo(SystemModule::class, 'module_id', 'module_id');
    }

    /**
     * Get the parent group (for nested groups)
     */
    public function parentGroup()
    {
        return $this->belongsTo(SystemFilterGroup::class, 'parent_group_id', 'filter_group_id');
    }

    /**
     * Get child groups (nested groups)
     */
    public function childGroups()
    {
        return $this->hasMany(SystemFilterGroup::class, 'parent_group_id', 'filter_group_id')
            ->where('is_active', true)
            ->orderBy('display_order');
    }

    /**
     * Get all metadata fields in this group
     */
    public function metadataFields()
    {
        return $this->hasMany(SystemMetaData::class, 'filter_group_id', 'filter_group_id')
            ->where('is_filterable', true)
            ->orderBy('filter_order');
    }

    /**
     * Scope to only get active groups
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to get root groups (no parent)
     */
    public function scopeRootGroups($query)
    {
        return $query->whereNull('parent_group_id');
    }
}
