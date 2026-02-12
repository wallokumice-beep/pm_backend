# Organization Person ID Fixes Needed

This document lists all controllers that need to be updated to properly use `organization_person_id` instead of `employee_id`.

## Issues Found:

### 1. Controllers using `employee_id` but validating against `exists:employees,organization_person_id`
**Issue**: Field name doesn't match the validation - should use `organization_person_id` as field name

#### Fixed:
- ✅ EmployeeLeaveController - FIXED
- ✅ EmployeeRecordController - FIXED
- ✅ EmployeeFunctionRoleController - FIXED

#### Need Fix:
- PayrollController/payrollLoanController.php - Lines 89, 175
- PayrollController/PyarollReimbursementController.php - Lines 80, 153
- PayrollController/PayrollAdjustmentController.php - Line 83
- PayrollController/PayrollEmployeeSalaryStructureController.php
- PayrollController/PayrollSecurityController.php
- PayrollController/EmployeePaySlipController.php
- PayrollController/PayrollSecurityTransactionController.php
- ProjectControllers/OrganizationTaskTimeLogController.php - Lines 60, 107

### 2. Controllers still using `employee_id` with `exists:employees,employee_id`
**Issue**: Still using old employee_id validation - needs to be updated to organization_person_id

- EmployeeController/EmployeeExitController.php - Lines 101, 237
- OrganizationController/OrganizationWorkShiftController.php - Line 313
- AttendenceController/AttendenceTimeLogController.php - Lines 187, 428 (Note: store method uses organization_person_id correctly, but update might have old code)
- AttendenceController/AttendenceDeviationRecordController.php - Line 75
- InternController/InternCertificateController.php - Lines 97, 187
- ProjectControllers/OrganizationProjectTaskController.php
- EmployeeController/EmployeeFamilyMemberController.php

### 3. Other Issues Found:
- EmployeeRecordController update method had validation rule in update array (FIXED)

## Recommendation:
1. For all controllers, change `employee_id` field name to `organization_person_id` in validation rules
2. Ensure validation uses `exists:employees,organization_person_id`
3. Update model fillable arrays if they still reference `employee_id`
4. Update frontend forms to send `organization_person_id` instead of `employee_id`

