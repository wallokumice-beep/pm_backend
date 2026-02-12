<?php

namespace App\Models\SystemMetaDataModels;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemJoinPath extends Model
{
    use HasFactory;

    protected $table = 'system_join_paths';
   
    protected $primaryKey = 'join_path_id';

    protected $fillable = [
        'path_name',
        'description',
        'start_table',
        'end_table',
        'join_steps',
        'is_active',
    ];

    protected $casts = [
        'join_steps' => 'array',
        'is_active' => 'boolean',
    ];
   
    /**
     * Set the join_steps attribute - ensure it's stored as JSON
     */
    public function setJoinStepsAttribute($value)
    {
        if (is_array($value)) {
            $this->attributes['join_steps'] = json_encode($value);
        } elseif (is_string($value)) {
            // Validate it's valid JSON
            json_decode($value);
            if (json_last_error() === JSON_ERROR_NONE) {
                $this->attributes['join_steps'] = $value;
            }
        }
    }

    /**
     * Get all metadata that use this join path
     */
    public function metadata()
    {
        return $this->hasMany(SystemMetaData::class, 'join_path_id', 'join_path_id');
    }

    /**
     * Scope to only get active join paths
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get join path by name
     */
    public static function getByName($pathName)
    {
        return static::where('path_name', $pathName)
            ->where('is_active', true)
            ->first();
    }
}

