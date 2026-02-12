<?php
namespace App\Observers;

use App\Models\PersonModel\OrganizationPersonLeaves;
use App\Models\PersonModel\OrganizationPersonLeaveMonthlySummaries;
use App\Models\PersonModel\OrganizationPersonLeaveCategoryMonthlySummaries;
use App\Models\PersonModel\OrganizationPersonLeaveTypeMonthlySummaries;
use App\Models\PersonModel\OrganizationPersonLeaveBalances;
use App\Observers\OrganizationLeaveEntitlementObserver;
use Carbon\Carbon;

class OrganizationPersonLeavesObserver
{
    // --------------------------
    // CALCULATE LEAVE DAYS
    // --------------------------
    private function calculateLeaveDays(OrganizationPersonLeaves $leave)
    {
        // HALF DAY
        if ($leave->leave_duration_type === 'half_day') {
            return 0.5;
        }

        // HOURLY (Example: 8 hours = 1 day)
        if ($leave->leave_duration_type === 'hourly') {
            return ($leave->total_leave_hours / 8);
        }

        // FULL DAY or RANGE
        // If total_leave_days is already set in database, use it (most accurate)
        if ($leave->total_leave_days && $leave->total_leave_days > 0) {
            return (float) $leave->total_leave_days;
        }

        // Otherwise, calculate from dates
        if ($leave->leave_start_date && $leave->leave_end_date) {
            $start = Carbon::parse($leave->leave_start_date);
            $end   = Carbon::parse($leave->leave_end_date);
            
            // If same day, return 1 for full_day, 0.5 for half_day
            if ($start->isSameDay($end)) {
                return $leave->leave_duration_type === 'full_day' ? 1 : 0.5;
            }
            
            // Different days, calculate the difference
            return $start->diffInDays($end) + 1;
        }

        // Fallback: if full_day but no dates, return 1
        if ($leave->leave_duration_type === 'full_day') {
            return 1;
        }

        return 0;
    }

    // ----------------------------------
    // WHEN LEAVE IS CREATED OR UPDATED
    // ----------------------------------
    public function saved(OrganizationPersonLeaves $leave)
    {
        $year = Carbon::parse($leave->leave_start_date)->year;
        $month = Carbon::parse($leave->leave_start_date)->month;

        // Update main monthly summary
        $summary = OrganizationPersonLeaveMonthlySummaries::firstOrNew([
            'organization_person_id' => $leave->organization_person_id,
            'organization_id' => $leave->organization_id,
            'year' => $year,
            'month' => $month,
        ]);

        $summary->organization_entity_id = $leave->organization_entity_id ?? null;

        // Fetch all leaves for this person/month
        $leaves = OrganizationPersonLeaves::with(['leaveType', 'leaveCategory'])
            ->where('organization_id', $leave->organization_id)
            ->where('organization_person_id', $leave->organization_person_id)
            ->whereYear('leave_start_date', $year)
            ->whereMonth('leave_start_date', $month)
            ->get();

        if ($leaves->isEmpty()) {
            $summary->delete();
            // Also delete category and type summaries
            OrganizationPersonLeaveCategoryMonthlySummaries::where([
                'organization_person_id' => $leave->organization_person_id,
                'organization_id' => $leave->organization_id,
                'year' => $year,
                'month' => $month,
            ])->delete();
            OrganizationPersonLeaveTypeMonthlySummaries::where([
                'organization_person_id' => $leave->organization_person_id,
                'organization_id' => $leave->organization_id,
                'year' => $year,
                'month' => $month,
            ])->delete();
            return;
        }

        // Reset counters
        $summary->total_leave_days = 0;
        $summary->approved_leave_days = 0;
        $summary->unapproved_leave_days = 0;
        $summary->casual_leaves = 0;
        $summary->medical_leaves = 0;
        $summary->earned_leaves = 0;
        $summary->compensatory_off_leaves = 0;
        $summary->leave_without_pay = 0;
        $summary->leave_with_pay = 0;

        // Track category and type summaries
        $categorySummaries = [];
        $typeSummaries = [];

        // Recalculate all leave days
        foreach ($leaves as $l) {
            $days = $this->calculateLeaveDays($l);

            $summary->total_leave_days += $days;

            // Approved / Unapproved
            if ($l->leave_status === 'Approved') {
                $summary->approved_leave_days += $days;
            } else {
                $summary->unapproved_leave_days += $days;
            }

            // TYPE
            if ($l->leaveType) {
                $typeId = $l->leaveType->organization_leave_type_id;
                if (!isset($typeSummaries[$typeId])) {
                    $typeSummaries[$typeId] = [
                        'total_leaves' => 0,
                        'approved_leaves' => 0,
                        'unapproved_leaves' => 0,
                        'rejected_leaves' => 0,
                    ];
                }
                $typeSummaries[$typeId]['total_leaves'] += $days;
                if ($l->leave_status === 'Approved') {
                    $typeSummaries[$typeId]['approved_leaves'] += $days;
                } elseif ($l->leave_status === 'Rejected') {
                    $typeSummaries[$typeId]['rejected_leaves'] += $days;
                } else {
                    $typeSummaries[$typeId]['unapproved_leaves'] += $days;
                }

                // Match leave types (case-insensitive, handles variations and nulls)
                $typeName = trim(strtolower($l->leaveType->leave_type_name ?? ''));
                if (strpos($typeName, 'casual') !== false) {
                    $summary->casual_leaves += $days;
                } elseif (strpos($typeName, 'medical') !== false || strpos($typeName, 'sick') !== false) {
                    $summary->medical_leaves += $days;
                }
            }

            // CATEGORY
            if ($l->leaveCategory) {
                $catId = $l->leaveCategory->organization_leave_category_id;
                if (!isset($categorySummaries[$catId])) {
                    $categorySummaries[$catId] = [
                        'total_leaves' => 0,
                        'approved_leaves' => 0,
                        'unapproved_leaves' => 0,
                        'rejected_leaves' => 0,
                    ];
                }
                $categorySummaries[$catId]['total_leaves'] += $days;
                if ($l->leave_status === 'Approved') {
                    $categorySummaries[$catId]['approved_leaves'] += $days;
                } elseif ($l->leave_status === 'Rejected') {
                    $categorySummaries[$catId]['rejected_leaves'] += $days;
                } else {
                    $categorySummaries[$catId]['unapproved_leaves'] += $days;
                }

                // Match leave categories (case-insensitive, handles variations and nulls)
                $catName = trim(strtolower($l->leaveCategory->leave_category_name ?? ''));
                if (strpos($catName, 'paid') !== false || strpos($catName, 'statutory') !== false) {
                    $summary->leave_with_pay += $days;
                } elseif (strpos($catName, 'without pay') !== false || strpos($catName, 'unpaid') !== false) {
                    $summary->leave_without_pay += $days;
                } elseif (strpos($catName, 'earned') !== false) {
                    $summary->earned_leaves += $days;
                } elseif (strpos($catName, 'compensatory') !== false || strpos($catName, 'comp off') !== false) {
                    $summary->compensatory_off_leaves += $days;
                }
            }
        }

        $summary->save();

        // Update leave balance when leave status changes (especially when approved)
        $this->updateLeaveBalance($leave);

        // Update category summaries
        foreach ($categorySummaries as $catId => $data) {
            OrganizationPersonLeaveCategoryMonthlySummaries::updateOrCreate(
                [
                    'organization_person_id' => $leave->organization_person_id,
                    'organization_id' => $leave->organization_id,
                    'year' => $year,
                    'month' => $month,
                    'organization_leave_category_id' => $catId,
                ],
                array_merge($data, [
                    'organization_entity_id' => $leave->organization_entity_id ?? null,
                ])
            );
        }

        // Update type summaries
        foreach ($typeSummaries as $typeId => $data) {
            OrganizationPersonLeaveTypeMonthlySummaries::updateOrCreate(
                [
                    'organization_person_id' => $leave->organization_person_id,
                    'organization_id' => $leave->organization_id,
                    'year' => $year,
                    'month' => $month,
                    'organization_leave_type_id' => $typeId,
                ],
                array_merge($data, [
                    'organization_entity_id' => $leave->organization_entity_id ?? null,
                ])
            );
        }
    }

    // ----------------------------------
    // WHEN LEAVE IS DELETED
    // ----------------------------------
    public function deleted(OrganizationPersonLeaves $leave)
    {
        $year = Carbon::parse($leave->leave_start_date)->year;
        $month = Carbon::parse($leave->leave_start_date)->month;

        $summary = OrganizationPersonLeaveMonthlySummaries::where([
            'organization_person_id' => $leave->organization_person_id,
            'organization_id' => $leave->organization_id,
            'year' => $year,
            'month' => $month,
        ])->first();

        if (!$summary) {
            // Also clean up category and type summaries
            OrganizationPersonLeaveCategoryMonthlySummaries::where([
                'organization_person_id' => $leave->organization_person_id,
                'organization_id' => $leave->organization_id,
                'year' => $year,
                'month' => $month,
            ])->delete();
            OrganizationPersonLeaveTypeMonthlySummaries::where([
                'organization_person_id' => $leave->organization_person_id,
                'organization_id' => $leave->organization_id,
                'year' => $year,
                'month' => $month,
            ])->delete();
            return;
        }

        // Recalculate after delete (cleanest way)
        $remainingLeaves = OrganizationPersonLeaves::with(['leaveType', 'leaveCategory'])
            ->where('organization_id', $leave->organization_id)
            ->where('organization_person_id', $leave->organization_person_id)
            ->whereYear('leave_start_date', $year)
            ->whereMonth('leave_start_date', $month)
            ->get();

        if ($remainingLeaves->isEmpty()) {
            $summary->delete();
            // Also delete category and type summaries
            OrganizationPersonLeaveCategoryMonthlySummaries::where([
                'organization_person_id' => $leave->organization_person_id,
                'organization_id' => $leave->organization_id,
                'year' => $year,
                'month' => $month,
            ])->delete();
            OrganizationPersonLeaveTypeMonthlySummaries::where([
                'organization_person_id' => $leave->organization_person_id,
                'organization_id' => $leave->organization_id,
                'year' => $year,
                'month' => $month,
            ])->delete();
            
            // Update leave balance even when all leaves are deleted (balance should reflect 0 taken days)
            $this->updateLeaveBalance($leave);
            return;
        }

        // Reset summary and recalc from scratch
        $summary->total_leave_days = 0;
        $summary->approved_leave_days = 0;
        $summary->unapproved_leave_days = 0;
        $summary->casual_leaves = 0;
        $summary->medical_leaves = 0;
        $summary->earned_leaves = 0;
        $summary->compensatory_off_leaves = 0;
        $summary->leave_without_pay = 0;
        $summary->leave_with_pay = 0;

        // Track category and type summaries
        $categorySummaries = [];
        $typeSummaries = [];

        foreach ($remainingLeaves as $l) {
            $days = $this->calculateLeaveDays($l);

            $summary->total_leave_days += $days;

            if ($l->leave_status === 'Approved') {
                $summary->approved_leave_days += $days;
            } else {
                $summary->unapproved_leave_days += $days;
            }

            // TYPE
            if ($l->leaveType) {
                $typeId = $l->leaveType->organization_leave_type_id;
                if (!isset($typeSummaries[$typeId])) {
                    $typeSummaries[$typeId] = [
                        'total_leaves' => 0,
                        'approved_leaves' => 0,
                        'unapproved_leaves' => 0,
                        'rejected_leaves' => 0,
                    ];
                }
                $typeSummaries[$typeId]['total_leaves'] += $days;
                if ($l->leave_status === 'Approved') {
                    $typeSummaries[$typeId]['approved_leaves'] += $days;
                } elseif ($l->leave_status === 'Rejected') {
                    $typeSummaries[$typeId]['rejected_leaves'] += $days;
                } else {
                    $typeSummaries[$typeId]['unapproved_leaves'] += $days;
                }

                // Match leave types (case-insensitive, handles variations and nulls)
                $typeName = trim(strtolower($l->leaveType->leave_type_name ?? ''));
                if (strpos($typeName, 'casual') !== false) {
                    $summary->casual_leaves += $days;
                } elseif (strpos($typeName, 'medical') !== false || strpos($typeName, 'sick') !== false) {
                    $summary->medical_leaves += $days;
                }
            }

            // CATEGORY
            if ($l->leaveCategory) {
                $catId = $l->leaveCategory->organization_leave_category_id;
                if (!isset($categorySummaries[$catId])) {
                    $categorySummaries[$catId] = [
                        'total_leaves' => 0,
                        'approved_leaves' => 0,
                        'unapproved_leaves' => 0,
                        'rejected_leaves' => 0,
                    ];
                }
                $categorySummaries[$catId]['total_leaves'] += $days;
                if ($l->leave_status === 'Approved') {
                    $categorySummaries[$catId]['approved_leaves'] += $days;
                } elseif ($l->leave_status === 'Rejected') {
                    $categorySummaries[$catId]['rejected_leaves'] += $days;
                } else {
                    $categorySummaries[$catId]['unapproved_leaves'] += $days;
                }

                // Match leave categories (case-insensitive, handles variations and nulls)
                $catName = trim(strtolower($l->leaveCategory->leave_category_name ?? ''));
                if (strpos($catName, 'paid') !== false || strpos($catName, 'statutory') !== false) {
                    $summary->leave_with_pay += $days;
                } elseif (strpos($catName, 'without pay') !== false || strpos($catName, 'unpaid') !== false) {
                    $summary->leave_without_pay += $days;
                } elseif (strpos($catName, 'earned') !== false) {
                    $summary->earned_leaves += $days;
                } elseif (strpos($catName, 'compensatory') !== false || strpos($catName, 'comp off') !== false) {
                    $summary->compensatory_off_leaves += $days;
                }
            }
        }

        $summary->save();

        // Update leave balance after delete
        $this->updateLeaveBalance($leave);

        // Update category summaries
        foreach ($categorySummaries as $catId => $data) {
            OrganizationPersonLeaveCategoryMonthlySummaries::updateOrCreate(
                [
                    'organization_person_id' => $leave->organization_person_id,
                    'organization_id' => $leave->organization_id,
                    'year' => $year,
                    'month' => $month,
                    'organization_leave_category_id' => $catId,
                ],
                array_merge($data, [
                    'organization_entity_id' => $leave->organization_entity_id ?? null,
                ])
            );
        }

        // Update type summaries
        foreach ($typeSummaries as $typeId => $data) {
            OrganizationPersonLeaveTypeMonthlySummaries::updateOrCreate(
                [
                    'organization_person_id' => $leave->organization_person_id,
                    'organization_id' => $leave->organization_id,
                    'year' => $year,
                    'month' => $month,
                    'organization_leave_type_id' => $typeId,
                ],
                array_merge($data, [
                    'organization_entity_id' => $leave->organization_entity_id ?? null,
                ])
            );
        }
    }

    // ----------------------------------
    // UPDATE LEAVE BALANCE
    // ----------------------------------
    private function updateLeaveBalance(OrganizationPersonLeaves $leave)
    {
        if (!$leave->organization_person_id || !$leave->organization_leave_type_id) {
            return;
        }

        // Get organization_id from the leave or find it from employee/intern
        $orgId = $leave->organization_id;
        
        if (!$orgId) {
            // Try to get employee or intern to find organization_id
            $employee = \App\Models\EmployeesModel\Employees::where('organization_person_id', $leave->organization_person_id)->first();
            $intern = \App\Models\InterModel\Interns::where('organization_person_id', $leave->organization_person_id)->first();
            $orgId = $employee ? $employee->organization_id : ($intern ? $intern->organization_id : null);
        }

        if (!$orgId) {
            return; // Can't update balance without organization_id
        }

        // Find existing balance for this person and leave type
        $balance = OrganizationPersonLeaveBalances::where('organization_person_id', $leave->organization_person_id)
            ->where('organization_leave_type_id', $leave->organization_leave_type_id)
            ->first();

        // If balance doesn't exist, try to create it from entitlement
        if (!$balance) {
            // Check if entitlement exists
            $entitlement = \App\Models\OrganizationModel\OrganizationLeaveEntitlement::where('organization_id', $orgId)
                ->where('organization_leave_type_id', $leave->organization_leave_type_id)
                ->first();

            if ($entitlement) {
                $balance = OrganizationPersonLeaveBalances::create([
                    'organization_person_id' => $leave->organization_person_id,
                    'organization_id' => $orgId,
                    'organization_entity_id' => $entitlement->organization_entity_id,
                    'organization_leave_type_id' => $leave->organization_leave_type_id,
                    'leave_period_start_date' => now()->startOfYear(),
                    'leave_period_end_date' => now()->endOfYear(),
                    'entitled_days' => $entitlement->entitled_days,
                    'carry_forward_days' => $entitlement->carry_forward_days ?? 0,
                    'leave_taken_days' => 0,
                    'encashed_days' => 0,
                    'adjusted_days' => 0,
                    'last_updated_at' => now(),
                ]);
            } else {
                // No entitlement, create balance with defaults
                $balance = OrganizationPersonLeaveBalances::create([
                    'organization_person_id' => $leave->organization_person_id,
                    'organization_id' => $orgId,
                    'organization_leave_type_id' => $leave->organization_leave_type_id,
                    'leave_period_start_date' => now()->startOfYear(),
                    'leave_period_end_date' => now()->endOfYear(),
                    'entitled_days' => 0,
                    'carry_forward_days' => 0,
                    'leave_taken_days' => 0,
                    'encashed_days' => 0,
                    'adjusted_days' => 0,
                    'last_updated_at' => now(),
                ]);
            }
        }

        // Calculate total approved leave days for this person and leave type
        // This query will automatically exclude the deleted leave since it's already removed from DB
        $leaveTaken = OrganizationPersonLeaves::where('organization_person_id', $leave->organization_person_id)
            ->where('organization_leave_type_id', $leave->organization_leave_type_id)
            ->where('leave_status', 'Approved')
            ->sum('total_leave_days');

        // Update balance
        // Note: balance_days is a generated column, so we don't set it manually
        $balance->leave_taken_days = $leaveTaken ?? 0;
        $balance->last_updated_at = now();
        $balance->save();
    }
}

