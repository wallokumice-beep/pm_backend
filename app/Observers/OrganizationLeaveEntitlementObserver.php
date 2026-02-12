<?php

// namespace App\Observers;

// use App\Models\EmployeesModel\EmployeeLeaves;
// use App\Models\EmployeesModel\Employees;
// use App\Models\OrganizationModel\OrganizationLeaveEntitlement;
// use App\Models\EmployeesModel\EmployeeLeaveBalances;

// class OrganizationLeaveEntitlementObserver
// {
// public function created(OrganizationLeaveEntitlement $entitlement)
// {
//     $employees = Employees::where('organization_id', $entitlement->organization_id)->get();

//     foreach ($employees as $employee) {
//         // ✅ Calculate already approved leave days for this employee + leave type
//         $leaveTaken = EmployeeLeaves::where('employee_id', $employee->employee_id)
//             ->where('organization_leave_type_id', $entitlement->organization_leave_type_id)
//             ->where('leave_status', 'approved')
//             ->sum('total_leave_days');
//         $carryForward = $entitlement->carry_forward_days ?? 0;
//         $balanceDays = ($entitlement->entitled_days) - $leaveTaken;

//         EmployeeLeaveBalances::create([
//             'employee_id'                => $employee->employee_id,
//             'employee_code'                => $employee->employee_code,
//             'organization_id'            => $entitlement->organization_id,
//             'organization_entity_id'     => $entitlement->organization_entity_id,
//             'organization_leave_type_id' => $entitlement->organization_leave_type_id,
//             'leave_period_start_date'    => now()->startOfYear(),
//             'leave_period_end_date'      => now()->endOfYear(),
//             'entitled_days'              => $entitlement->entitled_days,
//             'carry_forward_days'         => $carryForward,
//             'leave_taken_days'           => $leaveTaken,
//             'encashed_days'              => 0, 
//             'adjusted_days'              => 0, 
//             'last_updated_at'            => now(),
//         ]);
//     }
// }

// }


namespace App\Observers;

use App\Models\PersonModel\OrganizationPersonLeaves;
use App\Models\EmployeesModel\Employees;
use App\Models\OrganizationModel\OrganizationLeaveEntitlement;
use App\Models\PersonModel\OrganizationPersonLeaveBalances;

class OrganizationLeaveEntitlementObserver
{
    /**
     * Called when a leave entitlement is created
     */
    public function created(OrganizationLeaveEntitlement $entitlement)
    {
        // Get all employees for this organization
        $employees = Employees::where('organization_id', $entitlement->organization_id)->get();

        foreach ($employees as $employee) {
            if ($employee->organization_person_id) {
                $this->createOrUpdateBalance($employee->employee_id, $entitlement->organization_leave_type_id);
            }
        }

        // Also get all interns for this organization
        $interns = \App\Models\InterModel\Interns::where('organization_id', $entitlement->organization_id)->get();
        
        foreach ($interns as $intern) {
            if ($intern->organization_person_id) {
                // Use the same balance creation logic but for interns
                $this->createOrUpdateBalanceForPerson($intern->organization_person_id, $entitlement);
            }
        }
    }

    /**
     * Create or update balance for any organization person (employee or intern)
     */
    private function createOrUpdateBalanceForPerson($organizationPersonId, $entitlement)
    {
        // Calculate already approved leave days
        $leaveTaken = \App\Models\PersonModel\OrganizationPersonLeaves::where('organization_person_id', $organizationPersonId)
            ->where('organization_leave_type_id', $entitlement->organization_leave_type_id)
            ->where('leave_status', 'Approved')
            ->sum('total_leave_days');

        // Prepare data
        $entitledDays = $entitlement->entitled_days;
        $carryForward = $entitlement->carry_forward_days ?? 0;

        // Check if balance exists
        $balance = \App\Models\PersonModel\OrganizationPersonLeaveBalances::where('organization_person_id', $organizationPersonId)
            ->where('organization_leave_type_id', $entitlement->organization_leave_type_id)
            ->first();

        // Note: balance_days is a generated column, so we don't set it manually
        if ($balance) {
            // Update existing balance
            $balance->update([
                'entitled_days'          => $entitledDays,
                'carry_forward_days'     => $carryForward,
                'leave_taken_days'       => $leaveTaken,
                'organization_entity_id' => $entitlement->organization_entity_id,
                'encashed_days'          => $balance->encashed_days ?? 0,
                'adjusted_days'          => $balance->adjusted_days ?? 0,
                'last_updated_at'        => now(),
            ]);
        } else {
            // Create new balance (balance_days will be calculated automatically by the database)
            \App\Models\PersonModel\OrganizationPersonLeaveBalances::create([
                'organization_person_id'     => $organizationPersonId,
                'organization_id'            => $entitlement->organization_id,
                'organization_entity_id'     => $entitlement->organization_entity_id,
                'organization_leave_type_id' => $entitlement->organization_leave_type_id,
                'leave_period_start_date'    => now()->startOfYear(),
                'leave_period_end_date'      => now()->endOfYear(),
                'entitled_days'              => $entitledDays,
                'carry_forward_days'         => $carryForward,
                'leave_taken_days'           => $leaveTaken,
                'encashed_days'              => 0,
                'adjusted_days'              => 0,
                'last_updated_at'            => now(),
            ]);
        }
    }

    /**
     * Called when a leave entitlement is updated
     */
    public function updated(OrganizationLeaveEntitlement $entitlement)
    {
        // Recalculate balances for all employees and interns when entitlement is updated
        $employees = Employees::where('organization_id', $entitlement->organization_id)->get();

        foreach ($employees as $employee) {
            if ($employee->organization_person_id) {
                $this->createOrUpdateBalance($employee->employee_id, $entitlement->organization_leave_type_id);
            }
        }

        // Also update balances for interns
        $interns = \App\Models\InterModel\Interns::where('organization_id', $entitlement->organization_id)->get();
        
        foreach ($interns as $intern) {
            if ($intern->organization_person_id) {
                $this->createOrUpdateBalanceForPerson($intern->organization_person_id, $entitlement);
            }
        }
    }

    /**
     * Called when a leave entitlement is deleted
     */
    public function deleted(OrganizationLeaveEntitlement $entitlement)
    {
        // Remove all balances for this entitlement
        OrganizationPersonLeaveBalances::where('organization_leave_type_id', $entitlement->organization_leave_type_id)
            ->where('organization_id', $entitlement->organization_id)
            ->delete();
    }

    /**
     * Create or update balance when employee applies leave or entitlement is added
     */
    public static function createBalanceIfNotExists($employee_id, $organization_leave_type_id)
    {
        $observer = new self();
        $observer->createOrUpdateBalance($employee_id, $organization_leave_type_id);
    }

    /**
     * Core logic for creating or updating leave balance
     */
    private function createOrUpdateBalance($employee_id, $organization_leave_type_id)
    {
        $employee = Employees::find($employee_id);
        if (!$employee || !$employee->organization_person_id) return;

        // Check if entitlement exists
        $entitlement = OrganizationLeaveEntitlement::where('organization_id', $employee->organization_id)
            ->where('organization_leave_type_id', $organization_leave_type_id)
            ->first();

        // Calculate already approved leave days
        $leaveTaken = OrganizationPersonLeaves::where('organization_person_id', $employee->organization_person_id)
            ->where('organization_leave_type_id', $organization_leave_type_id)
            ->where('leave_status', 'Approved')
            ->sum('total_leave_days');

        // Prepare data
        $entitledDays = $entitlement ? $entitlement->entitled_days : 0;
        $carryForward = $entitlement ? ($entitlement->carry_forward_days ?? 0) : 0;
        $organizationEntityId = $entitlement ? $entitlement->organization_entity_id : null;

        // Check if balance exists
        $balance = OrganizationPersonLeaveBalances::where('organization_person_id', $employee->organization_person_id)
            ->where('organization_leave_type_id', $organization_leave_type_id)
            ->first();

        // Note: balance_days is a generated column, so we don't set it manually
        if ($balance) {
            // Update existing balance
            $balance->update([
                'entitled_days'          => $entitledDays,
                'carry_forward_days'     => $carryForward,
                'leave_taken_days'       => $leaveTaken,
                'organization_entity_id' => $organizationEntityId,
                'encashed_days'          => $balance->encashed_days ?? 0,
                'adjusted_days'          => $balance->adjusted_days ?? 0,
                'last_updated_at'        => now(),
            ]);
        } else {
            // Create new balance (balance_days will be calculated automatically by the database)
            OrganizationPersonLeaveBalances::create([
                'organization_person_id'     => $employee->organization_person_id,
                'organization_id'            => $employee->organization_id,
                'organization_entity_id'     => $organizationEntityId,
                'organization_leave_type_id' => $organization_leave_type_id,
                'leave_period_start_date'    => now()->startOfYear(),
                'leave_period_end_date'      => now()->endOfYear(),
                'entitled_days'              => $entitledDays,
                'carry_forward_days'         => $carryForward,
                'leave_taken_days'           => $leaveTaken,
                'encashed_days'              => 0,
                'adjusted_days'              => 0,
                'last_updated_at'            => now(),
            ]);
        }
    }

    /**
     * Call this function when an employee leave is deleted
     */
    public static function updateBalanceOnLeaveDelete($organization_person_leave)
    {
        $balance = OrganizationPersonLeaveBalances::where('organization_person_id', $organization_person_leave->organization_person_id)
            ->where('organization_leave_type_id', $organization_person_leave->organization_leave_type_id)
            ->first();

        if ($balance) {
            $newLeaveTaken = max($balance->leave_taken_days - $organization_person_leave->total_leave_days, 0);
            
            // Note: balance_days is a generated column, so we don't set it manually
            $balance->update([
                'leave_taken_days' => $newLeaveTaken,
                'last_updated_at'  => now(),
            ]);
        }
    }
}







