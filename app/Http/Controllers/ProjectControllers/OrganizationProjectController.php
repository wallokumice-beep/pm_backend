<?php

namespace App\Http\Controllers\ProjectControllers;

use App\Http\Controllers\Controller;
use App\Models\ProjectModels\OrganizationProjectTask;
use App\Models\ProjectModels\OrganizationTaskTimeLog;
use Illuminate\Http\Request;
use App\Models\ProjectModels\OrganizationProject;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
class OrganizationProjectController extends Controller
{

    public function formatMinutes($totalMinutes)
    {
        if ($totalMinutes === null) {
            return "—";
        }

        $minutes = floor($totalMinutes);                   // integer part
        $decimal = $totalMinutes - $minutes;               // decimal
        $seconds = round($decimal * 60);                   // convert decimal to seconds

        $hours = floor($minutes / 60);
        $remainingMinutes = $minutes % 60;

        $result = "";

        if ($hours > 0) {
            $result .= "{$hours}h ";
        }
        if ($remainingMinutes > 0) {
            $result .= "{$remainingMinutes}m ";
        }
        if ($seconds > 0) {
            $result .= "{$seconds}s";
        }

        // Trim + fallback
        return trim($result) !== "" ? trim($result) : "0s";
    }


    public function index(Request $request)
    {
        try {

            // ------------------------------------
            // ✅ Force Laravel + Carbon to use IST
            // ------------------------------------
            config(['app.timezone' => 'Asia/Kolkata']);
            date_default_timezone_set('Asia/Kolkata');
            Carbon::setLocale('en');

            $now = Carbon::now('Asia/Kolkata');

            $perPage = $request->get('per_page', 10);
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $organizationId = $request->get('organization_id');

            $mode = $request->get('mode');

            $projects = OrganizationProject::with([
                'client',
                'category',
                'subCategory',
                'type',
                'projectManager',
                'milestone'
            ])
                ->when($organizationId, fn($q) => $q->where('organization_id', $organizationId))
                ->when(
                    $search,
                    fn($q) =>
                    $q->where(function ($q) use ($search) {
                        $q->where('project_name', 'like', "%$search%")
                            ->orWhere('project_code', 'like', "%$search%")
                            ->orWhere('project_short_name', 'like', "%$search%");
                    })
                )
                ->with(['latestTask.assignedOrganizationPerson.Person', 'latestTask.assignedOrganizationPerson.employee'])
                ->withCount('tasks')
                ->orderByDesc(
                    OrganizationProjectTask::select('updated_at')
                        ->whereColumn('organization_project_id', 'organization_project_projects.organization_project_id')
                        ->latest()
                        ->take(1)
                );

            // If get all clients
            if ($perPage == 'all') {
                $projects = $projects->get();

                // MODE = 1 → MAP CUSTOM DATA
                   if ($mode == 1 || $mode == 3) {
                    $projects = $projects->map(function ($project)use ($mode) {
                      $dd = [
                            "project_name" => $project->project_name ?? "-",
                            "client" => $project->client->client_name ?? "-",
                            "type" => $project->type->project_type_name ?? "-",
                            "source" => $project->project_source ?? "-",
                            "allocated_hours" => $project->estimated_hours ?? "-",
                            "project_category" => $project->category->project_category_name ?? "-",
                            "project_sub_category" => $project->subCategory->project_subcategory_name ?? "-",
                            "short_name" => $project->project_short_name ?? "-",
                            "description" => $project->description ?? "-",
                            "is_billable" => $project->is_billable ?? "-",
                            "billing_model" => $project->billing_model ?? "-",
                            "billing_frequency" => $project->billing_frequency ?? "-",
                            "allocated_hours_period" => $project->estimated_hours_period ?? "-",
                            "project_start_date" => $project->start_date?->format('d/m/Y') ?? "-",
                            "project_expected_end_date" => $project->expected_end_date?->format('d/m/Y') ?? "-",
                            "priority" => $project->priority ?? "-",
                            "status" => $project->project_status ?? "-"
                        ];

                          if ($mode == 3) {
                            $dd["organization_project_id"] = $project->organization_project_id;
                        }

                        return $dd;

                    });
                }

            } else {
                // Pagination
                $projects = $projects->paginate((int) $perPage, ['*'], 'page', (int) $page);
            }
            if ($mode == 2) {

                $projects = $projects->map(function ($project) use ($now) {

                    // -------------------- TASKS ------------------------
                    $projectTasks = $project->tasks;
                    $allTaskIds = $projectTasks->pluck('organization_project_task_id');

                    // This month allocated
                    $this_month_allocated = $projectTasks
                        ->whereBetween('scheduled_date', [
                            $now->copy()->startOfMonth(),
                            $now->copy()->endOfMonth()
                        ])
                        ->sum('total_estimated_minutes');

                    // -------------------- LOGGED TIME ------------------------
                    $timeLogs = OrganizationTaskTimeLog::whereIn(
                        'organization_project_task_id',
                        $allTaskIds
                    )->get();

                    $this_month_logged = $timeLogs
                        ->whereBetween('log_date', [
                            $now->copy()->startOfMonth(),
                            $now->copy()->endOfMonth()
                        ])
                        ->sum('total_minutes');

                    // -------------------- LATEST LOG ------------------------
                    $latestLogUpdate = OrganizationTaskTimeLog::whereIn(
                        'organization_project_task_id',
                        $allTaskIds
                    )
                        ->with('organizationPerson.Person', 'organizationPerson.employee')
                        ->orderBy('updated_at', 'DESC')
                        ->first();

                    $person = $latestLogUpdate && $latestLogUpdate->organizationPerson ? $latestLogUpdate->organizationPerson->Person : null;
                    $employee = $latestLogUpdate && $latestLogUpdate->organizationPerson ? $latestLogUpdate->organizationPerson->employee : null;
                    $taskLogEmployee = $person && $employee
                        ? $person->first_name . ' ' .
                        $person->last_name . ' (' .
                        $employee->employee_code . ')'
                        : ($person ? $person->first_name . ' ' . $person->last_name : null);

                    $last_task_update = $latestLogUpdate
                        ? Carbon::parse($latestLogUpdate->updated_at)
                            ->setTimezone('Asia/Kolkata')
                            ->toDateTimeString()
                        : null;

                    if ($last_task_update) {
                        $formattedDate = Carbon::parse($last_task_update)->format('d-m-Y H:i:s');
                        $lastTaskUpdateText = $formattedDate . ' by "' . $taskLogEmployee . '"';
                    } else {
                        $lastTaskUpdateText = "-";
                    }

                    // ------------------------------------------------------
                    // NOW RETURN AS ARRAY (after all calculations)
                    // ------------------------------------------------------
                    return [
                        "project_name" => $project->project_name ?? "-",
                        "client" => $project->client->client_name ?? "-",
                        "type" => $project->type->project_type_name ?? "-",
                        "source" => $project->project_source ?? "-",
                        "allocated_hours" => $project->estimated_hours ?? "-",
                        "project_category" => $project->category->project_category_name ?? "-",
                        "project_sub_category" => $project->subCategory->project_subcategory_name ?? "-",
                        "short_name" => $project->project_short_name ?? "-",
                        "description" => $project->description ?? "-",
                        "is_billable" => $project->is_billable ?? "-",
                        "billing_model" => $project->billing_model ?? "-",
                        "billing_frequency" => $project->billing_frequency ?? "-",
                        "allocated_hours_period" => $project->estimated_hours_period ?? "-",
                        "project_start_date" => $project->start_date?->format('d/m/Y') ?? "-",
                        "project_expected_end_date" => $project->expected_end_date?->format('d/m/Y') ?? "-",
                        "priority" => $project->priority ?? "-",
                        "status" => $project->project_status ?? "-",

                        // Newly added fields
                        "this_month_allocated" => $this->formatMinutes($this_month_allocated),
                        "this_month_logged" => $this->formatMinutes($this_month_logged),
                        "Last_Task_Update" => $lastTaskUpdateText,
                        // "organization_project_id" => $project->organization_project_id
                    ];
                });

            }

            return response()->json([
                'message' => 'Projects fetched successfully',
                'data' => $projects
            ]);

        } catch (\Exception $e) {
            \Log::error('Error fetching Projects: ' . $e->getMessage());
            return response()->json([
                'message' => 'Failed to fetch Projects',
                'error' => $e->getMessage()
            ], 500);
        }
    }


    public function show($id)
    {
        try {
            $project = OrganizationProject::with([
                'client',
                'category',
                'subCategory',
                'type',
                'projectManager',
                'latestTask.assignedOrganizationPerson.Person',
                'latestTask.assignedOrganizationPerson.employee',
                'tasks'
            ])->find($id);
            if (!$project) {
                return response()->json(['message' => 'Not found'], 404);

            }

            return response()->json([
                'message' => 'Project fetched successfully',
                'data' => $project
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching project: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch project'], 500);
        }
    }


    public function store(Request $request)
    {
        try {
            $data = $request->validate([
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_project_category_id' => 'nullable|integer|exists:organization_project_categories,organization_project_category_id',
                'organization_project_subcategory_id' => 'nullable|integer|exists:organization_project_subcategories,organization_project_subcategory_id',
                'organization_project_type_id' => 'nullable||exists:organization_project_types,organization_project_type_id',
                'organization_client_id' => 'nullable|integer|exists:organization_clients,organization_client_id',
                'project_name' => [
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('organization_project_projects', 'project_name')
                        ->where(fn($query) => $query->where('organization_id', $request->organization_id)),
                ],
                'project_source' => 'nullable|string|max:150',
                'project_short_name' => 'nullable|string|max:20',
                'description' => 'nullable|string|max:255',
                'is_billable' => 'required|boolean',
                'billing_model' => 'sometimes|nullable|string|in:Fixed Price,Dedicated Resources,Time & Material,Usage based Pricing',
                'billing_frequency' => 'sometimes|nullable|string|in:One Time,Annually,Quarterly,Monthly,Weekly',

                'estimated_hours_period' => 'nullable|string|in:Per Project,Per Year,Per Month,Per Week',
                'estimated_hours' => 'nullable|numeric',
                'start_date' => 'nullable|date',
                'expected_end_date' => 'nullable|date',
                'priority' => 'nullable|string|in:Low,Medium,High,Critical',
                'project_status' => 'required|string|in:Planned,In Progress,On Hold,Completed,Cancelled',

            ]);

            $project = OrganizationProject::create($data);

            return response()->json([
                'message' => 'Project created successfully',
                'data' => $project
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Exception $e) {
            return $e;
            return response()->json(['message' => 'Failed to create project'], 500);
        }


    }


    public function update(Request $request, $id)
    {
        try {
            $project = OrganizationProject::find($id);
            if (!$project)
                return response()->json(['message' => 'Not found'], 404);

            $data = $request->validate([
                'organization_id' => 'nullable|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_project_category_id' => 'nullable|integer|exists:organization_project_categories,organization_project_category_id',
                'organization_project_subcategory_id' => 'nullable|integer|exists:organization_project_subcategories,organization_project_subcategory_id',
                'organization_project_type_id' => 'nullable||exists:organization_project_types,organization_project_type_id',
                'organization_client_id' => 'nullable|integer|exists:organization_clients,organization_client_id',
                'project_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_project_projects', 'project_name')
                        ->where(function ($query) use ($request, $project) {
                            $orgId = $request->organization_id ?? $project->organization_id;
                            return $query->where('organization_id', $orgId);
                        })
                        ->ignore($project->organization_project_id, 'organization_project_id'),
                ],
                'project_source' => 'nullable|string|max:150',
                'project_short_name' => 'nullable|string|max:50',
                'is_billable' => 'required|boolean',
                'billing_model' => 'sometimes|nullable|string|in:Fixed Price,Dedicated Resources,Time & Material,Usage based Pricing',
                'billing_frequency' => 'sometimes|nullable|string|in:One Time,Annually,Quarterly,Monthly,Weekly',
                'estimated_hours_period' => 'nullable|string|in:Per Project,Per Year,Per Month,Per Week',
                'estimated_hours' => 'nullable|numeric',
                'start_date' => 'nullable|date',
                'expected_end_date' => 'nullable|date',
                'priority' => 'nullable|string|in:Low,Medium,High,Critical',
                'project_status' => 'nullable|string|in:Planned,In Progress,On Hold,Completed,Cancelled',
            ]);

            $project->update($data);

            return response()->json([
                'message' => 'Project updated successfully',
                'data' => $project
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error updating project: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to update project'], 500);
        }

    }

    public function destroy($id)
    {
        try {
            $project = OrganizationProject::find($id);
            if (!$project)
                return response()->json(['message' => 'Not found'], 404);
            $project->delete();
            return response()->json(['message' => 'Project deleted successfully']);
        } catch (\Exception $e) {
            Log::error('Error deleting Project: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to delete Project'], 500);
        }
    }
}
