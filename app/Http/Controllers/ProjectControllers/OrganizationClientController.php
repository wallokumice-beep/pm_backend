<?php

namespace App\Http\Controllers\ProjectControllers;

use App\Http\Controllers\Controller;
use App\Models\ProjectModels\OrganizationClient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrganizationClientController extends Controller
{
    public function index(Request $request)
    {
        try {
            $perPage = $request->get('per_page', 10);
            $page = $request->get('page', 1);
            $search = $request->get('search');
            $mode = $request->get('mode');
            $organizationId = $request->get('organization_id');

            // Base Query
            $query = OrganizationClient::with(['contacts', 'projects', 'country', 'state', 'city']);

            // Filter by org
            if (!empty($organizationId)) {
                $query->where('organization_id', $organizationId);
            }

            // Search filter
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('client_name', 'like', '%' . $search . '%')
                        ->orWhere('client_short_name', 'like', '%' . $search . '%')
                        ->orWhere('client_code', 'like', '%' . $search . '%');
                });
            }

            // If get all clients
            if ($perPage == 'all') {
                $clients = $query->get();

                // MODE = 1 → MAP CUSTOM DATA
                if ($mode == 1 || $mode == 3) {
                    $clients = $clients->map(function ($client) use ($mode) {
                        $dd = [
                            'client_name' => $client->client_name ?? "-",
                            'client_short_name' => $client->client_short_name ?? "-",
                            'client_since' => $client->client_since
                                ? $client->client_since->format('d-m-Y')
                                : "-",
                            'country' => $client->country->country_name ?? "-",
                            'state' => $client->state->state_name ?? "-",
                            'city' => $client->city->city_name ?? "-",
                            'client_code' => $client->client_code ?? "-",
                            'website' => $client->website ?? "-",
                        ];

                        if ($mode == 3) {
                            $dd["organization_client_id"] = $client->organization_client_id;
                        }

                        return $dd;
                    });
                }

            } else {
                // Pagination
                $clients = $query->paginate((int) $perPage, ['*'], 'page', (int) $page);
            }

            return response()->json([
                'message' => 'Clients fetched successfully',
                'data' => $clients,
            ]);

        } catch (\Exception $e) {
            \Log::error('Error fetching clients: ' . $e->getMessage());

            return response()->json([
                'message' => 'Failed to fetch clients',
                'error' => $e->getMessage(),
            ], 500);
        }
    }




public function viewDetail($id)
{
    try {
        $client = OrganizationClient::with([
            'country',
            'state',
            'city',
            'contacts',
            'projects' => function ($query) {
                $query->with([
                    'projectManager.Person:person_id,first_name,middle_name,last_name,profile_image_url',
                    'projectManager.employee:employee_id,employee_code,organization_designation_id',
                    'projectManager.designation',
                    'category',
                    'subCategory',
                    'type',
                    'tasks' => function ($taskQuery) {
                        $taskQuery->with([
                            'assignedOrganizationPerson.Person:person_id,first_name,middle_name,last_name,profile_image_url',
                            'assignedOrganizationPerson.employee:employee_id,employee_code,organization_designation_id',
                            'assignedOrganizationPerson.employee.designation',
                            // load timeLogs; we'll compute durations safely
                            'timeLogs' => function ($timeQuery) {
                                $timeQuery->with('organizationPerson.Person:person_id,first_name,last_name', 'organizationPerson.employee:employee_id,employee_code');
                            }
                        ])
                        ->select([
                            'organization_project_task_id',
                            'organization_project_id',
                            'task_title',
                            'assigned_employee_id',
                            'status',
                            'priority',
                            'estimated_minutes',
                            'actual_minutes_taken',
                            'started_date',
                            'ended_date',
                            'created_at'
                        ]);
                    }
                ]);
            }
        ])->findOrFail($id);

        // Helper: compute safe duration for a single timeLog model
        $computeLogMinutes = function ($log) {
            // Attempt to compute from start_time & end_time if present
            try {
                if (!empty($log->start_time) && !empty($log->end_time)) {
                    // Expecting times as 'HH:MM:SS' or datetime strings — attempt strtotime
                    $start = strtotime($log->start_time);
                    $end = strtotime($log->end_time);

                    if ($start !== false && $end !== false) {
                        $mins = ($end - $start) / 60;
                        // clamp to 0 min minimum
                        return $mins > 0 ? (float)$mins : 0.0;
                    }
                }
            } catch (\Throwable $e) {
                // ignore and fallback to stored field
            }

            // Fallback: use total_minutes field if present and numeric
            if (isset($log->total_minutes) && is_numeric($log->total_minutes)) {
                return max(0.0, (float)$log->total_minutes);
            }

            return 0.0;
        };

        // For month filtering (this can be changed if you want another month)
        $currentMonth = now()->format('Y-m');

        // Build response
        $response = [
            'success' => true,
            'data' => [
                'client' => [
                    'id' => $client->organization_client_id,
                    'name' => $client->client_name,
                    'short_name' => $client->client_short_name,
                    'code' => $client->client_code,
                    'website' => $client->website,
                    'client_since' => $client->client_since?->format('Y-m-d'),
                    'status' => $client->status,
                    'location' => [
                        'address' => $client->address,
                        'pincode' => $client->pincode,
                        'city' => $client->city?->city_name,
                        'state' => $client->state?->state_name,
                        'country' => $client->country?->country_name,
                    ],
                    'contacts' => $client->contacts->map(fn($contact) => [
                        'id' => $contact->organization_client_contact_id,
                        'name' => $contact->contact_name,
                        'email' => $contact->email,
                        'phone' => $contact->phone,
                        'designation' => $contact->designation,
                    ]),
                ],
            ],
        ];

        // We'll compute client-level totals from project tasks/logs
        $clientTotalEstimatedMinutes = 0.0;
        $clientTotalActualMinutes = 0.0;

        $response['data']['projects'] = $client->projects->map(function ($project) use (
            $computeLogMinutes,
            $currentMonth,
            &$clientTotalEstimatedMinutes,
            &$clientTotalActualMinutes
        ) {
            $tasks = $project->tasks ?? collect();

            // We'll aggregate per-employee
            $groupedByEmployee = $tasks->groupBy('assigned_employee_id');

            $teamMembers = $groupedByEmployee->map(function ($employeeTasks, $employeeId) use (
                $computeLogMinutes,
                $currentMonth
            ) {
                if (!$employeeId) return null;

                $orgPerson = $employeeTasks->first()->assignedOrganizationPerson;
                if (!$orgPerson) return null;
                
                $person = $orgPerson->Person;
                $employee = $orgPerson->employee;
                if (!$person) return null;

                // Total estimated for this employee (all tasks)
                $totalEstimated = (float) $employeeTasks->sum(function ($t) {
                    return is_numeric($t->estimated_minutes) ? (float)$t->estimated_minutes : 0.0;
                });

                // Compute total actual minutes from timeLogs, using safe computation per log
                $totalActual = 0.0;
                foreach ($employeeTasks as $task) {
                    // If the task has timeLogs relation loaded
                    if ($task->relationLoaded('timeLogs') && $task->timeLogs) {
                        foreach ($task->timeLogs as $log) {
                            $totalActual += $computeLogMinutes($log);
                        }
                    } else {
                        // If timeLogs not loaded, try to use task->actual_minutes_taken if present
                        if (isset($task->actual_minutes_taken) && is_numeric($task->actual_minutes_taken)) {
                            $totalActual += max(0.0, (float)$task->actual_minutes_taken);
                        }
                    }
                }
                // clamp to zero if negative due to odd data
                $totalActual = max(0.0, $totalActual);

                // TASKS assigned this month: Prefer started_date -> fallback created_at
                $tasksThisMonth = $employeeTasks->filter(function ($task) use ($currentMonth) {
                    // Use started_date if present else created_at
                    $date = null;
                    if (!empty($task->started_date)) {
                        $date = $task->started_date;
                    } elseif (!empty($task->created_at)) {
                        $date = $task->created_at;
                    }

                    // If date is a Carbon/date instance use format, else try string
                    if ($date) {
                        try {
                            // ensure it's a Carbon or string convertible to Carbon
                            $d = \Carbon\Carbon::parse($date);
                            return $d->format('Y-m') === $currentMonth;
                        } catch (\Throwable $e) {
                            return false;
                        }
                    }
                    return false;
                });

                $completedThisMonth = $tasksThisMonth->where('status', 'completed');

                // Efficiency: actual / estimated * 100 (null if estimated == 0)
               // Efficiency: estimated / actual * 100
$efficiency = null;
if ($totalEstimated > 0 && $totalActual > 0) {
    $efficiency = round(($totalEstimated / $totalActual) * 100, 2);
}


                return [
                    'employee_id' => $employee ? $employee->employee_id : null,
                    'organization_person_id' => $orgPerson->organization_person_id,
                    'name' => trim(($person->first_name ?? '') . ' ' . ($person->last_name ?? '')),
                    'employee_code' => $employee ? $employee->employee_code : null,
                    'profile_image' => $person->profile_image_url,
                    'designation' => $employee && $employee->designation ? $employee->designation->designation_name : null,
                    'tasks_assigned' => $tasksThisMonth->count(),
                    'tasks_completed' => $completedThisMonth->count(),
                    'total_estimated_minutes' => round($totalEstimated, 2),
                    'total_actual_minutes' => round($totalActual, 2),
                    'efficiency_percentage' => $efficiency,
                ];
            })->filter()->values();

            // Project-level totals computed from tasks/timeLogs
            $projectEstimated = (float) $tasks->sum(function ($t) {
                return is_numeric($t->estimated_minutes) ? (float)$t->estimated_minutes : 0.0;
            });

            $projectActual = 0.0;
            foreach ($tasks as $task) {
                if ($task->relationLoaded('timeLogs') && $task->timeLogs) {
                    foreach ($task->timeLogs as $log) {
                        $projectActual += $computeLogMinutes($log);
                    }
                } else {
                    if (isset($task->actual_minutes_taken) && is_numeric($task->actual_minutes_taken)) {
                        $projectActual += max(0.0, (float)$task->actual_minutes_taken);
                    }
                }
            }
            $projectActual = max(0.0, $projectActual);

            // Add to client totals (for overall client->statistics)
            $clientTotalEstimatedMinutes += $projectEstimated;
            $clientTotalActualMinutes += $projectActual;

            return [
                'project_id' => $project->organization_project_id,
                'project_name' => $project->project_name,
                'project_code' => $project->project_code,
                'project_lead' => $project->projectManager && $project->projectManager->Person && $project->projectManager->employee ? [
                    'name' => trim($project->projectManager->Person->first_name . ' ' . $project->projectManager->Person->last_name),
                    'code' => $project->projectManager->employee->employee_code,
                    'designation' => $project->projectManager->employee->designation->designation_name ?? null
                ] : null,
                'category' => $project->category?->category_name,
                'sub_category' => $project->subCategory?->subcategory_name,
                'type' => $project->type?->type_name,
                'status' => $project->project_status,
                'priority' => $project->priority,
                // 'hours' => [
                //     // Keep original fields but also include safe totals computed
                //     'estimated' => $projectEstimated,
                //     'actual_logged' => $projectActual,
                // ],
                'hours' => [
    'estimated' => round($projectEstimated / 60, 2),
    'actual_logged' => round($projectActual / 60, 2),
],

                'dates' => [
                    'start_date' => optional($project->start_date)->format('Y-m-d'),
                    'expected_end_date' => optional($project->expected_end_date)->format('Y-m-d'),
                    'actual_end_date' => optional($project->actual_end_date)->format('Y-m-d'),
                ],
                'team_members' => $teamMembers,
            ];
        });

        // Insert client-level statistics computed from logs
        $response['data']['client']['statistics'] = [
            'total_projects' => $client->projects->count(),
            'active_projects' => $client->projects->where('project_status', 'active')->count(),
            'completed_projects' => $client->projects->where('project_status', 'completed')->count(),
            // convert minutes -> hours (rounded to 2 decimals) if you want hours
            'total_hours_logged' => round($clientTotalActualMinutes / 60, 2),
            'total_estimated_hours' => round($clientTotalEstimatedMinutes / 60, 2),
        ];

        $response['meta'] = [
            'timestamp' => now()->toIso8601String()
        ];

        return response()->json($response);

    } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
        return response()->json([
            'success' => false,
            'message' => 'Client not found',
        ], 404);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'An error occurred while fetching client details',
            'error' => config('app.debug') ? $e->getMessage() : null,
        ], 500);
    }
}


    /**
     * Calculate efficiency percentage
     */
    private function calculateEfficiency(?float $estimated, ?float $actual): ?float
    {
        if (!$estimated || !$actual || $estimated == 0) {
            return null;
        }

        return round(($estimated / $actual) * 100, 2);
    }



    public function store(Request $request)
    {
        try {
            $data = $request->validate([
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'client_name' => [
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('organization_clients')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'client_short_name' => 'nullable|string|max:20',
                'client_code' => 'nullable|string|max:50',
                'website' => 'nullable|string',
                'client_since' => 'nullable|date',
                'country_id' => 'nullable|integer|exists:general_countries,general_country_id',
                'state_id' => 'nullable|integer|exists:general_states,general_state_id',
                'city_id' => 'nullable|integer|exists:general_cities,general_city_id',
                'address' => 'nullable|string',
                'pincode' => 'nullable|string|max:10',
                'industry_id' => 'nullable|integer|exists:general_industries,general_industry_id',
                'status' => 'nullable|string|in:"Active","Inactive"',
            ]);

            $client = OrganizationClient::create($data);
            return response()->json(['message' => 'Created successfully', 'data' => $client], 201);

        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('Error creating client: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to create client'], 500);
        }

    }

    public function show($id)
    {
        try {
            $client = OrganizationClient::with(['contacts', 'projects'])->find($id);
            if (!$client)
                return response()->json(['message' => 'Not found'], 404);
            return response()->json([
                'message' => 'Client fetched successfully',
                'data' => $client
            ]);
        } catch (\Exception $e) {
            //  return $e;
            return response()->json(['message' => 'Failed to fetch client'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $client = OrganizationClient::find($id);
            if (!$client)
                return response()->json(['message' => 'Not found'], 404);

            $data = $request->validate([
                'organization_id' => 'sometimes|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'sometimes|nullable|integer|exists:organization_entities,organization_entity_id',
                'client_name' => [
                    'sometimes',
                    'string',
                    'max:150',
                    Rule::unique('organization_clients', 'client_name')
                        ->where(function ($query) use ($request, $client) {
                            // Use organization_id from request or fallback to existing
                            $orgId = $request->organization_id ?? $client->organization_id;
                            return $query->where('organization_id', $orgId);
                        })
                        ->ignore($client->organization_client_id, 'organization_client_id'),
                ],
                'client_short_name' => 'sometimes|nullable|string|max:20',
                'client_code' => 'sometimes|nullable|string|max:50',
                'website' => 'sometimes|nullable|string',
                'client_since' => 'sometimes|nullable|date',
                'country_id' => 'sometimes|nullable|integer|exists:general_countries,general_country_id',
                'state_id' => 'sometimes|nullable|integer|exists:general_states,general_state_id',
                'city_id' => 'sometimes|nullable|integer|exists:general_cities,general_city_id',
                'address' => 'sometimes|nullable|string',
                'pincode' => 'sometimes|nullable|string|max:10',
                'industry_id' => 'sometimes|nullable|integer|exists:general_industries,general_industry_id',
                'status' => 'sometimes|nullable|string|in:"Active","Inactive"',
            ]);

            $client->update($data);

            return response()->json([
                'message' => 'Client updated successfully',
                'data' => $client
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);

        } catch (\Exception $e) {
            Log::error('Error updating client: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to update client'], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $client = OrganizationClient::find($id);
            if (!$client)
                return response()->json(['message' => 'Not found'], 404);
            $client->delete();
            return response()->json(['message' => 'Client deleted successfully']);
        } catch (\Exception $e) {
            Log::error('Error deleting client: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to delete client'], 500);
        }
    }
}
