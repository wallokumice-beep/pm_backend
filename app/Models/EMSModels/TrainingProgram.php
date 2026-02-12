<?php

namespace App\Models\EMSModels;
use Illuminate\Database\Eloquent\Model;
use App\Models\EMSModels\TrainingProgramCategory;

class TrainingProgram extends Model
{
     protected $table = 'organization_ems_training_programs';
    protected $primaryKey = 'organization_ems_training_program_id';

    protected $fillable = [
        'organization_id',
        'organization_entity_id',
        'organization_ems_training_program_category_id',
        'training_program_name',
        'training_program_code',
        'fees_in_inr',
        'description',
        'duration_in_hours',
        'duration_in_months',
        'is_active'
    ];

    public $timestamps = true;

    protected $casts = [
        'is_active' => 'boolean'
    ];

    /**
     * Each Training Program belongs to one Category
     */
    public function category()
    {
        return $this->belongsTo(
            TrainingProgramCategory::class,
            'organization_ems_training_program_category_id', // foreign key on this model
            'organization_ems_training_program_category_id'  // primary key on category table
        );
    }
}
