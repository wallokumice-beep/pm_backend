# Person-Based Filtering System Setup

## Migration Applied: `2025_01_21_000000_ensure_person_based_filtering_join_paths.php`

This migration ensures all system filtering tables work correctly with the person-based architecture:

```
persons (person_id)
    ↓ (person_id)
organization_persons (organization_person_id)
    ↓ (organization_person_id)
    ├──→ employees (employee_id) - has organization_person_id column
    └──→ interns (intern_id) - has organization_person_id column
    
All related tables (employee_*, intern_*) now reference organization_person_id
```

## What Was Applied

### 1. Join Paths Created

The migration created the following join paths in `system_join_paths` table:

#### Core Join Paths:
- ✅ `organization_persons_to_employees` - Links organization_persons to employees table
- ✅ `organization_persons_to_interns` - Links organization_persons to interns table  
- ✅ `organization_persons_to_persons` - Links organization_persons to persons table

#### Employee Related Tables Join Paths (22 paths):
- ✅ `organization_persons_to_employee_addresses`
- ✅ `organization_persons_to_employee_contacts`
- ✅ `organization_persons_to_employee_educations`
- ✅ `organization_persons_to_employee_experiences`
- ✅ `organization_persons_to_employee_family_members`
- ✅ `organization_persons_to_employee_bank_accounts`
- ✅ `organization_persons_to_employee_documents`
- ✅ `organization_persons_to_employee_leaves`
- ✅ `organization_persons_to_employee_leave_balances`
- ✅ `organization_persons_to_employee_leave_monthly_summaries`
- ✅ `organization_persons_to_employee_employment_records`
- ✅ `organization_persons_to_employee_increments`
- ✅ `organization_persons_to_employee_medicals`
- ✅ `organization_persons_to_employee_languages`
- ✅ `organization_persons_to_employee_exits`
- ✅ `organization_persons_to_employee_work_shift_assignments`
- ✅ `organization_persons_to_employee_work_shift_rotation_assignments`
- ✅ `organization_persons_to_employee_attendance_timelogs`
- ✅ `organization_persons_to_employee_attendance_records`
- ✅ `organization_persons_to_employee_attendance_monthly_summaries`
- ✅ `organization_persons_to_employee_attendance_deviation_records`
- ✅ `organization_persons_to_employee_attendance_overtime_records`
- ✅ `organization_persons_to_employee_functional_roles`

#### Intern Related Tables Join Paths (24 paths):
- ✅ `organization_persons_to_intern_addresses`
- ✅ `organization_persons_to_intern_contacts`
- ✅ `organization_persons_to_intern_educations`
- ✅ `organization_persons_to_intern_experiences`
- ✅ `organization_persons_to_intern_family_members`
- ✅ `organization_persons_to_intern_bank_accounts`
- ✅ `organization_persons_to_intern_documents`
- ✅ `organization_persons_to_intern_leaves`
- ✅ `organization_persons_to_intern_leave_balances`
- ✅ `organization_persons_to_intern_leave_monthly_summaries`
- ✅ `organization_persons_to_intern_leave_type_monthly_summaries`
- ✅ `organization_persons_to_intern_leave_category_monthly_summaries`
- ✅ `organization_persons_to_intern_exit_records`
- ✅ `organization_persons_to_intern_attendance_timelogs`
- ✅ `organization_persons_to_intern_attendance_records`
- ✅ `organization_persons_to_intern_attendance_monthly_summaries`
- ✅ `organization_persons_to_intern_attendance_deviation_records`
- ✅ `organization_persons_to_intern_attendance_overtime_records`
- ✅ `organization_persons_to_intern_functional_roles`
- ✅ `organization_persons_to_intern_stipends`
- ✅ `organization_persons_to_intern_stipend_payments`
- ✅ `organization_persons_to_intern_certificates`
- ✅ `organization_persons_to_intern_medicals`
- ✅ `organization_persons_to_intern_languages`

### 2. Metadata Updated

The migration updated `system_filter_metadata` to use the correct `join_path_id` for:

- ✅ All fields from `employees` table → Uses `organization_persons_to_employees` join path
- ✅ All fields from `interns` table → Uses `organization_persons_to_interns` join path
- ✅ All fields from `persons` table (first_name, last_name, date_of_birth, etc.) → Uses `organization_persons_to_persons` join path
- ✅ All fields from `employee_*` tables → Uses corresponding `organization_persons_to_employee_*` join paths
- ✅ All fields from `intern_*` tables → Uses corresponding `organization_persons_to_intern_*` join paths

### 3. System Modules Verified

The migration ensures `system_modules` table has correct configuration:

- ✅ Employee module: `base_table_name = 'organization_persons'`
- ✅ Intern module: `base_table_name = 'organization_persons'`

## How It Works

### Filter Request Flow:

1. **Frontend sends filter request:**
   ```json
   {
     "filters": [
       {"field": "full_name", "operator": "contains", "value": "John"},
       {"field": "department", "operator": "equals", "value": "IT"}
     ]
   }
   ```

2. **Backend processes:**
   - Loads module from `system_modules` → Gets `base_table_name = 'organization_persons'`
   - Loads metadata from `system_filter_metadata` for each filter field
   - For `first_name` field:
     - `table_name = 'persons'`
     - `join_path_id` → Points to `organization_persons_to_persons`
     - Builds join: `LEFT JOIN persons as p ON organization_persons.person_id = p.person_id`
   - For `department` field:
     - `table_name = 'organization_departments'` (or related)
     - `join_path_id` → Uses appropriate join path
     - Builds join chain as needed

3. **SQL Generated:**
   ```sql
   SELECT organization_persons.*, p.first_name, d.department_name
   FROM organization_persons
   LEFT JOIN persons as p ON organization_persons.person_id = p.person_id
   LEFT JOIN employees as e ON organization_persons.organization_person_id = e.organization_person_id
   LEFT JOIN organization_departments as d ON e.organization_department_id = d.organization_department_id
   WHERE p.full_name LIKE '%John%'
     AND d.department_name = 'IT'
   ```

## Benefits

1. ✅ **Unified Architecture**: All filters work through `organization_person_id`
2. ✅ **Reusable Join Paths**: Same join paths can be used by multiple metadata fields
3. ✅ **Dynamic Filtering**: No hardcoded filter logic - everything is database-driven
4. ✅ **Consistent**: Both employees and interns use the same base table structure
5. ✅ **Maintainable**: Easy to add new filter fields by just adding metadata records

## Verification

To verify the setup, you can:

1. **Check join paths exist:**
   ```sql
   SELECT path_name, start_table, end_table, is_active 
   FROM system_join_paths 
   WHERE path_name LIKE 'organization_persons_to_%' 
   ORDER BY path_name;
   ```

2. **Check metadata has join_path_id:**
   ```sql
   SELECT field_key, table_name, join_path_id 
   FROM system_filter_metadata 
   WHERE module_id IN (
     SELECT module_id FROM system_modules WHERE module_name IN ('employee', 'intern')
   )
   AND join_path_id IS NOT NULL
   ORDER BY table_name;
   ```

3. **Check modules base_table_name:**
   ```sql
   SELECT module_name, base_table_name 
   FROM system_modules 
   WHERE module_name IN ('employee', 'intern');
   ```

## Next Steps

The system is now fully configured to work with the person-based architecture. All filtering should work correctly through `organization_person_id` relationships.

If you need to add new filterable fields:
1. Add a join path in `system_join_paths` if needed
2. Add metadata in `system_filter_metadata` with correct `join_path_id`
3. The filtering system will automatically handle the rest!

