<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Updates employee_id/intern_id to organization_person_id
     * AND updates fields from persons table (name, date_of_birth, etc.)
     *
     * @return void
     */
    public function up()
    {
        // ============================================
        // STEP 1: Update Employee Module
        // ============================================
        
        $employeeModule = DB::table('system_modules')
            ->where('module_name', 'employee')
            ->orWhere('module_name', 'employees')
            ->first();
        
        if ($employeeModule) {
            // Update employee_id to organization_person_id
            $employeeIdMeta = DB::table('system_filter_metadata')
                ->where('module_id', $employeeModule->module_id)
                ->where('field_key', 'employee_id')
                ->first();
            
            if ($employeeIdMeta) {
                $existingOrgPersonId = DB::table('system_filter_metadata')
                    ->where('module_id', $employeeModule->module_id)
                    ->where('field_key', 'organization_person_id')
                    ->first();
                
                if ($existingOrgPersonId) {
                    // Update existing
                    DB::table('system_filter_metadata')
                        ->where('metadata_id', $existingOrgPersonId->metadata_id)
                        ->update([
                            'table_name' => 'organization_persons',
                            'column_name' => 'organization_person_id',
                            'label' => 'Organization Person ID',
                            'allowed_operators' => $employeeIdMeta->allowed_operators ?? json_encode(['equals', 'not_equals', 'in', 'not_in']),
                            'default_operator' => $employeeIdMeta->default_operator ?? 'equals',
                            'updated_at' => now(),
                        ]);
                    
                    DB::table('system_filter_metadata')
                        ->where('metadata_id', $employeeIdMeta->metadata_id)
                        ->delete();
                } else {
                    // Update employee_id to organization_person_id
                    DB::table('system_filter_metadata')
                        ->where('metadata_id', $employeeIdMeta->metadata_id)
                        ->update([
                            'field_key' => 'organization_person_id',
                            'label' => 'Organization Person ID',
                            'table_name' => 'organization_persons',
                            'column_name' => 'organization_person_id',
                            'updated_at' => now(),
                        ]);
                }
            }
            
            // Update persons table fields (if they exist in employees table metadata)
            $personsFields = [
                'last_name' => ['label' => 'Last Name', 'table' => 'persons', 'column' => 'last_name'],
                'middle_name' => ['label' => 'Middle Name', 'table' => 'persons', 'column' => 'middle_name'],
                'full_name' => ['label' => 'Full Name', 'table' => 'persons', 'column' => 'full_name'],
                'date_of_birth' => ['label' => 'Date of Birth', 'table' => 'persons', 'column' => 'date_of_birth'],
                'gender' => ['label' => 'Gender', 'table' => 'persons', 'column' => 'gender'],
                'marital_status' => ['label' => 'Marital Status', 'table' => 'persons', 'column' => 'marital_status'],
                'profile_image_url' => ['label' => 'Profile Image', 'table' => 'persons', 'column' => 'profile_image_url'],
            ];
            
            foreach ($personsFields as $fieldKey => $fieldConfig) {
                // Check if field exists in metadata
                $existingField = DB::table('system_filter_metadata')
                    ->where('module_id', $employeeModule->module_id)
                    ->where('field_key', $fieldKey)
                    ->first();
                
                if ($existingField) {
                    // Update table_name and column_name to point to persons table
                    DB::table('system_filter_metadata')
                        ->where('metadata_id', $existingField->metadata_id)
                        ->update([
                            'table_name' => $fieldConfig['table'],
                            'column_name' => $fieldConfig['column'],
                            'label' => $fieldConfig['label'],
                            'updated_at' => now(),
                        ]);
                } else {
                    // Create if doesn't exist (for common fields like full_name, last_name)
                    if (in_array($fieldKey, ['full_name', 'last_name', 'date_of_birth', 'gender'])) {
                        $textFieldType = DB::table('system_field_types')
                            ->where('type_name', 'text')
                            ->first();
                        
                        $dateFieldType = DB::table('system_field_types')
                            ->where('type_name', 'date')
                            ->first();
                        
                        if ($fieldKey === 'date_of_birth' && $dateFieldType) {
                            $fieldTypeId = $dateFieldType->field_type_id;
                            $fieldType = 'date';
                            $allowedOps = json_encode(['date_equals', 'before', 'after', 'date_between', 'today', 'this_month', 'this_year']);
                        } else if ($textFieldType) {
                            $fieldTypeId = $textFieldType->field_type_id;
                            $fieldType = 'text';
                            $allowedOps = json_encode(['contains', 'equals', 'starts_with', 'ends_with']);
                        } else {
                            continue;
                        }
                        
                        $maxFilterOrder = DB::table('system_filter_metadata')
                            ->where('module_id', $employeeModule->module_id)
                            ->max('filter_order') ?? 0;
                        
                        DB::table('system_filter_metadata')->insert([
                            'module_id' => $employeeModule->module_id,
                            'module_name' => $employeeModule->module_name,
                            'field_key' => $fieldKey,
                            'label' => $fieldConfig['label'],
                            'table_name' => $fieldConfig['table'],
                            'column_name' => $fieldConfig['column'],
                            'field_type_id' => $fieldTypeId,
                            'field_type' => $fieldType,
                            'allowed_operators' => $allowedOps,
                            'default_operator' => $fieldType === 'date' ? 'date_equals' : 'contains',
                            'is_filterable' => true,
                            'is_display_field' => false,
                            'filter_order' => $maxFilterOrder + 1,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
        
        // ============================================
        // STEP 2: Update Intern Module
        // ============================================
        
        $internModule = DB::table('system_modules')
            ->where('module_name', 'intern')
            ->orWhere('module_name', 'interns')
            ->first();
        
        if ($internModule) {
            // Update intern_id to organization_person_id
            $internIdMeta = DB::table('system_filter_metadata')
                ->where('module_id', $internModule->module_id)
                ->where('field_key', 'intern_id')
                ->first();
            
            if ($internIdMeta) {
                $existingOrgPersonId = DB::table('system_filter_metadata')
                    ->where('module_id', $internModule->module_id)
                    ->where('field_key', 'organization_person_id')
                    ->first();
                
                if ($existingOrgPersonId) {
                    DB::table('system_filter_metadata')
                        ->where('metadata_id', $existingOrgPersonId->metadata_id)
                        ->update([
                            'table_name' => 'organization_persons',
                            'column_name' => 'organization_person_id',
                            'label' => 'Organization Person ID',
                            'allowed_operators' => $internIdMeta->allowed_operators ?? json_encode(['equals', 'not_equals', 'in', 'not_in']),
                            'default_operator' => $internIdMeta->default_operator ?? 'equals',
                            'updated_at' => now(),
                        ]);
                    
                    DB::table('system_filter_metadata')
                        ->where('metadata_id', $internIdMeta->metadata_id)
                        ->delete();
                } else {
                    DB::table('system_filter_metadata')
                        ->where('metadata_id', $internIdMeta->metadata_id)
                        ->update([
                            'field_key' => 'organization_person_id',
                            'label' => 'Organization Person ID',
                            'table_name' => 'organization_persons',
                            'column_name' => 'organization_person_id',
                            'updated_at' => now(),
                        ]);
                }
            }
            
            // Update persons table fields for intern module
            foreach ($personsFields as $fieldKey => $fieldConfig) {
                $existingField = DB::table('system_filter_metadata')
                    ->where('module_id', $internModule->module_id)
                    ->where('field_key', $fieldKey)
                    ->first();
                
                if ($existingField) {
                    DB::table('system_filter_metadata')
                        ->where('metadata_id', $existingField->metadata_id)
                        ->update([
                            'table_name' => $fieldConfig['table'],
                            'column_name' => $fieldConfig['column'],
                            'label' => $fieldConfig['label'],
                            'updated_at' => now(),
                        ]);
                } else {
                    // Create common fields if they don't exist
                    if (in_array($fieldKey, ['full_name', 'last_name', 'date_of_birth', 'gender'])) {
                        $textFieldType = DB::table('system_field_types')
                            ->where('type_name', 'text')
                            ->first();
                        
                        $dateFieldType = DB::table('system_field_types')
                            ->where('type_name', 'date')
                            ->first();
                        
                        if ($fieldKey === 'date_of_birth' && $dateFieldType) {
                            $fieldTypeId = $dateFieldType->field_type_id;
                            $fieldType = 'date';
                            $allowedOps = json_encode(['date_equals', 'before', 'after', 'date_between', 'today', 'this_month', 'this_year']);
                        } else if ($textFieldType) {
                            $fieldTypeId = $textFieldType->field_type_id;
                            $fieldType = 'text';
                            $allowedOps = json_encode(['contains', 'equals', 'starts_with', 'ends_with']);
                        } else {
                            continue;
                        }
                        
                        $maxFilterOrder = DB::table('system_filter_metadata')
                            ->where('module_id', $internModule->module_id)
                            ->max('filter_order') ?? 0;
                        
                        DB::table('system_filter_metadata')->insert([
                            'module_id' => $internModule->module_id,
                            'module_name' => $internModule->module_name,
                            'field_key' => $fieldKey,
                            'label' => $fieldConfig['label'],
                            'table_name' => $fieldConfig['table'],
                            'column_name' => $fieldConfig['column'],
                            'field_type_id' => $fieldTypeId,
                            'field_type' => $fieldType,
                            'allowed_operators' => $allowedOps,
                            'default_operator' => $fieldType === 'date' ? 'date_equals' : 'contains',
                            'is_filterable' => true,
                            'is_display_field' => false,
                            'filter_order' => $maxFilterOrder + 1,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
        
        // ============================================
        // STEP 3: Create/Get Join Path for Persons Table
        // ============================================
        
        // Check if join path exists for organization_persons -> persons
        $personsJoinPath = DB::table('system_join_paths')
            ->where('path_name', 'organization_persons_to_persons')
            ->orWhere(function($q) {
                $q->where('start_table', 'organization_persons')
                  ->where('end_table', 'persons');
            })
            ->first();
        
        $joinPathId = null;
        
        if (!$personsJoinPath) {
            // Create join path for organization_persons -> persons
            $joinPathId = DB::table('system_join_paths')->insertGetId([
                'path_name' => 'organization_persons_to_persons',
                'description' => 'Join path from organization_persons to persons table via person_id',
                'start_table' => 'organization_persons',
                'end_table' => 'persons',
                'join_steps' => json_encode([
                    [
                        'step' => 1,
                        'table' => 'persons',
                        'alias' => 'p',
                        'base_column' => 'person_id',
                        'foreign_column' => 'person_id',
                        'join_type' => 'left'
                    ]
                ]),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $joinPathId = $personsJoinPath->join_path_id;
        }
        
        // Update persons table fields to use this join_path_id
        if ($joinPathId) {
            $personsFieldKeys = ['first_name', 'last_name', 'middle_name', 'full_name', 
                                'date_of_birth', 'gender', 'marital_status', 'profile_image_url'];
            
            // Update employee module
            if ($employeeModule) {
                DB::table('system_filter_metadata')
                    ->where('module_id', $employeeModule->module_id)
                    ->whereIn('field_key', $personsFieldKeys)
                    ->where('table_name', 'persons')
                    ->update([
                        'join_path_id' => $joinPathId,
                        'updated_at' => now(),
                    ]);
            }
            
            // Update intern module
            if ($internModule) {
                DB::table('system_filter_metadata')
                    ->where('module_id', $internModule->module_id)
                    ->whereIn('field_key', $personsFieldKeys)
                    ->where('table_name', 'persons')
                    ->update([
                        'join_path_id' => $joinPathId,
                        'updated_at' => now(),
                    ]);
            }
        }
        
        // ============================================
        // STEP 4: Update system_modules base_table_name
        // ============================================
        
        if ($employeeModule) {
            DB::table('system_modules')
                ->where('module_id', $employeeModule->module_id)
                ->update([
                    'base_table_name' => 'organization_persons',
                    'updated_at' => now(),
                ]);
        }
        
        if ($internModule) {
            DB::table('system_modules')
                ->where('module_id', $internModule->module_id)
                ->update([
                    'base_table_name' => 'organization_persons',
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // This is a destructive migration - be careful with rollback
        // You may want to backup data before running this
        
        // Find modules
        $employeeModule = DB::table('system_modules')
            ->where('module_name', 'employee')
            ->orWhere('module_name', 'employees')
            ->first();
        
        $internModule = DB::table('system_modules')
            ->where('module_name', 'intern')
            ->orWhere('module_name', 'interns')
            ->first();
        
        // Revert employee module
        if ($employeeModule) {
            $orgPersonIdMeta = DB::table('system_filter_metadata')
                ->where('module_id', $employeeModule->module_id)
                ->where('field_key', 'organization_person_id')
                ->first();
            
            if ($orgPersonIdMeta) {
                DB::table('system_filter_metadata')
                    ->where('metadata_id', $orgPersonIdMeta->metadata_id)
                    ->update([
                        'field_key' => 'employee_id',
                        'label' => 'Employee ID',
                        'table_name' => 'employees',
                        'column_name' => 'employee_id',
                        'updated_at' => now(),
                    ]);
            }
            
            DB::table('system_modules')
                ->where('module_id', $employeeModule->module_id)
                ->update([
                    'base_table_name' => 'employees',
                    'updated_at' => now(),
                ]);
        }
        
        // Revert intern module
        if ($internModule) {
            $orgPersonIdMeta = DB::table('system_filter_metadata')
                ->where('module_id', $internModule->module_id)
                ->where('field_key', 'organization_person_id')
                ->first();
            
            if ($orgPersonIdMeta) {
                DB::table('system_filter_metadata')
                    ->where('metadata_id', $orgPersonIdMeta->metadata_id)
                    ->update([
                        'field_key' => 'intern_id',
                        'label' => 'Intern ID',
                        'table_name' => 'interns',
                        'column_name' => 'intern_id',
                        'updated_at' => now(),
                    ]);
            }
            
            DB::table('system_modules')
                ->where('module_id', $internModule->module_id)
                ->update([
                    'base_table_name' => 'interns',
                    'updated_at' => now(),
                ]);
        }
    }
};

