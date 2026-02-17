# PM (Project Management) Module – Schema & ER Diagram

This document describes the **database schema**, **entity relationships**, and how the **backend (Laravel)** and **frontend (React)** work together for the PM project in HR ERP.

---

## 1. Overview

- **Backend**: Laravel PHP (`PM_Backend/hr_erp_apis`), using Eloquent models under `App\Models\ProjectModels`.
- **Frontend**: React app that calls REST APIs under the prefix `/api/project-management/`, with auth middleware `auth:applicationusers`.
- **Scope**: Clients, Projects, Teams, Tasks, Milestones, Templates, Time Logs, and related lookup/config entities.

---

## 2. Detailed Database Schema (Tables & Columns)

Tables are derived from Laravel model `$table` and `$fillable` (and `$casts` where noted). All project tables use `organization_id` and often `organization_entity_id` for multi-tenant scoping.

### 2.1 Core: Clients & Contacts

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_clients` | `organization_client_id` | Clients of the organization |
| `organization_client_contacts` | `organization_client_contact_id` | Contacts per client |

**organization_clients**

| Column | Type (inferred) | Notes |
|--------|------------------|-------|
| organization_client_id | PK | |
| organization_id | FK | Tenant |
| organization_entity_id | FK | Entity |
| client_name | string | |
| client_short_name | string | |
| client_code | string | |
| website | string | |
| client_since | date | cast |
| country_id | FK | GeneralCountry |
| state_id | FK | GeneralState |
| city_id | FK | GeneralCities |
| address | string | |
| pincode | string | |
| industry_id | FK | |
| status | string | |
| created_at, updated_at | timestamp | |

**organization_client_contacts**

| Column | Type (inferred) | Notes |
|--------|------------------|-------|
| organization_client_contact_id | PK | |
| organization_client_id | FK | → organization_clients |
| organization_id | FK | |
| organization_entity_id | FK | |
| contact_name | string | |
| designation | string | |
| stakeholder_role | string | |
| email | string | |
| phone | string | |
| alternate_phone | string | |
| is_primary_contact | boolean | cast |
| created_at, updated_at | timestamp | |

---

### 2.2 Project Classification (Types, Categories, Sub-categories)

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_project_types` | `organization_project_type_id` | Project type (e.g. Fixed, T&M) |
| `organization_project_categories` | `organization_project_category_id` | Project category |
| `organization_project_subcategories` | `organization_project_subcategory_id` | Sub-category under category |

**organization_project_types**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_type_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| project_type_name | string | |
| project_type_short_name | string | |
| description | string | |
| is_active | boolean | cast |
| created_at, updated_at | timestamp | |

**organization_project_categories**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_category_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| project_category_name | string | |
| project_category_short_name | string | |
| description | string | |
| is_active | boolean | cast |
| created_at, updated_at | timestamp | |

**organization_project_subcategories**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_subcategory_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_project_category_id | FK | → organization_project_categories |
| project_subcategory_name | string | |
| project_subcategory_short_name | string | |
| description | string | |
| is_active | boolean | cast |
| created_at, updated_at | timestamp | |

---

### 2.3 Projects

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_project_projects` | `organization_project_id` | Main project record |

**organization_project_projects**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_client_id | FK | → organization_clients |
| organization_project_category_id | FK | → organization_project_categories |
| organization_project_subcategory_id | FK | → organization_project_subcategories |
| organization_project_type_id | FK | → organization_project_types |
| project_name | string | |
| project_short_name | string | |
| project_code | string | |
| project_lead_organization_person_id | FK | → organization_persons (PM) |
| project_source | string | |
| is_billable | boolean | cast |
| billing_model | string | |
| billing_frequency | string | |
| total_project_hours | float | cast |
| priority | string | |
| project_status | string | |
| start_date | date | cast |
| expected_end_date | date | cast |
| actual_end_date | date | cast |
| estimated_hours | float | cast |
| estimated_hours_period | string | |
| actual_hours_logged | float | cast |
| description | string | |
| created_at, updated_at | timestamp | |

---

### 2.4 Project Teams & Members

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_project_teams` | `organization_project_team_id` | Team within a project |
| `organization_project_team_members` | `organization_project_team_member_id` | Member (person) in a team |

**organization_project_teams**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_team_id | PK | |
| organization_project_id | FK | → organization_project_projects |
| organization_id | FK | |
| organization_entity_id | FK | |
| project_team_name | string | |
| project_team_short_name | string | |
| description | string | |
| is_active | boolean | cast |
| created_at, updated_at | timestamp | |

**organization_project_team_members**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_team_member_id | PK | |
| organization_project_team_id | FK | → organization_project_teams |
| organization_person_id | FK | → organization_persons |
| organization_id | FK | |
| organization_project_id | FK | → organization_project_projects |
| organization_entity_id | FK | |
| organization_user_role_id | FK | |
| is_team_lead | boolean | cast |
| joining_date | date | |
| is_active | boolean | cast |
| created_at, updated_at | timestamp | |

---

### 2.5 Project Milestones

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_project_milestones` | `organization_project_milestone_id` | Milestone under a project |

**organization_project_milestones**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_milestone_id | PK | |
| organization_project_id | FK | → organization_project_projects |
| organization_id | FK | |
| organization_entity_id | FK | |
| milestone_title | string | |
| milestone_code | string | |
| description | string | |
| start_date | date | |
| due_date | date | |
| completed_date | date | |
| status | string | |
| is_billable | boolean | cast |
| is_active | boolean | cast |
| created_at, updated_at | timestamp | |

---

### 2.6 Task Classification (Task Categories, Sub-categories, Types, Templates)

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_project_task_categories` | `organization_project_task_category_id` | Task category |
| `organization_project_task_subcategories` | `organization_project_task_subcategory_id` | Task sub-category |
| `organization_project_task_types` | `organization_project_task_type_id` | Task type (e.g. Dev, QA) |
| `organization_project_task_templates` | `organization_project_task_template_id` | Reusable task template |

**organization_project_task_categories**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_task_category_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| task_category_name | string | |
| task_category_short_name | string | |
| description | string | |
| created_at, updated_at | timestamp | |

**organization_project_task_subcategories**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_task_subcategory_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_project_task_category_id | FK | → organization_project_task_categories |
| task_subcategory_name | string | |
| task_subcategory_short_name | string | |
| description | string | |
| is_active | boolean | cast |
| created_at, updated_at | timestamp | |

**organization_project_task_types**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_task_type_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| task_type_name | string | |
| task_type_short_name | string | |
| description | string | |
| is_active | boolean | |
| created_at, updated_at | timestamp | |

**organization_project_task_templates**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_task_template_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_project_task_category_id | FK | → organization_project_task_categories |
| organization_project_task_subcategory_id | FK | → organization_project_task_subcategories |
| task_title | string | |
| description | string | |
| complexity_level | string | |
| task_instructions | text | |
| applicable_organization_designation_id | FK | → organization_designations |
| estimated_minutes | integer/float | |
| is_task_time_quantity_based | boolean | cast |
| quantity_unit | string | |
| is_active | boolean | cast |
| created_at, updated_at | timestamp | |

---

### 2.7 Project Tasks & Schedules

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_project_tasks` | `organization_project_task_id` | Task under a project |
| `organization_project_task_schedules` | `organization_project_task_schedule_id` | Scheduled instance of a task (date/person) |

**organization_project_tasks**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_task_id | PK | |
| organization_project_id | FK | → organization_project_projects |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_project_task_template_id | FK | → organization_project_task_templates (nullable) |
| organization_project_task_category_id | FK | → organization_project_task_categories |
| organization_project_task_subcategory_id | FK | → organization_project_task_subcategories |
| organization_project_team_id | FK | → organization_project_teams (nullable) |
| parent_task_id | FK | → organization_project_tasks (self) |
| generated_from_recurrence_id | FK | → organization_project_task_recurrences (nullable) |
| task_title | string | |
| task_short_name | string | |
| task_level | string | |
| description | string | |
| task_remarks | string | |
| complexity_level | string | |
| priority | string | |
| assigned_employee_id | FK | → organization_persons |
| assignment_type | string | |
| assigned_date, assigned_time | date, time | |
| scheduled_date, scheduled_time | date, time | |
| started_date, started_time | date, time | |
| ended_date, ended_time | date, time | |
| approved_date, approved_time | date, time | |
| status | string | |
| status_remarks | string | |
| quantity | numeric | |
| estimated_minutes | float | cast |
| total_estimated_minutes | float | cast |
| actual_minutes_taken | numeric | |
| is_backlog | boolean | cast |
| task_order | integer | |
| organization_project_task_type_id | FK | → organization_project_task_types |
| organization_project_milestone_id | FK | → organization_project_milestones (nullable) |
| created_at, updated_at | timestamp | |

**organization_project_task_schedules**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_task_schedule_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_project_task_id | FK | → organization_project_tasks |
| scheduled_date | date | cast |
| scheduled_time | time | cast |
| organization_person_id | FK | → organization_persons |
| allocated_minutes | integer | cast |
| is_reassigned | boolean | cast |
| task_status | string | |
| status_remarks | string | |
| created_at, updated_at | timestamp | |

---

### 2.8 Task Recurrence

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_project_task_recurrences` | `organization_project_task_recurrence_id` | Recurrence rule for a task |

**organization_project_task_recurrences**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_task_recurrence_id | PK | |
| organization_project_task_id | FK | → organization_project_tasks |
| organization_id | FK | |
| recurrence_pattern | string | |
| recurrence_days | string | |
| recurrence_interval | integer | |
| start_date | date | |
| end_date | date | |
| is_active | boolean | |
| created_at, updated_at | timestamp | |

---

### 2.9 Time Logs (Task-level & Schedule-level)

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_project_task_time_logs` | `organization_project_task_time_log_id` | Time log directly on a task |
| `organization_project_task_schedule_time_logs` | `organization_project_task_schedule_time_log_id` | Time log on a task schedule |

**organization_project_task_time_logs**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_task_time_log_id | PK | |
| organization_project_task_id | FK | → organization_project_tasks |
| employee_id | FK | → employees (backend may map from organization_person_id) |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_project_task_type_id | FK | → organization_project_task_types |
| log_date | date | cast |
| start_time | time | |
| end_time | time | |
| total_minutes | integer | |
| remarks | string | |
| created_at, updated_at | timestamp | |

**organization_project_task_schedule_time_logs**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_task_schedule_time_log_id | PK | |
| organization_project_task_schedule_id | FK | → organization_project_task_schedules |
| organization_person_id | FK | → organization_persons |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_project_task_type_id | FK | → organization_project_task_types |
| log_date | date | cast |
| start_time | time | |
| end_time | time | |
| total_minutes | integer | |
| remarks | string | |
| created_at, updated_at | timestamp | |

---

### 2.10 Project Templates (for creating projects from template)

| Table | Primary Key | Description |
|-------|-------------|-------------|
| `organization_project_templates` | `organization_project_template_id` | Project template |
| `organization_project_template_milestones` | `organization_project_template_milestone_id` | Milestone template |
| `organization_project_template_tasks` | `organization_project_template_task_id` | Link template → milestone → task template |

**organization_project_templates**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_template_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| template_name | string | |
| template_description | string | |
| organization_project_category_id | FK | → organization_project_categories |
| organization_project_subcategory_id | FK | → organization_project_subcategories |
| created_by | FK | |
| created_at, updated_at | timestamp | |

**organization_project_template_milestones**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_template_milestone_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_project_template_id | FK | → organization_project_templates |
| milestone_title | string | |
| milestone_description | string | |
| milestone_order | integer | |
| expected_completion_days | integer | |
| is_active | boolean | cast |
| created_at, updated_at | timestamp | |

**organization_project_template_tasks**

| Column | Type | Notes |
|--------|------|-------|
| organization_project_template_task_id | PK | |
| organization_id | FK | |
| organization_entity_id | FK | |
| organization_project_template_id | FK | → organization_project_templates |
| organization_project_template_milestone_id | FK | → organization_project_template_milestones |
| organization_project_task_template_id | FK | → organization_project_task_templates |
| task_order | integer | |
| remarks | string | |
| created_at, updated_at | timestamp | |

---

## 3. Entity Relationship Diagram (Mermaid)

```mermaid
erDiagram
    organization_clients ||--o{ organization_client_contacts : "has contacts"
    organization_clients ||--o{ organization_project_projects : "has projects"

    organization_project_types ||--o{ organization_project_projects : "type"
    organization_project_categories ||--o{ organization_project_projects : "category"
    organization_project_categories ||--o{ organization_project_subcategories : "has subcategories"
    organization_project_subcategories ||--o{ organization_project_projects : "subcategory"

    organization_project_projects ||--o{ organization_project_teams : "has teams"
    organization_project_projects ||--o{ organization_project_milestones : "has milestones"
    organization_project_projects ||--o{ organization_project_tasks : "has tasks"

    organization_project_teams ||--o{ organization_project_team_members : "has members"
    organization_project_tasks }o--|| organization_project_teams : "optional team"
    organization_project_tasks }o--o| organization_project_tasks : "parent_task"
    organization_project_tasks }o--o| organization_project_milestones : "optional milestone"
    organization_project_tasks }o--o| organization_project_task_templates : "from template"
    organization_project_tasks }o--o| organization_project_task_categories : "category"
    organization_project_tasks }o--o| organization_project_task_subcategories : "subcategory"
    organization_project_tasks }o--o| organization_project_task_types : "task type"

    organization_project_task_categories ||--o{ organization_project_task_subcategories : "has subcategories"
    organization_project_task_categories ||--o{ organization_project_task_templates : "category"
    organization_project_task_subcategories ||--o{ organization_project_task_templates : "subcategory"

    organization_project_tasks ||--o{ organization_project_task_schedules : "has schedules"
    organization_project_tasks ||--o{ organization_project_task_time_logs : "has time logs"
    organization_project_tasks ||--o{ organization_project_task_recurrences : "recurrence"

    organization_project_task_schedules ||--o{ organization_project_task_schedule_time_logs : "has time logs"

    organization_project_templates ||--o{ organization_project_template_milestones : "has milestone templates"
    organization_project_templates ||--o{ organization_project_template_tasks : "has template tasks"
    organization_project_template_milestones ||--o{ organization_project_template_tasks : "milestone"
    organization_project_task_templates ||--o{ organization_project_template_tasks : "task template"

    organization_clients {
        int organization_client_id PK
        int organization_id
        string client_name
        string client_code
        date client_since
        int organization_client_id FK
    }

    organization_project_projects {
        int organization_project_id PK
        int organization_client_id FK
        int organization_project_type_id FK
        int organization_project_category_id FK
        int organization_project_subcategory_id FK
        int project_lead_organization_person_id FK
        string project_name
        string project_status
        date start_date
        date expected_end_date
        float estimated_hours
    }

    organization_project_tasks {
        int organization_project_task_id PK
        int organization_project_id FK
        int parent_task_id FK
        int organization_project_milestone_id FK
        int assigned_employee_id FK
        string task_title
        string status
        float estimated_minutes
        int task_order
    }

    organization_project_task_schedules {
        int organization_project_task_schedule_id PK
        int organization_project_task_id FK
        int organization_person_id FK
        date scheduled_date
        int allocated_minutes
    }

    organization_project_task_time_logs {
        int organization_project_task_time_log_id PK
        int organization_project_task_id FK
        int employee_id FK
        date log_date
        int total_minutes
    }

    organization_project_team_members {
        int organization_project_team_member_id PK
        int organization_project_team_id FK
        int organization_person_id FK
        int organization_project_id FK
    }
```

**Standalone diagram files (same content):**
- **`PM_ER_DIAGRAM.mmd`** – Open in [Mermaid Live Editor](https://mermaid.live) or VS Code (Mermaid extension) to view or export as PNG/SVG.
- **`PM_ER_DIAGRAM.html`** – Open in a browser to see the diagram rendered (uses Mermaid.js from CDN).

**ERP-level diagram (HR ERP system + PM ER):**
- **`ERP_DIAGRAM.html`** – Open in a browser to see (1) HR ERP module overview and (2) PM Entity Relationship diagram in one page.
- **`ERP_DIAGRAM.mmd`** – Mermaid source for the ERP module flowchart only.

---

## 4. How the Backend Works (Laravel)

### 4.1 Route Prefix & Auth

- All PM APIs are under: **`/api/project-management/`**
- Middleware: **`auth:applicationusers`** (guards application users; frontend must send valid auth token).

### 4.2 API Resources (REST)

| Resource | Controller | Model (main) | Typical usage |
|----------|------------|--------------|----------------|
| clients | OrganizationClientController | OrganizationClient | CRUD clients, view detail |
| client-contacts | OrganizationClientContactController | OrganizationClientContact | CRUD contacts per client |
| project-types | OrganizationProjectTypeController | OrganizationProjectType | CRUD project types |
| project-categories | OrganizationProjectCategoryController | OrganizationProjectCategory | CRUD categories |
| project-sub-categories | OrganizationProjectSubCategoriesController | OrganizationProjectSubCategory | CRUD sub-categories |
| project-templates | OrganizationProjectTemplatesController | OrganizationProjectTemplates | CRUD project templates |
| project-template-milestone | OrganizationProjectMilestoneTemplatesController | OrganizationProjectMilestoneTemplate | CRUD milestone templates |
| project-template-tasks | OrganizationProjectTemplatesTasksController | OrganizationProjectTemplateTasks | CRUD template tasks |
| projects | OrganizationProjectController | OrganizationProject | CRUD projects, index with filters (search, org, mode, pagination) |
| project-teams | OrganizationProjectTeamController | OrganizationProjectTeam | CRUD teams |
| project-team-members | OrganizationProjectTeamMemberController | OrganizationProjectTeamMember | CRUD team members |
| project-milestone | OrganizationProjectMilestoneController | OrganizationProjectMilestone | CRUD milestones |
| project-tasks | OrganizationProjectTaskController | OrganizationProjectTask | CRUD tasks + custom: updateTimeLog, getTasksByEmployee*, swapOrder, store-v1, update-v1 |
| project-task-schedule | OrganizationProjectTaskScheduleController | OrganizationProjectTaskSchedule | CRUD task schedules |
| project-task-recurrence | OrganizationProjectTaskRecurrenceController | OrganizationProjectTaskRecurrence | CRUD recurrences |
| project-task-template | OrganizationProjectTaskTemplateController | OrganizationProjectTaskTemplate | CRUD task templates |
| project-task-category | OrganizationProjectTaskCategoryController | OrganizationProjectTaskCategory | CRUD task categories |
| project-task-sub-category | OrganizationProjectTaskSubCategoryController | OrganizationProjectTaskSubCategory | CRUD task sub-categories |
| project-task-type | OrganizationProjectTaskTypeController | OrganizationProjectTaskType | CRUD task types |
| project-task-timelog | OrganizationTaskTimeLogController | OrganizationTaskTimeLog | CRUD task-level time logs |
| project-task-schedule-timelog | OrganizationTaskScheduleTimeLogController | OrganizationTaskScheduleTimeLog | CRUD schedule-level time logs |

### 4.3 Controller → Model Flow (example: Projects)

1. **index**: `OrganizationProject::with(['client','category','subCategory','type','projectManager','milestone'])` + optional `organization_id`, `search`, `per_page`, `page`, `mode`.
2. **mode** can change response shape (e.g. mode 1/3 = flat custom map; mode 2 = project + task/time aggregates).
3. **store/update**: Request validation then `OrganizationProject::create()` or `->update()` on fillable attributes.
4. **show/destroy**: Load by primary key, return or delete.

So: **Route → Controller → Eloquent Model(s) → DB**; relationships are used for eager loading and nested responses.

---

## 5. How the Frontend Works (React) with Backend

### 5.1 Base URL & Auth

- Frontend uses **MAIN_URL** (e.g. `LOCAL_URL` or `LIVE_URL`) from `Urls.js` (e.g. `http://127.0.0.1:8000` or `https://testing.api.erp.nsplprojects.com`).
- API calls are typically: **`{MAIN_URL}/api/project-management/{resource}`**.
- Auth: requests must include the token for `auth:applicationusers` (e.g. Bearer token in headers).

### 5.2 Typical Flow

1. **List/Grid**: GET `.../api/project-management/projects?organization_id=...&search=...&per_page=10&page=1` (or `per_page=all`).
2. **Detail**: GET `.../api/project-management/projects/{id}` or GET `.../api/project-management/clients/view/{id}`.
3. **Create**: POST `.../api/project-management/projects` with JSON body (matches model fillable).
4. **Update**: PUT/PATCH `.../api/project-management/projects/{id}`.
5. **Delete**: DELETE `.../api/project-management/projects/{id}`.

Same pattern applies to clients, tasks, teams, milestones, time logs, etc. Custom actions (e.g. task time log update, employee tasks) use the extra routes defined in `api.php` (e.g. `POST project-tasks/update-task`, `GET project-tasks/employee-tasks`).

### 5.3 Data Flow Summary

```
Frontend (React)                    Backend (Laravel)
─────────────────                   ─────────────────
Urls.js (MAIN_URL)     ──HTTP──>    routes/api.php (prefix: project-management)
Axios/fetch + Auth                   middleware: auth:applicationusers
                                     ↓
API /projects, /tasks, etc.          ProjectControllers (e.g. OrganizationProjectController)
                                     ↓
                                     Eloquent Models (ProjectModels/*)
                                     ↓
                                     MySQL/DB (organization_* tables)
```

---

## 6. External / Shared Entities (referenced by PM)

PM models reference these (not defined in ProjectModels; live in other modules):

- **organization_persons** (PersonModel\OrganizationPerson) – project lead, assigned employee, team members, schedule assignee.
- **employees** (EmployeesModel\Employees) – time log `employee_id` (often mapped from organization_person_id in app logic).
- **organization_entities** (OrganizationModel\OrganizationEntities).
- **organization** (OrganizationModel\Organization).
- **organization_designations** (OrganizationDesignation) – task template applicability.
- **GeneralCountry, GeneralState, GeneralCities** – client address.

These are not drawn in the PM-only ER diagram above but are part of the full HR ERP schema.

---

## 7. Quick Reference: Models ↔ Tables

| Laravel Model | Table |
|---------------|--------|
| OrganizationClient | organization_clients |
| OrganizationClientContact | organization_client_contacts |
| OrganizationProjectType | organization_project_types |
| OrganizationProjectCategory | organization_project_categories |
| OrganizationProjectSubCategory | organization_project_subcategories |
| OrganizationProject | organization_project_projects |
| OrganizationProjectTeam | organization_project_teams |
| OrganizationProjectTeamMember | organization_project_team_members |
| OrganizationProjectMilestone | organization_project_milestones |
| OrganizationProjectTask | organization_project_tasks |
| OrganizationProjectTaskSchedule | organization_project_task_schedules |
| OrganizationProjectTaskCategory | organization_project_task_categories |
| OrganizationProjectTaskSubCategory | organization_project_task_subcategories |
| OrganizationProjectTaskType | organization_project_task_types |
| OrganizationProjectTaskTemplate | organization_project_task_templates |
| OrganizationProjectTaskRecurrence | organization_project_task_recurrences |
| OrganizationTaskTimeLog | organization_project_task_time_logs |
| OrganizationTaskScheduleTimeLog | organization_project_task_schedule_time_logs |
| OrganizationProjectTemplates | organization_project_templates |
| OrganizationProjectMilestoneTemplate | organization_project_template_milestones |
| OrganizationProjectTemplateTasks | organization_project_template_tasks |

This document and the Mermaid diagram can be used for onboarding, DB design review, or generating SQL/migrations for the PM module.
