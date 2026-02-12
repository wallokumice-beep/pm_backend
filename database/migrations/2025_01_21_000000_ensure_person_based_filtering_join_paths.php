<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Ensures all join paths exist for person-based filtering architecture:
     * - organization_persons -> employees
     * - organization_persons -> interns
     * - organization_persons -> employee_* tables
     * - organization_persons -> intern_* tables
     * - Updates system_filter_metadata to use correct join_path_id
     *
     * @return void
     */
    public function up()
    {
        // ============================================
        // STEP 1: Create Join Path for Employees
        // ============================================
        $this->createJoinPathIfNotExists(
            'organization_persons_to_employees',
            'Join path from organization_persons to employees table via organization_person_id',
            'organization_persons',
            'employees',
            [
                [
                    'step' => 1,
                    'table' => 'employees',
                    'alias' => 'e',
                    'base_column' => 'organization_person_id',
                    'foreign_column' => 'organization_person_id',
                    'join_type' => 'left'
                ]
            ]
        );

        // ============================================
        // STEP 2: Create Join Path for Interns
        // ============================================
        $this->createJoinPathIfNotExists(
            'organization_persons_to_interns',
            'Join path from organization_persons to interns table via organization_person_id',
            'organization_persons',
            'interns',
            [
                [
                    'step' => 1,
                    'table' => 'interns',
                    'alias' => 'i',
                    'base_column' => 'organization_person_id',
                    'foreign_column' => 'organization_person_id',
                    'join_type' => 'left'
                ]
            ]
        );

        // ============================================
        // STEP 3: Create Join Paths for Employee Related Tables
        // ============================================
        $employeeTables = [
            'employee_addresses' => ['alias' => 'ea', 'column' => 'organization_person_id'],
            'employee_contacts' => ['alias' => 'ec', 'column' => 'organization_person_id'],
            'employee_educations' => ['alias' => 'edu', 'column' => 'organization_person_id'],
            'employee_experiences' => ['alias' => 'exp', 'column' => 'organization_person_id'],
            'employee_family_members' => ['alias' => 'efm', 'column' => 'organization_person_id'],
            'employee_bank_accounts' => ['alias' => 'eba', 'column' => 'organization_person_id'],
            'employee_documents' => ['alias' => 'ed', 'column' => 'organization_person_id'],
            'employee_leaves' => ['alias' => 'el', 'column' => 'organization_person_id'],
            'employee_leave_balances' => ['alias' => 'elb', 'column' => 'organization_person_id'],
            'employee_leave_monthly_summaries' => ['alias' => 'elms', 'column' => 'organization_person_id'],
            'employee_employment_records' => ['alias' => 'eer', 'column' => 'organization_person_id'],
            'employee_increments' => ['alias' => 'ei', 'column' => 'organization_person_id'],
            'employee_medicals' => ['alias' => 'em', 'column' => 'organization_person_id'],
            'employee_languages' => ['alias' => 'elang', 'column' => 'organization_person_id'],
            'employee_exits' => ['alias' => 'eex', 'column' => 'organization_person_id'],
            'employee_work_shift_assignments' => ['alias' => 'ewsa', 'column' => 'organization_person_id'],
            'employee_work_shift_rotation_assignments' => ['alias' => 'ewsra', 'column' => 'organization_person_id'],
            'employee_attendance_timelogs' => ['alias' => 'eat', 'column' => 'organization_person_id'],
            'employee_attendance_records' => ['alias' => 'ear', 'column' => 'organization_person_id'],
            'employee_attendance_monthly_summaries' => ['alias' => 'eams', 'column' => 'organization_person_id'],
            'employee_attendance_deviation_records' => ['alias' => 'eadr', 'column' => 'organization_person_id'],
            'employee_attendance_overtime_records' => ['alias' => 'eaor', 'column' => 'organization_person_id'],
            'employee_functional_roles' => ['alias' => 'efr', 'column' => 'organization_person_id'],
        ];

        foreach ($employeeTables as $table => $config) {
            // Check if table exists before creating join path
            if (Schema::hasTable($table)) {
                $this->createJoinPathIfNotExists(
                    "organization_persons_to_{$table}",
                    "Join path from organization_persons to {$table} via organization_person_id",
                    'organization_persons',
                    $table,
                    [
                        [
                            'step' => 1,
                            'table' => $table,
                            'alias' => $config['alias'],
                            'base_column' => 'organization_person_id',
                            'foreign_column' => $config['column'],
                            'join_type' => 'left'
                        ]
                    ]
                );
            }
        }

        // ============================================
        // STEP 4: Create Join Paths for Intern Related Tables
        // ============================================
        $internTables = [
            'intern_addresses' => ['alias' => 'ia', 'column' => 'organization_person_id'],
            'intern_contacts' => ['alias' => 'ic', 'column' => 'organization_person_id'],
            'intern_educations' => ['alias' => 'iedu', 'column' => 'organization_person_id'],
            'intern_experiences' => ['alias' => 'iexp', 'column' => 'organization_person_id'],
            'intern_family_members' => ['alias' => 'ifm', 'column' => 'organization_person_id'],
            'intern_bank_accounts' => ['alias' => 'iba', 'column' => 'organization_person_id'],
            'intern_documents' => ['alias' => 'id', 'column' => 'organization_person_id'],
            'intern_leaves' => ['alias' => 'il', 'column' => 'organization_person_id'],
            'intern_leave_balances' => ['alias' => 'ilb', 'column' => 'organization_person_id'],
            'intern_leave_monthly_summaries' => ['alias' => 'ilms', 'column' => 'organization_person_id'],
            'intern_leave_type_monthly_summaries' => ['alias' => 'iltms', 'column' => 'organization_person_id'],
            'intern_leave_category_monthly_summaries' => ['alias' => 'ilcms', 'column' => 'organization_person_id'],
            'intern_exit_records' => ['alias' => 'ier', 'column' => 'organization_person_id'],
            'intern_attendance_timelogs' => ['alias' => 'iat', 'column' => 'organization_person_id'],
            'intern_attendance_records' => ['alias' => 'iar', 'column' => 'organization_person_id'],
            'intern_attendance_monthly_summaries' => ['alias' => 'iams', 'column' => 'organization_person_id'],
            'intern_attendance_deviation_records' => ['alias' => 'iadr', 'column' => 'organization_person_id'],
            'intern_attendance_overtime_records' => ['alias' => 'iaor', 'column' => 'organization_person_id'],
            'intern_functional_roles' => ['alias' => 'ifr', 'column' => 'organization_person_id'],
            'intern_stipends' => ['alias' => 'is', 'column' => 'organization_person_id'],
            'intern_stipend_payments' => ['alias' => 'isp', 'column' => 'organization_person_id'],
            'intern_certificates' => ['alias' => 'icert', 'column' => 'organization_person_id'],
            'intern_medicals' => ['alias' => 'im', 'column' => 'organization_person_id'],
            'intern_languages' => ['alias' => 'ilang', 'column' => 'organization_person_id'],
        ];

        foreach ($internTables as $table => $config) {
            // Check if table exists before creating join path
            if (Schema::hasTable($table)) {
                $this->createJoinPathIfNotExists(
                    "organization_persons_to_{$table}",
                    "Join path from organization_persons to {$table} via organization_person_id",
                    'organization_persons',
                    $table,
                    [
                        [
                            'step' => 1,
                            'table' => $table,
                            'alias' => $config['alias'],
                            'base_column' => 'organization_person_id',
                            'foreign_column' => $config['column'],
                            'join_type' => 'left'
                        ]
                    ]
                );
            }
        }

        // ============================================
        // STEP 5: Ensure organization_persons_to_persons join path exists
        // ============================================
        $this->createJoinPathIfNotExists(
            'organization_persons_to_persons',
            'Join path from organization_persons to persons table via person_id',
            'organization_persons',
            'persons',
            [
                [
                    'step' => 1,
                    'table' => 'persons',
                    'alias' => 'p',
                    'base_column' => 'person_id',
                    'foreign_column' => 'person_id',
                    'join_type' => 'left'
                ]
            ]
        );

        // ============================================
        // STEP 6: Update system_filter_metadata to use correct join_path_id
        // ============================================
        $this->updateMetadataJoinPaths();

        // ============================================
        // STEP 7: Ensure system_modules base_table_name is organization_persons
        // ============================================
        $this->ensureBaseTableName();
    }

    /**
     * Create join path if it doesn't exist
     */
    private function createJoinPathIfNotExists($pathName, $description, $startTable, $endTable, $joinSteps)
    {
        $exists = DB::table('system_join_paths')
            ->where('path_name', $pathName)
            ->orWhere(function($q) use ($startTable, $endTable) {
                $q->where('start_table', $startTable)
                  ->where('end_table', $endTable);
            })
            ->first();

        if (!$exists) {
            DB::table('system_join_paths')->insert([
                'path_name' => $pathName,
                'description' => $description,
                'start_table' => $startTable,
                'end_table' => $endTable,
                'join_steps' => json_encode($joinSteps),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Update system_filter_metadata to use correct join_path_id
     */
    private function updateMetadataJoinPaths()
    {
        // ============================================
        // Update Employee Module Metadata
        // ============================================
        $employeeModule = DB::table('system_modules')
            ->where('module_name', 'employee')
            ->orWhere('module_name', 'employees')
            ->first();

        if ($employeeModule) {
            // Update employees table fields
            $employeesJoinPath = DB::table('system_join_paths')
                ->where('path_name', 'organization_persons_to_employees')
                ->first();

            if ($employeesJoinPath) {
                DB::table('system_filter_metadata')
                    ->where('module_id', $employeeModule->module_id)
                    ->where('table_name', 'employees')
                    ->where(function($q) {
                        $q->whereNull('join_path_id')
                          ->orWhere('join_path_id', '!=', DB::raw("(SELECT join_path_id FROM system_join_paths WHERE path_name = 'organization_persons_to_employees')"));
                    })
                    ->update([
                        'join_path_id' => $employeesJoinPath->join_path_id,
                        'updated_at' => now(),
                    ]);
            }

            // Update persons table fields
            $personsJoinPath = DB::table('system_join_paths')
                ->where('path_name', 'organization_persons_to_persons')
                ->first();

            if ($personsJoinPath) {
                $personsFieldKeys = ['last_name', 'middle_name', 'full_name', 
                                    'date_of_birth', 'gender', 'marital_status', 'profile_image_url'];
                
                DB::table('system_filter_metadata')
                    ->where('module_id', $employeeModule->module_id)
                    ->whereIn('field_key', $personsFieldKeys)
                    ->where('table_name', 'persons')
                    ->where(function($q) use ($personsJoinPath) {
                        $q->whereNull('join_path_id')
                          ->orWhere('join_path_id', '!=', $personsJoinPath->join_path_id);
                    })
                    ->update([
                        'join_path_id' => $personsJoinPath->join_path_id,
                        'updated_at' => now(),
                    ]);
            }

            // Update employee_* table fields
            $employeeTables = [
                'employee_addresses', 'employee_contacts', 'employee_educations', 
                'employee_experiences', 'employee_family_members', 'employee_bank_accounts',
                'employee_documents', 'employee_leaves', 'employee_leave_balances',
                'employee_leave_monthly_summaries', 'employee_employment_records',
                'employee_increments', 'employee_medicals', 'employee_languages',
                'employee_exits', 'employee_work_shift_assignments',
                'employee_work_shift_rotation_assignments', 'employee_attendance_timelogs',
                'employee_attendance_records', 'employee_attendance_monthly_summaries',
                'employee_attendance_deviation_records', 'employee_attendance_overtime_records',
                'employee_functional_roles'
            ];

            foreach ($employeeTables as $table) {
                if (Schema::hasTable($table)) {
                    $joinPath = DB::table('system_join_paths')
                        ->where('path_name', "organization_persons_to_{$table}")
                        ->first();

                    if ($joinPath) {
                        DB::table('system_filter_metadata')
                            ->where('module_id', $employeeModule->module_id)
                            ->where('table_name', $table)
                            ->where(function($q) use ($joinPath) {
                                $q->whereNull('join_path_id')
                                  ->orWhere('join_path_id', '!=', $joinPath->join_path_id);
                            })
                            ->update([
                                'join_path_id' => $joinPath->join_path_id,
                                'updated_at' => now(),
                            ]);
                    }
                }
            }
        }

        // ============================================
        // Update Intern Module Metadata
        // ============================================
        $internModule = DB::table('system_modules')
            ->where('module_name', 'intern')
            ->orWhere('module_name', 'interns')
            ->first();

        if ($internModule) {
            // Update interns table fields
            $internsJoinPath = DB::table('system_join_paths')
                ->where('path_name', 'organization_persons_to_interns')
                ->first();

            if ($internsJoinPath) {
                DB::table('system_filter_metadata')
                    ->where('module_id', $internModule->module_id)
                    ->where('table_name', 'interns')
                    ->where(function($q) {
                        $q->whereNull('join_path_id')
                          ->orWhere('join_path_id', '!=', DB::raw("(SELECT join_path_id FROM system_join_paths WHERE path_name = 'organization_persons_to_interns')"));
                    })
                    ->update([
                        'join_path_id' => $internsJoinPath->join_path_id,
                        'updated_at' => now(),
                    ]);
            }

            // Update persons table fields
            $personsJoinPath = DB::table('system_join_paths')
                ->where('path_name', 'organization_persons_to_persons')
                ->first();

            if ($personsJoinPath) {
                $personsFieldKeys = ['last_name', 'middle_name', 'full_name', 
                                    'date_of_birth', 'gender', 'marital_status', 'profile_image_url'];
                
                DB::table('system_filter_metadata')
                    ->where('module_id', $internModule->module_id)
                    ->whereIn('field_key', $personsFieldKeys)
                    ->where('table_name', 'persons')
                    ->where(function($q) use ($personsJoinPath) {
                        $q->whereNull('join_path_id')
                          ->orWhere('join_path_id', '!=', $personsJoinPath->join_path_id);
                    })
                    ->update([
                        'join_path_id' => $personsJoinPath->join_path_id,
                        'updated_at' => now(),
                    ]);
            }

            // Update intern_* table fields
            $internTables = [
                'intern_addresses', 'intern_contacts', 'intern_educations',
                'intern_experiences', 'intern_family_members', 'intern_bank_accounts',
                'intern_documents', 'intern_leaves', 'intern_leave_balances',
                'intern_leave_monthly_summaries', 'intern_leave_type_monthly_summaries',
                'intern_leave_category_monthly_summaries', 'intern_exit_records',
                'intern_attendance_timelogs', 'intern_attendance_records',
                'intern_attendance_monthly_summaries', 'intern_attendance_deviation_records',
                'intern_attendance_overtime_records', 'intern_functional_roles',
                'intern_stipends', 'intern_stipend_payments', 'intern_certificates',
                'intern_medicals', 'intern_languages'
            ];

            foreach ($internTables as $table) {
                if (Schema::hasTable($table)) {
                    $joinPath = DB::table('system_join_paths')
                        ->where('path_name', "organization_persons_to_{$table}")
                        ->first();

                    if ($joinPath) {
                        DB::table('system_filter_metadata')
                            ->where('module_id', $internModule->module_id)
                            ->where('table_name', $table)
                            ->where(function($q) use ($joinPath) {
                                $q->whereNull('join_path_id')
                                  ->orWhere('join_path_id', '!=', $joinPath->join_path_id);
                            })
                            ->update([
                                'join_path_id' => $joinPath->join_path_id,
                                'updated_at' => now(),
                            ]);
                    }
                }
            }
        }
    }

    /**
     * Ensure system_modules base_table_name is organization_persons
     */
    private function ensureBaseTableName()
    {
        // Update employee module
        $employeeModule = DB::table('system_modules')
            ->where('module_name', 'employee')
            ->orWhere('module_name', 'employees')
            ->first();

        if ($employeeModule && $employeeModule->base_table_name !== 'organization_persons') {
            DB::table('system_modules')
                ->where('module_id', $employeeModule->module_id)
                ->update([
                    'base_table_name' => 'organization_persons',
                    'updated_at' => now(),
                ]);
        }

        // Update intern module
        $internModule = DB::table('system_modules')
            ->where('module_name', 'intern')
            ->orWhere('module_name', 'interns')
            ->first();

        if ($internModule && $internModule->base_table_name !== 'organization_persons') {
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
        // Optional: You can add rollback logic here if needed
        // Note: Be careful with rollback as it may break existing filters
        
        // For safety, we'll leave the join paths in place
        // If you want to remove them, uncomment the following:
        
        /*
        // Remove join paths (optional - use with caution)
        $pathsToRemove = [
            'organization_persons_to_employees',
            'organization_persons_to_interns',
            // ... add all paths created above
        ];
        
        foreach ($pathsToRemove as $pathName) {
            DB::table('system_join_paths')
                ->where('path_name', $pathName)
                ->update(['is_active' => false]);
        }
        */
    }
};

