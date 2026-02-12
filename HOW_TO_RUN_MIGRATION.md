# How to Run the Database Migration

## Quick Start Guide

### Step 1: Backup Your Database (CRITICAL!)
**Before making any changes, backup your database!**

Using MySQL command line:
```bash
mysqldump -u [your_username] -p [your_database_name] > backup_$(date +%Y%m%d_%H%M%S).sql
```

Or using phpMyAdmin/MySQL Workbench - export your database.

### Step 2: Navigate to Laravel Project
```bash
cd Backend\hr_erp_apis
```

### Step 3: Check Your .env File
Make sure your `.env` file has correct database settings:
```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_username
DB_PASSWORD=your_password
```

### Step 4: Install Migration Table (if not exists)
If you see "Migration table not found", run:
```bash
php artisan migrate:install
```

### Step 5: Run the Migration
```bash
php artisan migrate
```

This will:
- Create the migrations table (if needed)
- Run all pending migrations including the one that renames columns

### Step 6: Verify Migration Ran Successfully
```bash
php artisan migrate:status
```

You should see:
```
2025_01_15_000001_update_employee_and_intern_ids_to_organization_person_id  Ran
```

### Step 7: Test Your Application
After migration:
1. Test API endpoints that use `organization_person_id`
2. Verify data is still accessible
3. Check that relationships work correctly

## What Gets Changed

The migration will rename columns in these tables:

**Employee Tables (40+ tables):**
- employee_addresses, employee_contacts, employee_educations, etc.
- All `employee_id` columns → `organization_person_id`

**Intern Tables (20+ tables):**
- intern_addresses, intern_contacts, intern_educations, etc.
- All `intern_id` columns → `organization_person_id`

**Special Columns:**
- `mentor_employee_id` → `mentor_organization_person_id` (in interns table)
- `issued_by_employee_id` → `issued_by_organization_person_id` (in intern_certificates)
- `approved_by_employee_id` → `approved_by_organization_person_id` (in overtime records)
- `trainer_employee_id` → `trainer_organization_person_id` (in EMS tables)
- `assigned_employee_id` → `assigned_organization_person_id` (in project tasks)
- `project_lead_employee_id` → `project_lead_organization_person_id` (in projects)

**NOT Changed:**
- `employee_id` primary key in `employees` table (stays as is)
- `intern_id` primary key in `interns` table (stays as is)

## Rollback (if needed)

If something goes wrong:
```bash
php artisan migrate:rollback --step=1
```

This will revert the last migration.

## Troubleshooting

### Error: "Access denied for user"
- Check database credentials in `.env`
- Ensure database user has ALTER TABLE permissions

### Error: "Table doesn't exist"
- The migration checks for table existence before renaming
- Missing tables will be skipped

### Error: "Column doesn't exist"
- Some columns might already be renamed
- The migration checks for column existence before renaming

## Important Notes

1. **Backup First!** Always backup before running migrations
2. **Test Environment:** Test in development/staging before production
3. **Downtime:** This migration may cause brief downtime depending on table sizes
4. **Data Integrity:** The migration preserves all existing data, only renames columns

