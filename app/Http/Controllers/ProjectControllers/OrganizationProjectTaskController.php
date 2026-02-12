<?php

namespace App\Http\Controllers\ProjectControllers;

use App\Http\Controllers\Controller;
use App\Models\EmployeesModel\Employees;
use App\Models\ApplicationModels\ApplicationUsers;
use App\Models\OrganizationModel\OrganizationUser;
use App\Models\PersonModel\OrganizationPerson;
use App\Models\ProjectModels\OrganizationProjectTaskSchedule;
use App\Models\ProjectModels\OrganizationTaskScheduleTimeLog;
use Illuminate\Http\Request;
use App\Models\ProjectModels\OrganizationProjectTask;
use App\Models\ProjectModels\OrganizationTaskTimeLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class OrganizationProjectTaskController extends Controller
{


    

    private function convertDecimalToMinuteSeconds($value)
    {
        if ($value === null)
            return 0;

        $value = floatval($value);

        $minutes = floor($value);
        $decimal = $value - $minutes;

        // convert decimal into seconds (2 digits)
        $seconds = round($decimal * 100);

        if ($seconds >= 60) {
            $minutes += floor($seconds / 60);
            $seconds = $seconds % 60;
        }

        // return as MINUTES.SECONDS format (e.g., 15.30)
        return floatval(number_format($minutes . '.' . str_pad($seconds, 2, '0', STR_PAD_LEFT), 2, '.', ''));
    }

    public function swapOrder(Request $request)
    {
        $request->validate([
            'task1_id' => 'required|integer',
            'task1_order' => 'required|integer',
            'task2_id' => 'required|integer',
            'task2_order' => 'required|integer',
        ]);

        $task1 = OrganizationProjectTask::find($request->task1_id);
        $task2 = OrganizationProjectTask::find($request->task2_id);

        if (!$task1 || !$task2) {
            return response()->json(['error' => 'Tasks not found'], 404);
        }

        // swap order
        $task1->task_order = $request->task1_order;
        $task2->task_order = $request->task2_order;

        $task1->save();
        $task2->save();

        return response()->json(['message' => 'Order updated']);
    }

    public function getTasksByEmployeeLatestLog(Request $request)
    {
        try {


            $request->validate([
                'organization_id' => 'required|integer',
                'organization_user_id' => 'required|integer',
                'organization_person_ids' => 'nullable|array',
                'organization_person_ids.*' => 'integer|exists:organization_persons,organization_person_id',
                'date' => 'nullable|date'
            ]);

            // ======================
            // FIND ORGANIZATION PERSON BY organization_user_id
            // ======================
            $organizationPerson = OrganizationPerson::where('organization_user_id', $request->organization_user_id)
                ->where('organization_id', $request->organization_id)
                ->first();

            // If not found, try via OrganizationUser lookup
            if (!$organizationPerson) {
                $orgUser = OrganizationUser::where('organization_user_id', $request->organization_user_id)
                    ->where('organization_id', $request->organization_id)
                    ->first();

                if ($orgUser) {
                    $organizationPerson = OrganizationPerson::where('organization_user_id', $orgUser->organization_user_id)
                        ->where('organization_id', $request->organization_id)
                        ->first();
                }
            }

            // If still not found, try via ApplicationUsers
            if (!$organizationPerson) {
                $appUser = ApplicationUsers::find($request->organization_user_id);
                if ($appUser) {
                    $orgUser = OrganizationUser::where('application_user_id', $appUser->application_user_id)
                        ->where('organization_id', $request->organization_id)
                        ->first();

                    if ($orgUser) {
                        $organizationPerson = OrganizationPerson::where('organization_user_id', $orgUser->organization_user_id)
                            ->where('organization_id', $request->organization_id)
                            ->first();
                    }
                }
            }

            // If still not found → return error
            if (!$organizationPerson) {
                return response()->json([
                    'success' => false,
                    'message' => 'Person not found for this user'
                ], 404);
            }

            // Now safe to use organization_person_id
            $organizationPersonId = $organizationPerson->organization_person_id;
            
            // Build list of organization_person_ids to filter by (login user + reporting_manager_employees/interns)
            $personIds = [$organizationPersonId];
            if ($request->filled('organization_person_ids') && is_array($request->organization_person_ids)) {
                $personIds = array_merge($personIds, array_map('intval', array_filter($request->organization_person_ids)));
            }
            $personIds = array_values(array_unique($personIds));


            // $employeeId = 31;


            // =======================
            // DATE FILTER
            // =======================
            $selectedDate = $request->date ?? date('Y-m-d');

            $tasksQuery = OrganizationProjectTask::with([
                'assignedEmployee',
                'project',
                'parentTask',
                'timeLogs' => function ($q) {
                    $q->orderBy('organization_project_task_time_log_id', 'DESC');
                }
            ])
                ->whereIn('assigned_employee_id', $personIds)
                ->whereDate('scheduled_date', $selectedDate)
                ->whereHas('assignedOrganizationPerson', function ($q) use ($request) {
                    // Exclude exited employees and interns
                    $q->where(function ($personTypeQuery) use ($request) {
                        $personTypeQuery->where(function ($empQuery) use ($request) {
                            $empQuery->where('person_type_id', 1)
                                ->where(function ($eStatusQuery) use ($request) {
                                    $eStatusQuery->whereDoesntHave('employee', function ($eQuery) use ($request) {
                                        $eQuery->where('organization_id', $request->organization_id)
                                            ->whereHas('employmentsatus', function ($sQuery) {
                                                $sQuery->where('employment_status_name', 'Exited');
                                            });
                                    });
                                });
                        })
                        ->orWhere(function ($intQuery) use ($request) {
                            $intQuery->where('person_type_id', 2)
                                ->where(function ($iStatusQuery) use ($request) {
                                    $iStatusQuery->whereDoesntHave('intern', function ($iQuery) use ($request) {
                                        $iQuery->where('organization_id', $request->organization_id)
                                            ->whereHas('Status', function ($sQuery) {
                                                $sQuery->where('internship_status_name', 'Exited');
                                            });
                                    });
                                });
                        })
                        ->orWhereNotIn('person_type_id', [1, 2]);
                    });
                })
                ->orderBy('task_order', 'DESC');


            // Get current time in IST
            $nowIST = Carbon::now('Asia/Kolkata');


            $tasks = $tasksQuery->get()
                ->map(function ($task) use ($nowIST) {

                    $logs = $task->timeLogs;


                    $totalMinutesFromLogs = 0;

                    // Loop through each time log
                    foreach ($task->timeLogs as $log) {

                        // Only completed logs (has end_time)
                        if ($log->start_time && $log->end_time) {

                            $logDate = Carbon::parse($log->log_date)->format('Y-m-d');

                            $start = Carbon::parse($logDate . ' ' . $log->start_time, 'Asia/Kolkata');
                            $end = Carbon::parse($logDate . ' ' . $log->end_time, 'Asia/Kolkata');

                            // FIX: If end is next day (crossed midnight)
                            if ($end->lt($start)) {
                                $end->addDay();
                            }

                            $totalMinutesFromLogs += $start->diffInMinutes($end);
                        }
                    }

                    // Check if there's an open log (no end_time)
                    $openLog = $task->timeLogs->firstWhere('end_time', null);

                    $currentLogMinutes = 0;

                    if ($openLog && $openLog->start_time) {
                        $logDate = Carbon::parse($openLog->log_date)->format('Y-m-d');

                        $start = Carbon::parse($logDate . ' ' . $openLog->start_time, 'Asia/Kolkata');

                        // If start_time is in the future compared to now (should not happen),
                        // prevent negative minutes.
                        if ($nowIST->lt($start)) {
                            $currentLogMinutes = 0;
                        } else {
                            $currentLogMinutes = $start->diffInMinutes($nowIST);
                        }
                    }

                    // Final calculated time
                    $actualMinutesTaken = $totalMinutesFromLogs + $currentLogMinutes;

                    // Add fields
                    $calculated_actual_minutes = $actualMinutesTaken;
                    $actual_minutes_taken = $actualMinutesTaken;
                    $is_currently_running = $openLog ? true : false;
                    $time_logs_count = $task->timeLogs->count();


                    // $totalMinutes = $logs->sum('total_minutes');
                    $latestLog = $logs->first();
                    // $actualTaken = $task->actual_minutes_taken ?? $totalMinutes;
    
                    $lastUpdate = $latestLog->updated_at ?? $task->updated_at;

                    return [
                        'task_id' => $task->organization_project_task_id,
                        'task_title' => $task->task_title,
                        'status' => $task->status,
                        'project' => $task->project,

                        'parent_task' => $task->parentTask ? [
                            'parent_task_id' => $task->parentTask->organization_project_task_id,
                            'parent_title' => $task->parentTask->task_title,
                            'parent_short_name' => $task->parentTask->task_short_name,
                            'parent_status' => $task->parentTask->status,
                        ] : null,
                        'scheduled_date' => $task->scheduled_date,
                        'scheduled_time' => $task->scheduled_time,
                        'started_date' => $task->started_date,
                        'started_time' => $task->started_time,
                        'ended_date' => $task->ended_date,
                        'ended_time' => $task->ended_time,
                        'task_order' => $task->ended_time,
                        'quantity' => $task->quantity,

                        'estimated_minutes' => $this->convertDecimalToMinuteSeconds($task->estimated_minutes),
                        'total_estimated_minutes' => $this->convertDecimalToMinuteSeconds($task->total_estimated_minutes),
                        'calculated_actual_minutes' => $calculated_actual_minutes,
                        'actual_minutes_taken' => $actual_minutes_taken,
                        'is_currently_running' => $is_currently_running,
                        'time_logs_count' => $time_logs_count,

                        // 'total_time_spent' => $this->convertDecimalToMinuteSeconds($totalMinutes),
    
                        'time_logs' => $logs,
                        'latest_log_start_time' => optional($latestLog)->start_time,
                        'latest_log_end_time' => optional($latestLog)->end_time,

                        'last_update' => $lastUpdate,

                        'assigned_employee' => $task->assignedOrganizationPerson && $task->assignedOrganizationPerson->employee ? $task->assignedOrganizationPerson->employee : null,
                        'assigned_person' => $task->assignedOrganizationPerson ? $task->assignedOrganizationPerson->Person : null,
                    ];
                })
                ->values();

            return response()->json([
                'success' => true,
                'data' => $tasks
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load tasks',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getEmployeeTasks(Request $request)
    {
        try {
            // Validate required and optional parameters
            $request->validate([
                'organization_id' => 'required|integer',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'organization_person_ids' => 'nullable|array',
                'organization_person_ids.*' => 'integer|exists:organization_persons,organization_person_id',
                'person_type_id' => 'nullable|integer',
                'status' => 'nullable|string',
                'date' => 'nullable|date',
                'per_page' => 'nullable|integer|min:1',
                'page' => 'nullable|integer|min:1',
            ]);

            // Base query with timeLogs relationship
            $query = OrganizationProjectTask::with([
                'project',
                'assignedOrganizationPerson.Person',
                'assignedOrganizationPerson.employee',
                'timeLogs' => function ($q) {
                    $q->orderBy('organization_project_task_time_log_id', 'DESC');
                }
            ])
                ->where('organization_id', $request->organization_id)
                ->orderBy('task_order', 'DESC');

            // Apply optional filters - prioritize organization_person_ids (plural) over organization_person_id (singular)
            if ($request->filled('organization_person_ids') && is_array($request->organization_person_ids)) {
                $ids = array_map('intval', array_filter($request->organization_person_ids));
                if (!empty($ids)) {
                    $query->whereIn('assigned_employee_id', $ids);
                }
            } elseif ($request->filled('organization_person_id')) {
                $query->where('assigned_employee_id', $request->organization_person_id);
            }
            
            // Filter by person_type_id (Employee/Intern)
            if ($request->filled('person_type_id')) {
                $query->whereHas('assignedOrganizationPerson', function ($q) use ($request) {
                    $q->where('person_type_id', $request->person_type_id);
                });
            }
            
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('date')) {
                // Convert IST date to UTC for database comparison
                $istDate = Carbon::parse($request->date, 'Asia/Kolkata');
                $query->whereDate('scheduled_date', $istDate->toDateString());
            }



            // Pagination params
            $perPage = $request->get('per_page', 10);
            $page = $request->get('page', 1);

            // Paginate with custom page
            $tasks = $query->paginate($perPage, ['*'], 'page', $page);

            // Get current time in IST
            $nowIST = Carbon::now('Asia/Kolkata');

            // Transform tasks to include calculated actual time
            $tasks->getCollection()->transform(function ($task) use ($nowIST) {

                $totalMinutesFromLogs = 0;

                // Loop through each time log
                foreach ($task->timeLogs as $log) {

                    // Only completed logs (has end_time)
                    if ($log->start_time && $log->end_time) {

                        $logDate = Carbon::parse($log->log_date)->format('Y-m-d');

                        $start = Carbon::parse($logDate . ' ' . $log->start_time, 'Asia/Kolkata');
                        $end = Carbon::parse($logDate . ' ' . $log->end_time, 'Asia/Kolkata');

                        // FIX: If end is next day (crossed midnight)
                        if ($end->lt($start)) {
                            $end->addDay();
                        }

                        $totalMinutesFromLogs += $start->diffInMinutes($end);
                    }
                }

                // Check if there's an open log (no end_time)
                $openLog = $task->timeLogs->firstWhere('end_time', null);

                $currentLogMinutes = 0;

                if ($openLog && $openLog->start_time) {
                    $logDate = Carbon::parse($openLog->log_date)->format('Y-m-d');

                    $start = Carbon::parse($logDate . ' ' . $openLog->start_time, 'Asia/Kolkata');

                    // If start_time is in the future compared to now (should not happen),
                    // prevent negative minutes.
                    if ($nowIST->lt($start)) {
                        $currentLogMinutes = 0;
                    } else {
                        $currentLogMinutes = $start->diffInMinutes($nowIST);
                    }
                }

                // Final calculated time
                $actualMinutesTaken = $totalMinutesFromLogs + $currentLogMinutes;

                // Add fields
                $task->calculated_actual_minutes = $actualMinutesTaken;
                $task->actual_minutes_taken = $actualMinutesTaken;
                $task->is_currently_running = $openLog ? true : false;
                $task->time_logs_count = $task->timeLogs->count();

                return $task;
            });


            return response()->json([
                'success' => true,
                'data' => $tasks,
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateTimeLog(Request $req)
    {
        $req->validate([
            'task_id' => 'required|integer',
            'action' => 'required|string|in:start,pause,stop',
            'application_user_id' => 'required|integer',
            'organization_id' => 'required|integer',
            'status' => 'nullable|string',
        ]);

        // ======================
        // FIND ORGANIZATION PERSON BY organization_user_id
        // ======================
        $organizationPerson = OrganizationPerson::where('organization_user_id', $req->application_user_id)
            ->where('organization_id', $req->organization_id)
            ->first();

        // If not found, try via OrganizationUser lookup
        if (!$organizationPerson) {
            $orgUser = OrganizationUser::where('organization_user_id', $req->application_user_id)
                ->where('organization_id', $req->organization_id)
                ->first();

            if ($orgUser) {
                $organizationPerson = OrganizationPerson::where('organization_user_id', $orgUser->organization_user_id)
                    ->where('organization_id', $req->organization_id)
                    ->first();
            }
        }

        // If still not found, try via ApplicationUsers
        if (!$organizationPerson) {
            $appUser = ApplicationUsers::find($req->application_user_id);
            if ($appUser) {
                $orgUser = OrganizationUser::where('application_user_id', $appUser->application_user_id)
                    ->where('organization_id', $req->organization_id)
                    ->first();

                if ($orgUser) {
                    $organizationPerson = OrganizationPerson::where('organization_user_id', $orgUser->organization_user_id)
                        ->where('organization_id', $req->organization_id)
                        ->first();
                }
            }
        }

        if (!$organizationPerson) {
            return response()->json(['message' => 'Person not found'], 404);
        }

        $task = OrganizationProjectTask::findOrFail($req->task_id);
        $action = $req->action;

        // Get current time in IST
        $nowIST = Carbon::now('Asia/Kolkata');

        // Find last open timelog (no end_time)
        $openLog = OrganizationTaskTimeLog::where('organization_project_task_id', $task->organization_project_task_id)
            ->whereNull('end_time')
            ->first();

        // ============================
        // START TASK
        // ============================
        if ($action === "start") {

            // If a log is open, do not create another
            if (!$openLog) {
                OrganizationTaskTimeLog::create([
                    'organization_project_task_id' => $task->organization_project_task_id,
                    'organization_person_id' => $organizationPerson->organization_person_id,
                    'organization_id' => $req->organization_id,
                    'log_date' => $nowIST->toDateString(),
                    'start_time' => $nowIST->format('H:i:s'),
                    // 'end_time'   => $nowIST->format('H:i:s'),

                    // 'start_time' => $nowIST,
                    'remarks' => $req->remarks,
                    'updated_at' => $nowIST
                ]);
            }

            $task->update([
                'status' => "In Progress",
                'started_date' => $nowIST->toDateString(),
                'started_time' => $nowIST->format('H:i:s'),
                'updated_at' => $nowIST
            ]);

            return response()->json(["message" => "Task started."]);
        }

        // ============================
        // PAUSE TASK
        // ============================
        if ($action === "pause") {

            if ($openLog) {

                $openLog->update([
                    // 'start_time' => $nowIST->format('H:i:s'),
                    'end_time' => $nowIST->format('H:i:s'),

                    // 'end_time' => $nowIST,
                    'remarks' => $req->remarks,
                    'updated_at' => $nowIST
                ]);

                $task->update([
                    'status' => "Paused",
                    'updated_at' => $nowIST
                ]);
            }

            return response()->json(["message" => "Task paused."]);
        }

        // ============================
        // STOP TASK
        // ============================
        if ($action === "stop") {

            if ($openLog) {

                $openLog->update([
                    // 'start_time' => $nowIST->format('H:i:s'),
                    'end_time' => $nowIST->format(format: 'H:i:s'),

                    // 'end_time' => $nowIST,
                    'remarks' => $req->remarks,
                    'updated_at' => $nowIST
                ]);
            }

            // Update task final status
            $newStatus = $req->status ?? "Completed";

            $task->update([
                'status' => $newStatus,
                'ended_date' => $nowIST->toDateString(),
                'ended_time' => $nowIST->format('H:i:s'),
                'updated_at' => $nowIST
            ]);

            return response()->json(["message" => "Task stopped and updated."]);
        }
    }

    public function index(Request $request)
    {

        try {
            $perPage = $request->get('per_page', 10); // Keep as string for "all" comparison
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $mode = $request->get('mode');
            $organizationId = $request->get('organization_id');
            $personTypeId = $request->get('person_type_id'); // ✅ ADD THIS
            $organizationPersonIds = $request->get('organization_person_ids'); // reporting_manager_employees (organization_person_id list)

            $query = OrganizationProjectTask::with(['project', 'parentTask', 'subTasks', 'template', 'category', 'subCategory', 'assignedOrganizationPerson.Person', 'assignedOrganizationPerson.employee', 'mileStone', 'taskType' , 'timeLogs' , 'team' , 'schedules']);

            // Filter by organization_id
            if (!empty($organizationId)) {
                $query->where('organization_id', $organizationId);
            }

            // ✅ ADD THIS - Filter by person_type_id when provided
            if (!empty($personTypeId)) {
                $query->whereHas('assignedOrganizationPerson', function ($q) use ($personTypeId) {
                    $q->where('person_type_id', $personTypeId);
                });
            }
            
            // Always exclude exited employees and interns
            $query->whereHas('assignedOrganizationPerson', function ($q) use ($organizationId, $personTypeId) {
                $q->where(function ($personTypeQuery) use ($organizationId, $personTypeId) {
                    // Filter employees (person_type_id = 1) - exclude if status is 'Exited'
                    if (empty($personTypeId) || $personTypeId == 1) {
                        $personTypeQuery->where(function ($empQuery) use ($organizationId) {
                            $empQuery->where('person_type_id', 1)
                                ->where(function ($eStatusQuery) use ($organizationId) {
                                    // Include if no employee record OR status is NULL OR status is NOT 'Exited'
                                    $eStatusQuery->whereDoesntHave('employee', function ($eQuery) use ($organizationId) {
                                        $eQuery->where('organization_id', $organizationId)
                                            ->whereHas('employmentsatus', function ($sQuery) {
                                                $sQuery->where('employment_status_name', 'Exited');
                                            });
                                    });
                                });
                        });
                    }
                    // Filter interns (person_type_id = 2) - exclude if status is 'Exited'
                    if (empty($personTypeId) || $personTypeId == 2) {
                        $personTypeQuery->orWhere(function ($intQuery) use ($organizationId) {
                            $intQuery->where('person_type_id', 2)
                                ->where(function ($iStatusQuery) use ($organizationId) {
                                    // Include if no intern record OR status is NULL OR status is NOT 'Exited'
                                    $iStatusQuery->whereDoesntHave('intern', function ($iQuery) use ($organizationId) {
                                        $iQuery->where('organization_id', $organizationId)
                                            ->whereHas('Status', function ($sQuery) {
                                                $sQuery->where('internship_status_name', 'Exited');
                                            });
                                    });
                                });
                        });
                    }
                    // Other person types (if any) - include all when person_type_id is not specified
                    if (empty($personTypeId)) {
                        $personTypeQuery->orWhereNotIn('person_type_id', [1, 2]);
                    }
                });
            });

            // Filter by organization_person_ids (reporting manager's team) when provided – include login user's data too
            $organizationPersonIds = is_array($organizationPersonIds) ? $organizationPersonIds : (is_string($organizationPersonIds) ? array_map('trim', explode(',', $organizationPersonIds)) : []);
            if (!empty($organizationPersonIds)) {
                $ids = array_map('intval', array_filter((array) $organizationPersonIds));
                $authUser = Auth::guard('applicationusers')->user();
                if ($authUser && !empty($organizationId)) {
                    $orgUser = OrganizationUser::where('application_user_id', $authUser->application_user_id)
                        ->where('organization_id', $organizationId)->first();
                    if ($orgUser) {
                        $orgPerson = OrganizationPerson::where('organization_user_id', $orgUser->organization_user_id)->first();
                        if ($orgPerson) {
                            $ids[] = (int) $orgPerson->organization_person_id;
                        }
                    }
                }
                $ids = array_values(array_unique(array_filter($ids)));
                if (!empty($ids)) {
                    $query->whereIn('assigned_employee_id', $ids);
                }
            }

            // Search filter
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('task_title', 'like', '%' . $search . '%')
                        ->orWhere('task_short_name', 'like', '%' . $search . '%');
                });
            }

            $today = Carbon::now('Asia/Kolkata')->toDateString();

            // Handle pagination or return all

            if ($perPage == 'all') {
                $tasks = $query->get();

                // MODE = 1 → MAP CUSTOM DATA
                  if ($mode == 1 || $mode == 3) {

                    $nowIST = Carbon::now('Asia/Kolkata');

                    $tasks = $tasks->map(function ($task) use ($nowIST , $mode , $today) {

                        $person = $task->assignedOrganizationPerson ? $task->assignedOrganizationPerson->Person : null;
                        $employee = $task->assignedOrganizationPerson ? $task->assignedOrganizationPerson->employee : null;
                        $taskEmployee = $person && $employee
                            ? $person->first_name . ' ' .
                            $person->last_name . ' (' .
                            $employee->employee_code . ')'
                            : ($person ? $person->first_name . ' ' . $person->last_name : null);

                        $totalMinutesFromLogs = 0;

                        // Loop through each time log
                        foreach ($task->timeLogs as $log) {

                            // Only completed logs (has end_time)
                            if ($log->start_time && $log->end_time) {

                                $logDate = Carbon::parse($log->log_date)->format('Y-m-d');

                                $start = Carbon::parse($logDate . ' ' . $log->start_time, 'Asia/Kolkata');
                                $end = Carbon::parse($logDate . ' ' . $log->end_time, 'Asia/Kolkata');

                                // FIX: If end is next day (crossed midnight)
                                if ($end->lt($start)) {
                                    $end->addDay();
                                }

                                $totalMinutesFromLogs += $start->diffInMinutes($end);
                            }
                        }

                        // Check if there's an open log (no end_time)
                        $openLog = $task->timeLogs->firstWhere('end_time', null);

                        $currentLogMinutes = 0;

                        if ($openLog && $openLog->start_time) {
                            $logDate = Carbon::parse($openLog->log_date)->format('Y-m-d');

                            $start = Carbon::parse($logDate . ' ' . $openLog->start_time, 'Asia/Kolkata');

                            // If start_time is in the future compared to now (should not happen),
                            // prevent negative minutes.
                            if ($nowIST->lt($start)) {
                                $currentLogMinutes = 0;
                            } else {
                                $currentLogMinutes = $start->diffInMinutes($nowIST);
                            }
                        }

                        // Final calculated time
                        $actualMinutesTaken = $totalMinutesFromLogs + $currentLogMinutes;

                        // Add fields
                        $calculated_actual_minutes = $actualMinutesTaken;
                    
                    
                         $scheduledDateDisplay = "-";

                        $schedules = $task->schedules ?? collect();
                        $scheduleCount = $schedules->count();
                        
                        if ($scheduleCount === 1) {
                        
                            // ✅ Single schedule → show date
                            $scheduledDateDisplay = Carbon::parse(
                                $schedules->first()->scheduled_date
                            )->format('d/m/Y');
                        
                        } elseif ($scheduleCount > 1) {
                        
                            // Check if any schedule is today
                            $todaySchedule = $schedules->first(function ($schedule) use ($today) {
                                return Carbon::parse($schedule->scheduled_date)->toDateString() === $today;
                            });
                        
                            if ($todaySchedule) {
                                // ✅ Today + multiple dates
                                $scheduledDateDisplay =
                                    Carbon::parse($todaySchedule->scheduled_date)->format('d/m/Y')
                                    . ' - multiple dates';
                            } else {
                                // ✅ Multiple dates but not today
                                $scheduledDateDisplay = 'multiple dates';
                            }
                        } else {
                            $scheduledDateDisplay = $task->scheduled_date ? Carbon::parse($task->scheduled_date)->format('d/m/Y') : "-";
                        }

                    
                    
                        $dd = [
                            'project_task_name' => $task->task_title ?? "-",
                            'project' => $task->project->project_name ?? "-",
                            'task_category' => $task->category->task_category_name ?? "-",
                            'task_sub_category' => $task->subCategory->task_subcategory_name ?? "-",
                            'assigned_to_employee' => $taskEmployee ?? "-",
                            'scheduled_date' => $scheduledDateDisplay,
                            'priority' => $task->priority ?? "-",
                            'milestone' => $task->mileStone->milestone_title ?? "-",
                            'parent_task' => $task->parentTask->task_title ?? "-",
                            'task_type' => $task->taskType->task_type_name ?? "-",
                            'complexity' => $task->complexity_level ?? "-",
                            'allocated_minutes' => $task->total_estimated_minutes ? $this->convertDecimalToMinuteSeconds($task->total_estimated_minutes) : "-",
                            'quantity' => $task->quantity ?? "-",
                            'total_calculated_minutes' => $calculated_actual_minutes ?? "-",
                            'team' => $task->team->project_team_name ?? "-",
                            'assigned_date' =>  $task->assigned_date ? Carbon::parse($task->assigned_date)->format('d/m/Y') : "-",
                            'assigned_time' => $task->assigned_time ?? "-",
                            'template' => $task->template->task_title ?? "-",
                            'scheduled_time' => $task->scheduled_time ?? "-",
                            'status' => $task->status ?? "-",
                            'status_remarks' => $task->status_remarks ?? "-",
                            // ✅ Include organizationPerson for frontend filtering if needed
                            'assigned_employee_id' => $task->assigned_employee_id ?? null,
                            'organizationPerson' => $task->assignedOrganizationPerson ? [
                                'organization_person_id' => $task->assignedOrganizationPerson->organization_person_id,
                                'person_type_id' => $task->assignedOrganizationPerson->person_type_id,
                            ] : null,
                            // ✅ ALWAYS include organization_project_task_id for navigation (edit/delete/copy)
                            'organization_project_task_id' => $task->organization_project_task_id,
                        ];

                        return $dd;
                    });
                }

            } else {
                // Pagination
                $tasks = $query->paginate((int) $perPage, ['*'], 'page', (int) $page);
                
                // Format scheduled_date from schedules even in pagination mode
                if ($mode == 1 || $mode == 3) {
                    $tasks->getCollection()->transform(function ($task) use ($today) {
                        $scheduledDateDisplay = "-";
                        $schedules = $task->schedules ?? collect();
                        $scheduleCount = $schedules->count();
                        
                        if ($scheduleCount === 1) {
                            $scheduledDateDisplay = Carbon::parse(
                                $schedules->first()->scheduled_date
                            )->format('d/m/Y');
                        } elseif ($scheduleCount > 1) {
                            $todaySchedule = $schedules->first(function ($schedule) use ($today) {
                                return Carbon::parse($schedule->scheduled_date)->toDateString() === $today;
                            });
                            
                            if ($todaySchedule) {
                                $scheduledDateDisplay =
                                    Carbon::parse($todaySchedule->scheduled_date)->format('d/m/Y')
                                    . ' - multiple dates';
                            } else {
                                $scheduledDateDisplay = 'multiple dates';
                            }
                        } else {
                            $scheduledDateDisplay = $task->scheduled_date ? Carbon::parse($task->scheduled_date)->format('d/m/Y') : "-";
                        }
                        
                        // Add formatted scheduled_date to task
                        $task->scheduled_date = $scheduledDateDisplay;
                        
                        return $task;
                    });
                }
            }



            // $tasks = ($perPage === 'all')
            //     ? $query->get()
            //     : $query->paginate((int) $perPage, ['*'], 'page', $page);

            return response()->json([
                'message' => 'Tasks fetched successfully',
                'data' => $tasks
            ]);
        } catch (\Exception $e) {
            return $e;
            \Log::error('Error fetching Tasks: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch Tasks'], 500);
        }

    }

    public function store(Request $request)
    {
        try {
            $data = $request->validate([
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_project_id' => 'required|integer|exists:organization_project_projects,organization_project_id',
                'organization_project_milestone_id' => 'nullable|integer|exists:organization_project_milestones,organization_project_milestone_id',
                'organization_project_task_template_id' => 'nullable|integer|exists:organization_project_task_templates,organization_project_task_template_id',
                'organization_project_task_category_id' => 'required|nullable|integer|exists:organization_project_task_categories,organization_project_task_category_id',
                'organization_project_task_subcategory_id' => 'nullable|integer|exists:organization_project_task_subcategories,organization_project_task_subcategory_id',
                'organization_project_team_id' => 'nullable|integer|exists:organization_project_teams,organization_project_team_id',
                'task_title' => 'required|string|max:150',
                'parent_task_id' => 'nullable|integer|exists:organization_project_tasks,organization_project_task_id',
                'organization_project_task_type_id' => 'nullable|integer|exists:organization_project_task_types,organization_project_task_type_id',
                'complexity_level' => 'nullable|string|in:Low,Medium,High,Expert',
                'priority' => 'nullable|string|in:Low,Medium,High,Critical',
                'quantity' => 'sometimes|nullable|integer',
                'estimated_minutes' => 'sometimes|nullable|numeric',
                'assigned_employee_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'assigned_date' => 'nullable|date',
                'assigned_time' => ['nullable', 'date_format:H:i:s'],
                'scheduled_date' => 'nullable|date',
                'started_time' => ['nullable', 'date_format:H:i:s'],
                'status' => 'nullable|string|in:Pending,In Progress,In Review,Approved,Rejected,Completed,Blocked',
                'status_remarks' => 'nullable|string'
            ]);

            // Map organization_person_id to assigned_employee_id if provided
            if ($request->filled('organization_person_id') && !$request->filled('assigned_employee_id')) {
                $data['assigned_employee_id'] = $request->organization_person_id;
            }
            // Remove organization_person_id from data array as it's not a fillable field
            unset($data['organization_person_id']);

            // $data["task_title"] = $request->user_task_title;
            $task = OrganizationProjectTask::create($data);

            // Update task_order after creating (because ID is now available)
            $task->task_order = $task->organization_project_task_id;
            $task->save();

            return response()->json([
                'message' => 'Task created successfully',
                'data' => $task
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Exception $e) {
            return $e;
            Log::error('Error creating task: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to create task'], 500);
        }
    }
    
    public function syncTaskSchedules($taskId, $organization_person_id, $schedules)
    {
        // fetch all existing schedules from DB
        $existing = OrganizationProjectTaskSchedule::where('organization_project_task_id', $taskId)
            ->orderBy('organization_project_task_schedule_id')
            ->get();

        $existingCount = $existing->count();
        $newCount = count($schedules);

        // Loop through incoming schedules
        foreach ($schedules as $index => $schedule) {

            // If existing record exists, update it
            if ($index < $existingCount) {

                $existingRecord = $existing[$index];

                $existingRecord->update([
                    'scheduled_date' => $schedule['scheduled_date'],
                    'organization_person_id' => $organization_person_id,
                    'allocated_minutes' => $schedule['allocated_minutes'],
                    'is_reassigned' => $schedule['is_reassigned'],
                    'task_status' => $schedule['task_status'],
                    'status_remarks' => $schedule['status_remarks'],
                ]);

            } else {
                // Create NEW schedule
                OrganizationProjectTaskSchedule::create([
                    'organization_id' => $schedule['organization_id'],
                    'organization_entity_id' => $schedule['organization_entity_id'],
                    'organization_project_task_id' => $taskId,
                    'scheduled_date' => $schedule['scheduled_date'],
                    'organization_person_id' => $organization_person_id,
                    'allocated_minutes' => $schedule['allocated_minutes'],
                    'is_reassigned' => $schedule['is_reassigned'],
                    'task_status' => $schedule['task_status'],
                    'status_remarks' => $schedule['status_remarks'],
                ]);
            }
        }

        // If existing > new length → delete remaining extra
        if ($existingCount > $newCount) {
            $deleteIds = $existing->slice($newCount)->pluck('organization_project_task_schedule_id');
            OrganizationProjectTaskSchedule::whereIn('organization_project_task_schedule_id', $deleteIds)->delete();
        }
    }

     public function updateTimeLog_v1(Request $req)
    {
        $req->validate([
            'task_id' => 'required|integer',
            'action' => 'required|in:start,pause,stop',
            'application_user_id' => 'required|integer',
            'organization_id' => 'required|integer',
            'status' => 'nullable|string',
            'remarks' => 'nullable|string',
            'selectedDate' => 'nullable|date'
        ]);

        // ======================
        // FIND ORGANIZATION PERSON BY organization_user_id
        // ======================
        $organizationPerson = OrganizationPerson::where('organization_user_id', $req->application_user_id)
            ->where('organization_id', $req->organization_id)
            ->first();

        // If not found, try via OrganizationUser lookup
        if (!$organizationPerson) {
            $orgUser = OrganizationUser::where('organization_user_id', $req->application_user_id)
                ->where('organization_id', $req->organization_id)
                ->first();

            if ($orgUser) {
                $organizationPerson = OrganizationPerson::where('organization_user_id', $orgUser->organization_user_id)
                    ->where('organization_id', $req->organization_id)
                    ->first();
            }
        }

        // If still not found, try via ApplicationUsers
        if (!$organizationPerson) {
            $appUser = ApplicationUsers::find($req->application_user_id);
            if ($appUser) {
                $orgUser = OrganizationUser::where('application_user_id', $appUser->application_user_id)
                    ->where('organization_id', $req->organization_id)
                    ->first();

                if ($orgUser) {
                    $organizationPerson = OrganizationPerson::where('organization_user_id', $orgUser->organization_user_id)
                        ->where('organization_id', $req->organization_id)
                        ->first();
                }
            }
        }

        if (!$organizationPerson) {
            return response()->json(['message' => 'Person not found'], 404);
        }

        // ======================
        // TIME (IST)
        // ======================
        $nowIST = Carbon::now('Asia/Kolkata');

        // ======================
        // TASK & SCHEDULE
        // ======================
        $task = OrganizationProjectTask::findOrFail($req->task_id);

        // Find schedule using task_id and date (from selectedDate or current date)
        $scheduleDate = $req->selectedDate 
            ? Carbon::parse($req->selectedDate, 'Asia/Kolkata')->toDateString()
            : $nowIST->toDateString();

        $schedule = OrganizationProjectTaskSchedule::where(
            'organization_project_task_id',
            $req->task_id
        )
        ->whereDate('scheduled_date', $scheduleDate)
        ->where('organization_person_id', $organizationPerson->organization_person_id)
        ->first();

        if (!$schedule) {
            return response()->json([
                'message' => 'Schedule not found for this task and date'
            ], 404);
        }

        // ======================
        // OPEN LOG (PER SCHEDULE)
        // ======================
        $openLog = OrganizationTaskScheduleTimeLog::where(
            'organization_project_task_schedule_id',
            $schedule->organization_project_task_schedule_id
        )
            ->whereNull('end_time')
            ->first();

        // ======================
        // START
        // ======================
        if ($req->action === 'start') {

            if (!$openLog) {
                OrganizationTaskScheduleTimeLog::create([
                    'organization_project_task_schedule_id' => $schedule->organization_project_task_schedule_id,
                    'organization_person_id' => $organizationPerson->organization_person_id,
                    'organization_id' => $req->organization_id,
                    'log_date' => $schedule->scheduled_date,
                    'start_time' => $nowIST->format('H:i:s'),
                    'remarks' => $req->remarks,
                    'updated_at' => $nowIST
                ]);
            }

            $schedule->update([
                'task_status' => 'In Progress',
                'started_date' => $nowIST->toDateString(),
                'started_time' => $nowIST->format('H:i:s')
            ]);

            return response()->json(['message' => 'Task started']);
        }

        // ======================
        // PAUSE
        // ======================
        if ($req->action === 'pause') {

            if ($openLog) {
                $openLog->update([
                    'end_time' => $nowIST->format('H:i:s'),
                    'remarks' => $req->remarks
                ]);
            }

            $schedule->update([
                'task_status' => 'Paused'
            ]);

            return response()->json(['message' => 'Task paused']);
        }

        // ======================
        // STOP
        // ======================
        if ($req->action === 'stop') {

            if ($openLog) {
                $openLog->update([
                    'end_time' => $nowIST->format('H:i:s'),
                    'remarks' => $req->remarks,
                    'updated_at' => $nowIST
                ]);
            }

            $schedule->update([
                'task_status' => $req->status ?? 'Completed',
                'ended_time' => $nowIST->format('H:i:s')
                // 'ended_date' => $nowIST->toDateString(),
            ]);

            return response()->json(['message' => 'Task stopped']);
        }
    }

    public function getTasksByEmployeeLatestLog_v1(Request $request)
    {
        try {

            $request->validate([
                'organization_id' => 'required|integer',
                'organization_user_id' => 'required|integer',
                'organization_person_ids' => 'nullable|array',
                'organization_person_ids.*' => 'integer|exists:organization_persons,organization_person_id',
                'date' => 'nullable|date'
            ]);

            // ======================
            // FIND ORGANIZATION PERSON BY organization_user_id
            // ======================
            $organizationPerson = OrganizationPerson::where('organization_user_id', $request->organization_user_id)
                ->where('organization_id', $request->organization_id)
                ->first();

            // If not found, try via OrganizationUser lookup
            if (!$organizationPerson) {
                $orgUser = OrganizationUser::where('organization_user_id', $request->organization_user_id)
                    ->where('organization_id', $request->organization_id)
                    ->first();

                if ($orgUser) {
                    $organizationPerson = OrganizationPerson::where('organization_user_id', $orgUser->organization_user_id)
                        ->where('organization_id', $request->organization_id)
                        ->first();
                }
            }

            // If still not found, try via ApplicationUsers
            if (!$organizationPerson) {
                $appUser = ApplicationUsers::find($request->organization_user_id);
                if ($appUser) {
                    $orgUser = OrganizationUser::where('application_user_id', $appUser->application_user_id)
                        ->where('organization_id', $request->organization_id)
                        ->first();

                    if ($orgUser) {
                        $organizationPerson = OrganizationPerson::where('organization_user_id', $orgUser->organization_user_id)
                            ->where('organization_id', $request->organization_id)
                            ->first();
                    }
                }
            }

            if (!$organizationPerson) {
                return response()->json([
                    'success' => false,
                    'message' => 'Person not found for this user'
                ], 404);
            }

            $organizationPersonId = $organizationPerson->organization_person_id;
            
            // Build list of organization_person_ids to filter by (login user + reporting_manager_employees/interns)
            $personIds = [$organizationPersonId];
            if ($request->filled('organization_person_ids') && is_array($request->organization_person_ids)) {
                $personIds = array_merge($personIds, array_map('intval', array_filter($request->organization_person_ids)));
            }
            $personIds = array_values(array_unique($personIds));

            // ======================
            // DATE FILTER
            // ======================
            $filterDate = $request->filled('date')
                ? Carbon::parse($request->date, 'Asia/Kolkata')->toDateString()
                : Carbon::now('Asia/Kolkata')->toDateString();

            // ======================
            // LOAD TASKS
            // ======================
            $tasks = OrganizationProjectTask::with([
                'assignedOrganizationPerson.Person',
                'assignedOrganizationPerson.employee',
                'project',
                'parentTask.schedules',
                'schedules' => function ($q) use ($filterDate) {
                    $q->whereDate('scheduled_date', $filterDate)
                        ->with([
                            'timeLogs' => function ($logQ) {
                                $logQ->orderBy(
                                    'organization_project_task_schedule_time_log_id',
                                    'DESC'
                                );
                            }
                        ]);
                }
            ])->whereIn('assigned_employee_id', $personIds)
                ->whereHas('schedules', function ($q) use ($filterDate) {
                    $q->whereDate('scheduled_date', $filterDate);
                })
                ->whereHas('assignedOrganizationPerson', function ($q) use ($request) {
                    // Exclude exited employees and interns
                    $q->where(function ($personTypeQuery) use ($request) {
                        $personTypeQuery->where(function ($empQuery) use ($request) {
                            $empQuery->where('person_type_id', 1)
                                ->where(function ($eStatusQuery) use ($request) {
                                    $eStatusQuery->whereDoesntHave('employee', function ($eQuery) use ($request) {
                                        $eQuery->where('organization_id', $request->organization_id)
                                            ->whereHas('employmentsatus', function ($sQuery) {
                                                $sQuery->where('employment_status_name', 'Exited');
                                            });
                                    });
                                });
                        })
                        ->orWhere(function ($intQuery) use ($request) {
                            $intQuery->where('person_type_id', 2)
                                ->where(function ($iStatusQuery) use ($request) {
                                    $iStatusQuery->whereDoesntHave('intern', function ($iQuery) use ($request) {
                                        $iQuery->where('organization_id', $request->organization_id)
                                            ->whereHas('Status', function ($sQuery) {
                                                $sQuery->where('internship_status_name', 'Exited');
                                            });
                                    });
                                });
                        })
                        ->orWhereNotIn('person_type_id', [1, 2]);
                    });
                })
                ->orderBy('task_order', 'DESC')
                ->get();

            $nowIST = Carbon::now('Asia/Kolkata');

            $tasks = $tasks->map(function ($task) use ($nowIST, $filterDate) {

                $completedMinutes = 0;
                $runningMinutes = 0;
                $isRunning = false;
                $totalLogsCount = 0;

                $latestLog = null;
                $matchedSchedule = null; // ✅ STORE SCHEDULE HERE
                $matchedParentSchedule = null;
                
                foreach ($task->schedules as $schedule) {

                    if ($schedule->scheduled_date->toDateString() !== $filterDate) {
                        continue;
                    }

                    $matchedSchedule = $schedule; // ✅ capture it

                    foreach ($schedule->timeLogs as $log) {

                        $totalLogsCount++;
                        $latestLog = $latestLog ?? $log;

                        // Completed log
                        if ($log->start_time && $log->end_time) {

                            $start = $log->log_date
                                ->copy()
                                ->setTimeFromTimeString($log->start_time)
                                ->timezone('Asia/Kolkata');

                            $end = $log->log_date
                                ->copy()
                                ->setTimeFromTimeString($log->end_time)
                                ->timezone('Asia/Kolkata');

                            if ($end->lt($start)) {
                                $end->addDay();
                            }

                            $completedMinutes += $start->diffInMinutes($end);
                        }

                        // Running log
                        if ($log->start_time && is_null($log->end_time)) {
                        
                            $isRunning = true;
                        
                            $start = $log->log_date
                                ->copy()
                                ->setTimeFromTimeString($log->start_time)
                                ->timezone('Asia/Kolkata');
                        
                            $runningMinutes += $start->diffInMinutes($nowIST);
                        }
                        

                    }

                    break; // ✅ only one schedule per date
                }

                if (!$matchedSchedule) {
                    return null;
                }
                
                    if ($task->parentTask && $task->parentTask->schedules) {
        foreach ($task->parentTask->schedules as $parentSchedule) {

            if ($parentSchedule->scheduled_date->toDateString() === $filterDate) {
                $matchedParentSchedule = $parentSchedule;
                break;
            }
        }
    }

                $actualMinutes = $completedMinutes + $runningMinutes;

                return [
                    'organization_project_task_id' => $task->organization_project_task_id,
                    'organization_project_task_schedule_id' => $matchedSchedule->organization_project_task_schedule_id,
                    'schedule' => $matchedSchedule,
                    'task_title' => $task->task_title,
                    'status' => $matchedSchedule->task_status,

                    'project' => $task->project,
        'parent_task' => $task->parentTask
    ? collect($task->parentTask)->merge([
       'status' => $matchedParentSchedule->task_status ?? "Completed",
    ])->toArray()
    : null,


                    'scheduled_date' => Carbon::parse($matchedSchedule->scheduled_date)
                        ->timezone('Asia/Kolkata')
                        ->format('d-m-Y'),

                    'scheduled_time' => Carbon::parse($matchedSchedule->scheduled_time)
                        ->format('H:i'),

                    'estimated_minutes' => $this->convertDecimalToMinuteSeconds(
                        $matchedSchedule->allocated_minutes
                    ),

                    'total_estimated_minutes' => $this->convertDecimalToMinuteSeconds(
                        $matchedSchedule->allocated_minutes
                    ),

                    'calculated_actual_minutes' => $actualMinutes,
                    'actual_minutes_taken' => $actualMinutes,

                    'is_currently_running' => $isRunning,
                    'time_logs_count' => $totalLogsCount,

                    'latest_log_start_time' => optional($latestLog)->start_time,
                    'latest_log_end_time' => optional($latestLog)->end_time,
                    'last_update' => optional($latestLog)->updated_at ?? $task->updated_at,

                    'assigned_employee' => $task->assignedOrganizationPerson ? $task->assignedOrganizationPerson->employee : null,
                ];
            })
                ->filter()   // ✅ removes null tasks
                ->values();  // ✅ reindex

            return response()->json([
                'success' => true,
                'data' => $tasks
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load tasks',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function getEmployeeTasks_v1(Request $request)
    {
        try {

            $request->validate([
                'organization_id' => 'required|integer',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'organization_person_ids' => 'nullable|array',
                'organization_person_ids.*' => 'integer|exists:organization_persons,organization_person_id',
                'person_type_id' => 'nullable|integer',
                'status' => 'nullable|string',
                'date' => 'nullable|date',
                'per_page' => 'nullable|integer|min:1',
                'page' => 'nullable|integer|min:1',
            ]);


            $filterDate = $request->filled('date')
                ? Carbon::parse($request->date, 'Asia/Kolkata')->toDateString()
                : null;

            $query = OrganizationProjectTask::with([
                'project',
                'assignedOrganizationPerson.Person',
                'assignedOrganizationPerson.employee',
                'schedules' => function ($q) use ($filterDate) {
                    if ($filterDate) {
                        $q->whereDate('scheduled_date', $filterDate);
                    }
                },
                'schedules.timeLogs' => function ($q) {
                    $q->orderBy(
                        'organization_project_task_schedule_time_log_id',
                        'DESC'
                    );
                }
            ])
                ->where('organization_id', $request->organization_id)
                ->whereHas('schedules', function ($q) use ($filterDate) {
                    if ($filterDate) {
                        $q->whereDate('scheduled_date', $filterDate);
                    }
                })
                ->orderBy('task_order', 'DESC');

            // Apply optional filters - prioritize organization_person_ids (plural) over organization_person_id (singular)
            if ($request->filled('organization_person_ids') && is_array($request->organization_person_ids)) {
                $ids = array_map('intval', array_filter($request->organization_person_ids));
                if (!empty($ids)) {
                    $query->whereIn('assigned_employee_id', $ids);
                }
            } elseif ($request->filled('organization_person_id')) {
                $query->where('assigned_employee_id', $request->organization_person_id);
            }

            // Filter by person_type_id (Employee/Intern) and exclude exited
            if ($request->filled('person_type_id')) {
                $query->whereHas('assignedOrganizationPerson', function ($q) use ($request) {
                    $q->where('person_type_id', $request->person_type_id);
                    // Exclude exited employees/interns
                    if ($request->person_type_id == 1) {
                        $q->where(function ($empQuery) use ($request) {
                            $empQuery->whereDoesntHave('employee', function ($eQuery) use ($request) {
                                $eQuery->where('organization_id', $request->organization_id)
                                    ->whereHas('employmentsatus', function ($sQuery) {
                                        $sQuery->where('employment_status_name', 'Exited');
                                    });
                            });
                        });
                    } elseif ($request->person_type_id == 2) {
                        $q->where(function ($intQuery) use ($request) {
                            $intQuery->whereDoesntHave('intern', function ($iQuery) use ($request) {
                                $iQuery->where('organization_id', $request->organization_id)
                                    ->whereHas('Status', function ($sQuery) {
                                        $sQuery->where('internship_status_name', 'Exited');
                                    });
                            });
                        });
                    }
                });
            } else {
                // Even if person_type_id is not specified, exclude exited employees and interns
                $query->whereHas('assignedOrganizationPerson', function ($q) use ($request) {
                    $q->where(function ($personTypeQuery) use ($request) {
                        $personTypeQuery->where(function ($empQuery) use ($request) {
                            $empQuery->where('person_type_id', 1)
                                ->where(function ($eStatusQuery) use ($request) {
                                    $eStatusQuery->whereDoesntHave('employee', function ($eQuery) use ($request) {
                                        $eQuery->where('organization_id', $request->organization_id)
                                            ->whereHas('employmentsatus', function ($sQuery) {
                                                $sQuery->where('employment_status_name', 'Exited');
                                            });
                                    });
                                });
                        })
                        ->orWhere(function ($intQuery) use ($request) {
                            $intQuery->where('person_type_id', 2)
                                ->where(function ($iStatusQuery) use ($request) {
                                    $iStatusQuery->whereDoesntHave('intern', function ($iQuery) use ($request) {
                                        $iQuery->where('organization_id', $request->organization_id)
                                            ->whereHas('Status', function ($sQuery) {
                                                $sQuery->where('internship_status_name', 'Exited');
                                            });
                                    });
                                });
                        })
                        ->orWhereNotIn('person_type_id', [1, 2]);
                    });
                });
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            $tasks = $query->paginate(
                $request->get('per_page', 10),
                ['*'],
                'page',
                $request->get('page', 1)
            );

            $nowIST = Carbon::now('Asia/Kolkata');

            $tasks->setCollection(
                $tasks->getCollection()->map(function ($task) use ($nowIST, $filterDate) {

                    $completedMinutes = 0;
                    $runningMinutes = 0;
                    $isRunning = false;
                    $totalLogsCount = 0;

                    foreach ($task->schedules as $schedule) {

                        if ($filterDate && $schedule->scheduled_date->toDateString() !== $filterDate) {
                            continue;
                        }

                        foreach ($schedule->timeLogs as $log) {

                            $totalLogsCount++;

                            // Completed log
                            if ($log->start_time && $log->end_time) {

                               $start = $log->log_date
    ->copy()
    ->setTimeFromTimeString($log->start_time)
    ->timezone('Asia/Kolkata');


                              $end = $log->log_date
                            ->copy()
                            ->setTimeFromTimeString($log->end_time)
                            ->timezone('Asia/Kolkata');

                                // Cross midnight safety
                                if ($end->lt($start)) {
                                    $end->addDay();
                                }

                                $completedMinutes += $start->diffInMinutes($end);
                            }

                            // Running log
                            if ($log->start_time && is_null($log->end_time)) {
                                $isRunning = true;

                            $start = $log->log_date
    ->copy()
    ->setTimeFromTimeString($log->start_time)
    ->timezone('Asia/Kolkata');


                                if ($nowIST->gt($start)) {
                                    $runningMinutes += $start->diffInMinutes($nowIST);
                                }
                            }
                        }

                        $task->total_estimated_minutes = $schedule->allocated_minutes;

                       $task->scheduled_date = $schedule->scheduled_date
    ? $schedule->scheduled_date
        ->timezone('Asia/Kolkata')
        ->format('d-m-Y')
    : null;

$task->scheduled_time = $schedule->scheduled_time
    ? $schedule->scheduled_time->format('H:i')
    : null;


                    $task->status = $schedule->task_status;
                    }

                    $actualMinutes = $completedMinutes + $runningMinutes;

                    $task->calculated_actual_minutes = $actualMinutes;
                    $task->actual_minutes_taken = $actualMinutes;
                    $task->is_currently_running = $isRunning;
                    $task->time_logs_count = $totalLogsCount;


                    return $task;
                })
                    ->values() // reindex collection
            );

            return response()->json([
                'success' => true,
                'data' => $tasks,
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
    
    public function store_v1(Request $request)
    {
        try {

            $data = $request->validate([
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_project_id' => 'required|integer|exists:organization_project_projects,organization_project_id',
                'organization_project_milestone_id' => 'nullable|integer|exists:organization_project_milestones,organization_project_milestone_id',
                'organization_project_task_template_id' => 'nullable|integer|exists:organization_project_task_templates,organization_project_task_template_id',
                'organization_project_task_category_id' => 'required|integer|exists:organization_project_task_categories,organization_project_task_category_id',
                'organization_project_task_subcategory_id' => 'nullable|integer|exists:organization_project_task_subcategories,organization_project_task_subcategory_id',
                'organization_project_team_id' => 'nullable|integer|exists:organization_project_teams,organization_project_team_id',
                'task_title' => 'required|string|max:150',
                'parent_task_id' => 'nullable|integer|exists:organization_project_tasks,organization_project_task_id',
                'organization_project_task_type_id' => 'nullable|integer|exists:organization_project_task_types,organization_project_task_type_id',
                'complexity_level' => 'nullable|string|in:Low,Medium,High,Expert',
                'priority' => 'nullable|string|in:Low,Medium,High,Critical',
                'quantity' => 'nullable|integer',
                   'estimated_minutes' => 'sometimes|nullable|numeric',
                'assigned_employee_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',

                // ⭐ NEW VALIDATION FOR SCHEDULES ⭐
                'schedules' => 'required|array|min:1',
                'schedules.*.scheduled_date' => 'required|date',
                'schedules.*.allocated_minutes' => 'required|nullable|numeric',
                'schedules.*.task_status' => 'required|string',
                'schedules.*.status_remarks' => 'nullable|string',
            ]);

            // Map organization_person_id to assigned_employee_id if provided
            if ($request->filled('organization_person_id') && !$request->filled('assigned_employee_id')) {
                $data['assigned_employee_id'] = $request->organization_person_id;
            }
            // Remove organization_person_id from data array as it's not a fillable field
            unset($data['organization_person_id']);

            // Log for debugging
            Log::info('Creating task with assigned_employee_id', [
                'assigned_employee_id' => $data['assigned_employee_id'] ?? null,
                'request_assigned_employee_id' => $request->assigned_employee_id ?? null,
                'request_organization_person_id' => $request->organization_person_id ?? null,
            ]);

            $task = OrganizationProjectTask::create($data);

         $nowIST = Carbon::now('Asia/Kolkata');

$task->task_order = $task->organization_project_task_id;

// ✅ auto assign on creation
$task->assigned_date = $nowIST->toDateString();   // Y-m-d
$task->assigned_time = $nowIST->format('H:i');    // HH:mm

$task->save();


            if ($request->filled('schedules')) {
                $this->syncTaskSchedules($task->organization_project_task_id, $request->assigned_employee_id, $request->schedules);
            }

            return response()->json([
                'message' => 'Task created successfully',
                'data' => $task,
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Exception $e) {
            return $e;
            return response()->json(['message' => 'Failed to create task'], 500);
        }
    }

    public function update_v1(Request $request, $id)
    {
        try {

            $task = OrganizationProjectTask::find($id);
            if (!$task)
                return response()->json(['message' => 'Task not found'], 404);

            $data = $request->validate([
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_project_id' => 'nullable|integer|exists:organization_project_projects,organization_project_id',
                'organization_project_milestone_id' => 'nullable|integer|exists:organization_project_milestones,organization_project_milestone_id',
                'organization_project_task_template_id' => 'nullable|integer|exists:organization_project_task_templates,organization_project_task_template_id',
                'organization_project_task_category_id' => 'nullable|integer|exists:organization_project_task_categories,organization_project_task_category_id',
                'organization_project_task_subcategory_id' => 'nullable|integer|exists:organization_project_task_subcategories,organization_project_task_subcategory_id',
                'organization_project_team_id' => 'nullable|integer|exists:organization_project_teams,organization_project_team_id',
                'task_title' => 'nullable|string|max:150',
                'parent_task_id' => 'nullable|integer|exists:organization_project_tasks,organization_project_task_id',
                'organization_project_task_type_id' => 'nullable|integer|exists:organization_project_task_types,organization_project_task_type_id',
                'complexity_level' => 'nullable|string|in:Low,Medium,High,Expert',
                'priority' => 'nullable|string|in:Low,Medium,High,Critical',
                'quantity' => 'nullable|integer',
                          'estimated_minutes' => 'sometimes|nullable|numeric',
                'assigned_employee_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',

                // ⭐ NEW VALIDATION FOR UPDATED SCHEDULE LIST ⭐
                'schedules' => 'required|array|min:1',
                'schedules.*.scheduled_date' => 'required|date',
                'schedules.*.allocated_minutes' => 'required|nullable|numeric',
                'schedules.*.task_status' => 'required|string',
                'schedules.*.status_remarks' => 'nullable|string',
            ]);

            // Map organization_person_id to assigned_employee_id if provided
            if ($request->filled('organization_person_id') && !$request->filled('assigned_employee_id')) {
                $data['assigned_employee_id'] = $request->organization_person_id;
            }
            // Remove organization_person_id from data array as it's not a fillable field
            unset($data['organization_person_id']);

            // Update task
            $task->update($data);

            // ⭐ DELETE OLD SCHEDULE ROWS ⭐
            OrganizationProjectTaskSchedule::where(
                'organization_project_task_id',
                $task->organization_project_task_id
            )->delete();

            if ($request->filled('schedules')) {
                $this->syncTaskSchedules($task->organization_project_task_id, $request->assigned_employee_id, $request->schedules);
            }


            return response()->json([
                'message' => 'Task updated successfully',
                'data' => $task
            ]);

        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Exception $e) {
            return $e;
            return response()->json(['message' => 'Failed to update task'], 500);
        }
    }

    public function show($id)
    {
        try {
            $task = OrganizationProjectTask::with([
                'project', 
                'parentTask', 
                'subTasks', 
                'template', 
                'category', 
                'subCategory', 
                'schedules', 
                'assignedOrganizationPerson.Person', 
                'assignedOrganizationPerson.employee'
            ])->find($id);
            
            if (!$task)
                return response()->json(['message' => 'Task not found'], 404);

            // Format the response to match the desired structure
            $formattedData = [
                'organization_project_task_id' => $task->organization_project_task_id,
                'organization_project_id' => $task->organization_project_id,
                'organization_id' => $task->organization_id,
                'organization_entity_id' => $task->organization_entity_id,
                'organization_project_task_category_id' => $task->organization_project_task_category_id,
                'organization_project_task_subcategory_id' => $task->organization_project_task_subcategory_id,
                'organization_project_task_template_id' => $task->organization_project_task_template_id,
                'parent_task_id' => $task->parent_task_id,
                'generated_from_recurrence_id' => $task->generated_from_recurrence_id,
                'task_title' => $task->task_title,
                'task_short_name' => $task->task_short_name,
                'task_level' => $task->task_level,
                'description' => $task->description,
                'task_remarks' => $task->task_remarks,
                'complexity_level' => $task->complexity_level,
                'priority' => $task->priority,
                'assigned_employee_id' => $task->assigned_employee_id,
                'assignment_type' => $task->assignment_type,
                'assigned_date' => $task->assigned_date,
                'assigned_time' => $task->assigned_time,
                'scheduled_date' => $task->scheduled_date,
                'scheduled_time' => $task->scheduled_time,
                'started_date' => $task->started_date,
                'started_time' => $task->started_time,
                'ended_date' => $task->ended_date,
                'ended_time' => $task->ended_time,
                'approved_date' => $task->approved_date,
                'approved_time' => $task->approved_time,
                'status' => $task->status,
                'status_remarks' => $task->status_remarks,
                'quantity' => $task->quantity,
                'estimated_minutes' => $task->estimated_minutes,
                'total_estimated_minutes' => $task->total_estimated_minutes,
                'actual_minutes_taken' => $task->actual_minutes_taken,
                'is_backlog' => $task->is_backlog,
                'task_order' => $task->task_order,
                'created_at' => $task->created_at,
                'updated_at' => $task->updated_at,
                'organization_project_task_type_id' => $task->organization_project_task_type_id,
                'organization_project_milestone_id' => $task->organization_project_milestone_id,
                'organization_project_team_id' => $task->organization_project_team_id,
                'project' => $task->project,
                'parent_task' => $task->parentTask,
                'sub_tasks' => $task->subTasks,
                'template' => $task->template,
                'category' => $task->category,
                'sub_category' => $task->subCategory,
                'schedules' => $task->schedules,
                'assigned_organization_person' => $task->assignedOrganizationPerson ? [
                    'organization_person_id' => $task->assignedOrganizationPerson->organization_person_id,
                    'person_id' => $task->assignedOrganizationPerson->person_id,
                    'organization_id' => $task->assignedOrganizationPerson->organization_id,
                    'organization_entity_id' => $task->assignedOrganizationPerson->organization_entity_id,
                    'person_type_id' => $task->assignedOrganizationPerson->person_type_id,
                    'person_code' => $task->assignedOrganizationPerson->person_code,
                    'organization_join_date' => $task->assignedOrganizationPerson->organization_join_date,
                    'organization_exit_date' => $task->assignedOrganizationPerson->organization_exit_date,
                    'is_active' => $task->assignedOrganizationPerson->is_active,
                    'organization_user_id' => $task->assignedOrganizationPerson->organization_user_id,
                    'created_at' => $task->assignedOrganizationPerson->created_at,
                    'updated_at' => $task->assignedOrganizationPerson->updated_at,
                    'person' => $task->assignedOrganizationPerson->Person,
                    'employee' => $task->assignedOrganizationPerson->employee,
                ] : null,
            ];

            return response()->json(['message' => 'Task fetched', 'data' => $formattedData]);
        } catch (\Exception $e) {
            Log::error('Error showing task: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch task'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $task = OrganizationProjectTask::find($id);
            if (!$task)
                return response()->json(['message' => 'Task not found'], 404);

            $data = $request->validate([
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_project_id' => 'nullable|integer|exists:organization_project_projects,organization_project_id',
                'organization_project_milestone_id' => 'nullable|integer|exists:organization_project_milestones,organization_project_milestone_id',
                'organization_project_task_template_id' => 'nullable|integer|exists:organization_project_task_templates,organization_project_task_template_id',
                'organization_project_task_category_id' => 'sometimes|nullable|integer|exists:organization_project_task_categories,organization_project_task_category_id',
                'organization_project_task_subcategory_id' => 'nullable|integer|exists:organization_project_task_subcategories,organization_project_task_subcategory_id',
                'organization_project_team_id' => 'nullable|integer|exists:organization_project_teams,organization_project_team_id',
                'task_title' => 'nullable|string|max:150',
                'parent_task_id' => 'nullable|integer|exists:organization_project_tasks,organization_project_task_id',
                'organization_project_task_type_id' => 'nullable|integer|exists:organization_project_task_types,organization_project_task_type_id',
                'complexity_level' => 'nullable|string|in:Low,Medium,High,Expert',
                'priority' => 'nullable|string|in:Low,Medium,High,Critical',
                'quantity' => 'sometimes|nullable|integer',
                'estimated_minutes' => 'sometimes|nullable|numeric',
                'assigned_employee_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'assigned_date' => 'nullable|date',
                'assigned_time' => ['nullable', 'date_format:H:i:s'],
                'scheduled_date' => 'nullable|date',
                'started_time' => ['nullable', 'date_format:H:i:s'],
                'status' => 'nullable|string|in:Pending,In Progress,In Review,Approved,Rejected,Completed,Blocked',
                'status_remarks' => 'nullable|string'
            ]);

            // Map organization_person_id to assigned_employee_id if provided
            if ($request->filled('organization_person_id') && !$request->filled('assigned_employee_id')) {
                $data['assigned_employee_id'] = $request->organization_person_id;
            }
            // Remove organization_person_id from data array as it's not a fillable field
            unset($data['organization_person_id']);

            // if (isset($request->user_task_title)) {
            //     $task->task_title = $request->user_task_title;

            // }
            $task->update($data);


            // =====================================
            // AUTO UPDATE TIME LOG BASED ON STATUS
            // =====================================
            $nowIST = Carbon::now('Asia/Kolkata');
            $organizationPersonId = $task->assigned_employee_id;

            $openLog = OrganizationTaskTimeLog::where('organization_project_task_id', $task->organization_project_task_id)
                ->whereNull('end_time')
                ->first();

            // ⭐ If status = In Progress → START TimeLog
            if (($data['status'] ?? null) === 'In Progress') {
                if (!$openLog) {
                    OrganizationTaskTimeLog::create([
                        'organization_project_task_id' => $task->organization_project_task_id,
                        'organization_person_id' => $organizationPersonId,
                        'organization_id' => $task->organization_id,
                        'log_date' => $nowIST->toDateString(),
                        'start_time' => $nowIST->format('H:i:s'),
                        'remarks' => $request->status_remarks,
                        'updated_at' => $nowIST
                    ]);
                }
                $task->update([
                    'started_date' => $nowIST->toDateString(),
                    'started_time' => $nowIST->format('H:i:s'),
                    'updated_at' => $nowIST
                ]);
            }

            // ⭐ If status = Paused → PAUSE TimeLog
            if (($data['status'] ?? null) === 'Paused') {
                if ($openLog) {
                    $openLog->update([
                        'end_time' => $nowIST->format('H:i:s'),
                        'remarks' => $request->status_remarks,
                        'updated_at' => $nowIST
                    ]);
                }
            }

            // ⭐ If status = Completed OR In Review OR Approved OR Rejected OR Blocked → STOP TimeLog
            if (in_array(($data['status'] ?? null), ['Completed', 'In Review', 'Approved', 'Rejected', 'Blocked'])) {

                if ($openLog) {
                    $openLog->update([
                        'end_time' => $nowIST->format('H:i:s'),
                        'remarks' => $request->status_remarks,
                        'updated_at' => $nowIST
                    ]);
                }

                $task->update([
                    'ended_date' => $nowIST->toDateString(),
                    'ended_time' => $nowIST->format('H:i:s'),
                    'updated_at' => $nowIST
                ]);
            }


            return response()->json([
                'message' => 'Task updated successfully',
                'data' => $task
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Exception $e) {
            return $e;
            Log::error('Error updating task: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to update task'], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $task = OrganizationProjectTask::find($id);
            if (!$task)
                return response()->json(['message' => 'Task not found'], 404);

            $task->delete();
            return response()->json(['message' => 'Task deleted']);
        } catch (\Exception $e) {
            Log::error('Error deleting task: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to delete task'], 500);
        }
    }

}
