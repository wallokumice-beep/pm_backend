<?php
namespace App\Models\PersonModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use App\Models\OrganizationModel\OrganizationPerson;
use App\Models\OrganizationModel\Organization;


class Person extends Model
{
    protected $table = 'persons';
    protected $primaryKey = 'person_id';
    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'full_name',
        'date_of_birth',
        'gender',
        'marital_status',
        'profile_image_url',
        'organization_id',
        'is_active'
       
    ];

   
    public $timestamps = true;

    /**
     * Get the formatted profile image URL
     * Supports images from multiple locations for backward compatibility:
     * - persons/ (new location for both employees and interns)
     * - employees/ (old location for employees)
     * - interns/ (old location for interns)
     * 
     * Returns full URL with asset() for profile images
     */
    public function getProfileImageUrlAttribute($value)
    {
        if (!$value) {
            return null;
        }

        // If value already contains a folder path (persons/, employees/, interns/)
        if (strpos($value, '/') !== false) {
            // Check if it's already a full path with app/public
            if (strpos($value, 'app/public/') !== false) {
                return asset('storage/' . $value);
            }
            // Add app/public/ for employees and interns folders
            if (str_starts_with($value, 'employees/') || str_starts_with($value, 'interns/')) {
                return asset('storage/app/public/' . $value);
            }
            // Use regular path for persons folder
            return asset('storage/' . $value);
        }

        // Legacy: value is just filename, check all possible locations
        // First check persons folder (new location)
        if (Storage::disk('public')->exists('persons/' . $value)) {
            return asset('storage/persons/' . $value);
        }
        
        // Check employees folder (old location for employees)
        if (Storage::disk('public')->exists('employees/' . $value)) {
            return asset('storage/app/public/employees/' . $value);
        }
        
        // Check interns folder (old location for interns)
        if (Storage::disk('public')->exists('interns/' . $value)) {
            return asset('storage/app/public/interns/' . $value);
        }

        // If file not found in any location, try default persons folder
        // (for new uploads where file exists but check failed)
        return asset('storage/persons/' . $value);
    }

    public function organization()
    {
        return $this->belongsTo(organization::class, 'organization_id', 'organization_id');
    }


    public function organizationPerson()
    {
        return $this->belongsTo(organizationPerson::class, 'person_id', 'person_id');
    }
}

