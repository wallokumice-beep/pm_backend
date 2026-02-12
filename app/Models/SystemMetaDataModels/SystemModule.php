<?php
namespace App\Models\SystemMetaDataModels;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class SystemModule extends Model
{
    use HasFactory;

    protected $table = 'system_modules';
    protected $primaryKey = 'module_id';

    protected $fillable = [
        'module_name',
        'module_label',
        'description',
        'base_table_name',
        'is_active',
        'display_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Get all metadata fields for this module
     */
    public function metadataFields()
    {
        return $this->hasMany(SystemMetaData::class, 'module_id', 'module_id');
    }
}