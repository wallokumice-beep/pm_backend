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
        // Employee-related tables - rename employee_id to organization_person_id
        $employeeTables = [
            'employee_addresses',
            'employee_contacts',
            'employee_educations',
            'employee_experiences',
            'employee_family_members',
            'employee_bank_accounts',
            'employee_documents',
            'employee_leaves',
            'employee_leave_balances',
            'employee_leave_monthly_summaries',
            'employee_employment_records',
            'employee_increments',
            'employee_medicals',
            'employee_languages',
            'employee_exits',
            'employee_work_shift_assignments',
            'employee_work_shift_rotation_assignments',
            'employee_attendance_timelogs',
            'employee_attendance_records',
            'employee_attendance_monthly_summaries',
            'employee_attendance_deviation_records',
            'employee_attendance_overtime_records',
            'employee_functional_roles',
            'organization_payroll_employee_salary_structures',
            'employee_payslips',
            'organization_payroll_run_employees',
            'organization_payroll_adjustments',
            'organization_payroll_securities',
            'organization_payroll_security_transactions',
            'organization_payroll_loans',
            'organization_payroll_loan_transactions',
            'PayrollReimbursements',
            'organization_payroll_advances',
            'organization_payroll_journal_entries',
            'organization_project_task_time_logs',
            'organization_project_team_members',
            'organization_ems_lead_activities',
            'organization_ems_batch_classes',
            'organization_ems_demo_sessions',
        ];

        foreach ($employeeTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'employee_id')) {
                // Use raw SQL for more reliable column renaming
                DB::statement("ALTER TABLE `{$tableName}` CHANGE `employee_id` `organization_person_id` INT UNSIGNED NULL");
            }
        }

        // Intern-related tables - rename intern_id to organization_person_id
        $internTables = [
            'intern_addresses',
            'intern_contacts',
            'intern_educations',
            'intern_experiences',
            'intern_family_members',
            'intern_bank_accounts',
            'intern_documents',
            'intern_leaves',
            'intern_leave_balances',
            'intern_leave_monthly_summaries',
            'intern_leave_type_monthly_summaries',
            'intern_leave_category_monthly_summaries',
            'intern_exit_records',
            'intern_attendance_timelogs',
            'intern_attendance_records',
            'intern_attendance_monthly_summaries',
            'intern_attendance_deviation_records',
            'intern_attendance_overtime_records',
            'intern_functional_roles',
            'intern_stipends',
            'intern_stipend_payments',
            'intern_certificates',
            'intern_medicals',
            'intern_languages',
        ];

        foreach ($internTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'intern_id')) {
                // Use raw SQL for more reliable column renaming
                DB::statement("ALTER TABLE `{$tableName}` CHANGE `intern_id` `organization_person_id` INT UNSIGNED NULL");
            }
        }

        // Update specific columns in interns table
        if (Schema::hasTable('interns') && Schema::hasColumn('interns', 'mentor_employee_id')) {
            DB::statement("ALTER TABLE `interns` CHANGE `mentor_employee_id` `mentor_organization_person_id` INT UNSIGNED NULL");
        }

        // Update approved_by, rejected_by columns in employee_leaves
        if (Schema::hasTable('employee_leaves')) {
            if (Schema::hasColumn('employee_leaves', 'approved_by')) {
                // Note: approved_by stores organization_person_id, so we keep the column name
                // but need to ensure it references organization_persons table
            }
            if (Schema::hasColumn('employee_leaves', 'rejected_by')) {
                // Same for rejected_by
            }
        }

        // Update approved_by columns in intern_leaves
        if (Schema::hasTable('intern_leaves')) {
            if (Schema::hasColumn('intern_leaves', 'approved_by')) {
                // Note: approved_by stores organization_person_id
            }
        }

        // Update issued_by_employee_id in intern_certificates
        if (Schema::hasTable('intern_certificates') && Schema::hasColumn('intern_certificates', 'issued_by_employee_id')) {
            DB::statement("ALTER TABLE `intern_certificates` CHANGE `issued_by_employee_id` `issued_by_organization_person_id` INT UNSIGNED NULL");
        }

        // Update approved_by_employee_id in employee_attendance_overtime_records
        if (Schema::hasTable('employee_attendance_overtime_records') && Schema::hasColumn('employee_attendance_overtime_records', 'approved_by_employee_id')) {
            DB::statement("ALTER TABLE `employee_attendance_overtime_records` CHANGE `approved_by_employee_id` `approved_by_organization_person_id` INT UNSIGNED NULL");
        }

        // Update approved_by_intern_manager_id in intern_attendance_overtime_records
        if (Schema::hasTable('intern_attendance_overtime_records') && Schema::hasColumn('intern_attendance_overtime_records', 'approved_by_intern_manager_id')) {
            DB::statement("ALTER TABLE `intern_attendance_overtime_records` CHANGE `approved_by_intern_manager_id` `approved_by_organization_person_id` INT UNSIGNED NULL");
        }

        // Update trainer_employee_id in organization_ems_batch_classes
        if (Schema::hasTable('organization_ems_batch_classes') && Schema::hasColumn('organization_ems_batch_classes', 'trainer_employee_id')) {
            DB::statement("ALTER TABLE `organization_ems_batch_classes` CHANGE `trainer_employee_id` `trainer_organization_person_id` INT UNSIGNED NULL");
        }

        // Update trainer_employee_id in organization_ems_demo_sessions
        if (Schema::hasTable('organization_ems_demo_sessions') && Schema::hasColumn('organization_ems_demo_sessions', 'trainer_employee_id')) {
            DB::statement("ALTER TABLE `organization_ems_demo_sessions` CHANGE `trainer_employee_id` `trainer_organization_person_id` INT UNSIGNED NULL");
        }

        // Update assigned_employee_id in organization_project_tasks
        if (Schema::hasTable('organization_project_tasks') && Schema::hasColumn('organization_project_tasks', 'assigned_employee_id')) {
            DB::statement("ALTER TABLE `organization_project_tasks` CHANGE `assigned_employee_id` `assigned_organization_person_id` INT UNSIGNED NULL");
        }

        // Update project_lead_employee_id in organization_project_projects
        if (Schema::hasTable('organization_project_projects') && Schema::hasColumn('organization_project_projects', 'project_lead_employee_id')) {
            DB::statement("ALTER TABLE `organization_project_projects` CHANGE `project_lead_employee_id` `project_lead_organization_person_id` INT UNSIGNED NULL");
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Employee-related tables - revert organization_person_id back to employee_id
        $employeeTables = [
            'employee_addresses',
            'employee_contacts',
            'employee_educations',
            'employee_experiences',
            'employee_family_members',
            'employee_bank_accounts',
            'employee_documents',
            'employee_leaves',
            'employee_leave_balances',
            'employee_leave_monthly_summaries',
            'employee_employment_records',
            'employee_increments',
            'employee_medicals',
            'employee_languages',
            'employee_exits',
            'employee_work_shift_assignments',
            'employee_work_shift_rotation_assignments',
            'employee_attendance_timelogs',
            'employee_attendance_records',
            'employee_attendance_monthly_summaries',
            'employee_attendance_deviation_records',
            'employee_attendance_overtime_records',
            'employee_functional_roles',
            'organization_payroll_employee_salary_structures',
            'employee_payslips',
            'organization_payroll_run_employees',
            'organization_payroll_adjustments',
            'organization_payroll_securities',
            'organization_payroll_security_transactions',
            'organization_payroll_loans',
            'organization_payroll_loan_transactions',
            'PayrollReimbursements',
            'organization_payroll_advances',
            'organization_payroll_journal_entries',
            'organization_project_task_time_logs',
            'organization_project_team_members',
            'organization_ems_lead_activities',
            'organization_ems_batch_classes',
            'organization_ems_demo_sessions',
        ];

        foreach ($employeeTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'organization_person_id')) {
                DB::statement("ALTER TABLE `{$tableName}` CHANGE `organization_person_id` `employee_id` INT UNSIGNED NULL");
            }
        }

        // Intern-related tables - revert organization_person_id back to intern_id
        $internTables = [
            'intern_addresses',
            'intern_contacts',
            'intern_educations',
            'intern_experiences',
            'intern_family_members',
            'intern_bank_accounts',
            'intern_documents',
            'intern_leaves',
            'intern_leave_balances',
            'intern_leave_monthly_summaries',
            'intern_leave_type_monthly_summaries',
            'intern_leave_category_monthly_summaries',
            'intern_exit_records',
            'intern_attendance_timelogs',
            'intern_attendance_records',
            'intern_attendance_monthly_summaries',
            'intern_attendance_deviation_records',
            'intern_attendance_overtime_records',
            'intern_functional_roles',
            'intern_stipends',
            'intern_stipend_payments',
            'intern_certificates',
            'intern_medicals',
            'intern_languages',
        ];

        foreach ($internTables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'organization_person_id')) {
                DB::statement("ALTER TABLE `{$tableName}` CHANGE `organization_person_id` `intern_id` INT UNSIGNED NULL");
            }
        }

        // Revert specific columns in interns table
        if (Schema::hasTable('interns') && Schema::hasColumn('interns', 'mentor_organization_person_id')) {
            DB::statement("ALTER TABLE `interns` CHANGE `mentor_organization_person_id` `mentor_employee_id` INT UNSIGNED NULL");
        }

        // Revert issued_by_organization_person_id in intern_certificates
        if (Schema::hasTable('intern_certificates') && Schema::hasColumn('intern_certificates', 'issued_by_organization_person_id')) {
            DB::statement("ALTER TABLE `intern_certificates` CHANGE `issued_by_organization_person_id` `issued_by_employee_id` INT UNSIGNED NULL");
        }

        // Revert approved_by_organization_person_id in employee_attendance_overtime_records
        if (Schema::hasTable('employee_attendance_overtime_records') && Schema::hasColumn('employee_attendance_overtime_records', 'approved_by_organization_person_id')) {
            DB::statement("ALTER TABLE `employee_attendance_overtime_records` CHANGE `approved_by_organization_person_id` `approved_by_employee_id` INT UNSIGNED NULL");
        }

        // Revert approved_by_organization_person_id in intern_attendance_overtime_records
        if (Schema::hasTable('intern_attendance_overtime_records') && Schema::hasColumn('intern_attendance_overtime_records', 'approved_by_organization_person_id')) {
            DB::statement("ALTER TABLE `intern_attendance_overtime_records` CHANGE `approved_by_organization_person_id` `approved_by_intern_manager_id` INT UNSIGNED NULL");
        }

        // Revert trainer_organization_person_id in organization_ems_batch_classes
        if (Schema::hasTable('organization_ems_batch_classes') && Schema::hasColumn('organization_ems_batch_classes', 'trainer_organization_person_id')) {
            DB::statement("ALTER TABLE `organization_ems_batch_classes` CHANGE `trainer_organization_person_id` `trainer_employee_id` INT UNSIGNED NULL");
        }

        // Revert trainer_organization_person_id in organization_ems_demo_sessions
        if (Schema::hasTable('organization_ems_demo_sessions') && Schema::hasColumn('organization_ems_demo_sessions', 'trainer_organization_person_id')) {
            DB::statement("ALTER TABLE `organization_ems_demo_sessions` CHANGE `trainer_organization_person_id` `trainer_employee_id` INT UNSIGNED NULL");
        }

        // Revert assigned_organization_person_id in organization_project_tasks
        if (Schema::hasTable('organization_project_tasks') && Schema::hasColumn('organization_project_tasks', 'assigned_organization_person_id')) {
            DB::statement("ALTER TABLE `organization_project_tasks` CHANGE `assigned_organization_person_id` `assigned_employee_id` INT UNSIGNED NULL");
        }

        // Revert project_lead_organization_person_id in organization_project_projects
        if (Schema::hasTable('organization_project_projects') && Schema::hasColumn('organization_project_projects', 'project_lead_organization_person_id')) {
            DB::statement("ALTER TABLE `organization_project_projects` CHANGE `project_lead_organization_person_id` `project_lead_employee_id` INT UNSIGNED NULL");
        }
    }
};


