<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // First, try to get module from existing employee_id metadata
        $existingMeta = DB::table('system_filter_metadata')
            ->where('field_key', 'employee_id')
            ->first();
        
        $moduleId = null;
        $moduleName = null;
        
        if ($existingMeta) {
            $moduleId = $existingMeta->module_id;
            $moduleName = $existingMeta->module_name;
        } else {
            // Try to find employee module by name variations
            $module = DB::table('system_modules')
                ->where('module_name', 'employee')
                ->orWhere('module_name', 'employees')
                ->first();
            
            if ($module) {
                $moduleId = $module->module_id;
                $moduleName = $module->module_name;
            }
        }
        
        if (!$moduleId || !$moduleName) {
            throw new \Exception('Employee module not found. Please ensure employee_id metadata exists or employee module is created in system_modules table');
        }
        
        // Get field_type_id for 'integer' type
        $fieldTypeId = null;
        
        if ($existingMeta && $existingMeta->field_type_id) {
            // Use field_type_id from existing employee_id metadata
            $fieldTypeId = $existingMeta->field_type_id;
        } else {
            // Try to find integer field type
            $fieldType = DB::table('system_field_types')
                ->where('type_name', 'integer')
                ->orWhere('type_name', 'number')
                ->orWhere('type_name', 'int')
                ->first();
            
            if ($fieldType) {
                $fieldTypeId = $fieldType->field_type_id;
            } else {
                throw new \Exception('Integer field type not found and cannot infer from existing metadata');
            }
        }
        
        // Get existing employee_id metadata to copy structure
        $employeeIdMeta = DB::table('system_filter_metadata')
            ->where('module_id', $moduleId)
            ->where('field_key', 'employee_id')
            ->first();
        
        // Check if organization_person_id already exists
        $existing = DB::table('system_filter_metadata')
            ->where('module_id', $moduleId)
            ->where('field_key', 'organization_person_id')
            ->first();
        
        if (!$existing) {
            // Get the highest filter_order for employee module to add after existing fields
            $maxFilterOrder = DB::table('system_filter_metadata')
                ->where('module_id', $moduleId)
                ->max('filter_order') ?? 0;
            
            // Insert organization_person_id metadata
            DB::table('system_filter_metadata')->insert([
                'module_id' => $moduleId,
                'module_name' => $moduleName,
                'field_key' => 'organization_person_id',
                'label' => 'Organization Person ID',
                'table_name' => 'employees',
                'column_name' => 'organization_person_id',
                'field_type_id' => $fieldTypeId,
                'field_type' => $employeeIdMeta->field_type ?? 'integer',
                'allowed_operators' => $employeeIdMeta->allowed_operators ?? json_encode(['equals', 'not_equals', 'in', 'not_in', 'greater_than', 'less_than', 'is_null', 'is_not_null']),
                'default_operator' => $employeeIdMeta->default_operator ?? 'equals',
                'is_filterable' => true,
                'is_display_field' => false,
                'filter_order' => $maxFilterOrder + 1,
                'created_at' => now(),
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
        // Remove organization_person_id metadata
        DB::table('system_filter_metadata')
            ->where('field_key', 'organization_person_id')
            ->where(function($query) {
                $query->where('module_name', 'employee')
                      ->orWhere('module_name', 'employees');
            })
            ->delete();
    }
};
