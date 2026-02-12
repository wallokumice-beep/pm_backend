<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Updates first_name to full_name in system_filter_metadata
     *
     * @return void
     */
    public function up()
    {
        // Update employee module
        $employeeModule = DB::table('system_modules')
            ->where('module_name', 'employee')
            ->orWhere('module_name', 'employees')
            ->first();

        if ($employeeModule) {
            DB::table('system_filter_metadata')
                ->where('module_id', $employeeModule->module_id)
                ->where('field_key', 'first_name')
                ->update([
                    'field_key' => 'full_name',
                    'column_name' => 'full_name',
                    'label' => 'Full Name',
                    'updated_at' => now(),
                ]);
        }

        // Update intern module
        $internModule = DB::table('system_modules')
            ->where('module_name', 'intern')
            ->orWhere('module_name', 'interns')
            ->first();

        if ($internModule) {
            DB::table('system_filter_metadata')
                ->where('module_id', $internModule->module_id)
                ->where('field_key', 'first_name')
                ->update([
                    'field_key' => 'full_name',
                    'column_name' => 'full_name',
                    'label' => 'Full Name',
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
        // Revert back to first_name if needed
        $modules = DB::table('system_modules')
            ->whereIn('module_name', ['employee', 'employees', 'intern', 'interns'])
            ->get();

        foreach ($modules as $module) {
            DB::table('system_filter_metadata')
                ->where('module_id', $module->module_id)
                ->where('field_key', 'full_name')
                ->where('table_name', 'persons')
                ->update([
                    'field_key' => 'first_name',
                    'column_name' => 'first_name',
                    'label' => 'First Name',
                    'updated_at' => now(),
                ]);
        }
    }
};

