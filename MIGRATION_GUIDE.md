# Database Migration Guide: employee_id/intern_id to organization_person_id

## ⚠️ IMPORTANT: Before Running Migration

### 1. **BACKUP YOUR DATABASE FIRST!**
   ```bash
   # Using mysqldump (adjust credentials as needed)
   mysqldump -u [username] -p [database_name] > backup_before_migration_$(date +%Y%m%d_%H%M%S).sql
   ```

### 2. **Check Database Connection**
   Ensure your `.env` file has correct database credentials:
   ```
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=your_database_name
   DB_USERNAME=your_username
   DB_PASSWORD=your_password
   ```

## Steps to Run the Migration

### Step 1: Navigate to Project Directory
```bash
cd Backend/hr_erp_apis
```

### Step 2: Check Migration Status
```bash
php artisan migrate:status
```
This shows which migrations have already been run.

### Step 3: Run the Migration
```bash
php artisan migrate
```
This will run all pending migrations, including the one that updates employee_id/intern_id to organization_person_id.

### Step 4: Run Specific Migration (if needed)
If you want to run only this specific migration:
```bash
php artisan migrate --path=database/migrations/2025_01_15_000001_update_employee_and_intern_ids_to_organization_person_id.php
```

### Step 5: Verify the Changes
After running the migration, verify that columns were renamed:
```sql
-- Check employee tables
SHOW COLUMNS FROM employee_addresses LIKE 'organization_person_id';
SHOW COLUMNS FROM employee_contacts LIKE 'organization_person_id';

-- Check intern tables
SHOW COLUMNS FROM intern_addresses LIKE 'organization_person_id';
SHOW COLUMNS FROM intern_contacts LIKE 'organization_person_id';
```

## What the Migration Does

The migration will:
1. ✅ Rename `employee_id` to `organization_person_id` in all employee-related tables (40+ tables)
2. ✅ Rename `intern_id` to `organization_person_id` in all intern-related tables (20+ tables)
3. ✅ Rename `mentor_employee_id` to `mentor_organization_person_id` in `interns` table
4. ✅ Rename `issued_by_employee_id` to `issued_by_organization_person_id` in `intern_certificates`
5. ✅ Rename `approved_by_employee_id` to `approved_by_organization_person_id` in overtime records
6. ✅ Rename `trainer_employee_id` to `trainer_organization_person_id` in EMS tables
7. ✅ Rename `assigned_employee_id` to `assigned_organization_person_id` in project tasks
8. ✅ Rename `project_lead_employee_id` to `project_lead_organization_person_id` in projects

**Note:** The primary keys `employee_id` in `employees` table and `intern_id` in `interns` table will **NOT** be changed (as per your requirement).

## Rollback (if needed)

If you need to rollback the migration:
```bash
php artisan migrate:rollback --step=1
```

Or rollback all migrations:
```bash
php artisan migrate:rollback
```

## Troubleshooting

### Error: "Column already exists"
- This means the migration was already run. Check migration status first.

### Error: "Table doesn't exist"
- Some tables might not exist in your database. The migration checks for table existence before renaming.

### Error: "Access denied"
- Check your database user has ALTER TABLE permissions.

## After Migration

1. ✅ Test your API endpoints to ensure they work with `organization_person_id`
2. ✅ Update any frontend code that uses `employee_id` or `intern_id` in API calls
3. ✅ Update any stored procedures or views that reference these columns
4. ✅ Update any external integrations that use these column names

