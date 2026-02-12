<?php
namespace App\Models\ApplicationModels;
use Illuminate\Database\Eloquent\Model;
class ApplicationUserPermission extends Model
{
    protected $table = 'application_user_permission_overrides';
    protected $primaryKey = 'application_user_permission_id';
    public $timestamps = true;
    protected $fillable = [
        'application_user_id',
        'application_module_action_id',
        'permission_allowed',
        'created_at',
        'organization_id',
        'updated_at',
    ];

    protected $casts = [
        'permission_allowed' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function User()
    {
        return $this->hasMany(ApplicationUsers::class, 'application_user_id', 'application_user_id');
    }

    public function ModuleAction()
    {
        return $this->hasMany(ApplicationModuleAction::class, 'application_module_action_id', 'application_module_action_id');
    }


    // In ApplicationUserRolePermisiion.php
    public function applicationUser()
    {
        return $this->belongsTo(ApplicationUsers::class, 'application_user_id');
    }

    public function applicationModuleAction()
    {
        return $this->belongsTo(ApplicationModuleAction::class, 'application_module_action_id');
    }
}



