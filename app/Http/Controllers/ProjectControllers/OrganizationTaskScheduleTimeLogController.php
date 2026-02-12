<?php

namespace App\Http\Controllers\ProjectControllers;

use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\OrganizationUser;
use App\Models\PersonModel\OrganizationPerson;
use App\Models\ProjectModels\OrganizationTaskScheduleTimeLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\ProjectModels\OrganizationTaskTimeLog;

class OrganizationTaskScheduleTimeLogController extends Controller
{
    public function index(Request $request)
    {

        try {
            $perPage = $request->get('per_page', 10); // Keep as string for "all" comparison
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $mode = $request->get('mode');
            $organizationId = $request->get('organization_id');
            $personTypeId = $request->get('person_type_id');
            $organizationPersonIds = $request->get('organization_person_ids');

            $query = OrganizationTaskScheduleTimeLog::with(['taskSchedule.task', 'organizationPerson.Person', 'taskType']);

            // Filter by organization_id
            if (!empty($organizationId)) {
                $query->where('organization_id', $organizationId);
            }

            // Filter by person_type_id when provided (for filtering Employee vs Intern)
            if (!empty($personTypeId)) {
                $query->whereHas('organizationPerson', function ($q) use ($personTypeId) {
                    $q->where('person_type_id', $personTypeId);
                });
            }
            
            // Always exclude exited employees and interns
            $query->whereHas('organizationPerson', function ($q) use ($organizationId, $personTypeId) {
                $q->where(function ($personTypeQuery) use ($organizationId, $personTypeId) {
                    // Filter employees (person_type_id = 1) - exclude if status is 'Exited'
                    if (empty($personTypeId) || $personTypeId == 1) {
                        $personTypeQuery->where(function ($empQuery) use ($organizationId) {
                            $empQuery->where('person_type_id', 1)
                                ->where(function ($eStatusQuery) use ($organizationId) {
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
                    $query->whereIn('organization_person_id', $ids);
                }
            }

            // Search filter
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('hours_logged', 'like', '%' . $search . '%')
                        ->orWhere('remarks', 'like', '%' . $search . '%');
                });
            }


            if ($perPage == 'all') {
                $timelog = $query->get();

                // MODE = 1 → MAP CUSTOM DATA
                if ($mode == 1 || $mode == 3) {

                    $timelog = $timelog->map(function ($tl) use ($mode) {

                        // Get person through organization_person
                        $orgPerson = $tl->organizationPerson;
                        $person = $orgPerson ? $orgPerson->Person : null;
                        $personCode = $orgPerson ? $orgPerson->person_code : null;
                        
                        $taskEmployee = $person && $personCode
                            ? $person->first_name . ' ' .
                            ($person->last_name ?? '') . ' (' .
                            $personCode . ')'
                            : ($person ? ($person->first_name ?? '') . ' ' . ($person->last_name ?? '') : null);

                        $dd = [
                              'task' => $tl->taskSchedule?->task?->task_title ?? "-",
    'scheudle_date' => $tl->taskSchedule?->scheduled_date
        ? $tl->taskSchedule->scheduled_date->format('d/m/Y')
        : "-",
    'employee' => $taskEmployee ?? "-",
    'log_date' => $tl->log_date
        ? Carbon::parse($tl->log_date)->format('d/m/Y')
        : "-",
                            'total_minutes' => $tl->total_minutes ?? "-",
                            'start_time' => $tl->start_time ?? "-",
                            'end_time' => $tl->end_time ?? "-",
                            'task_type' => $tl->taskType->task_type_name ?? "-",
                            'remarks' => $tl->remarks ?? "-"

                        ];


                        if ($mode == 3) {
                            $dd["organization_project_task_schedule_time_log_id"] = $tl->organization_project_task_schedule_time_log_id;
                        }

                        return $dd;

                    });
                }

            } else {
                // Pagination
                $timelog = $query->paginate((int) $perPage, ['*'], 'page', (int) $page);
            }


            // // Handle pagination or return all
            // $timelog = ($perPage === 'all')
            //     ? $query->get()
            //     : $query->paginate((int) $perPage, ['*'], 'page', $page);

            return response()->json([
                'message' => 'Task TimeLog fetched successfully',
                'data' => $timelog
            ]);
        } catch (\Exception $e) {
            return $e;
            \Log::error('Error fetching Task TimeLog: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch Task TimeLog'], 500);
        }
    }

    public function store(Request $request)
    {

        try {
            $data = $request->validate([
                'organization_project_task_schedule_id' => 'required|integer|exists:organization_project_task_schedules,organization_project_task_schedule_id',
                'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_project_task_type_id' => 'sometimes|nullable|integer|exists:organization_project_task_types,organization_project_task_type_id',
                'log_date' => 'nullable|date',
              'start_time' => 'nullable|date_format:H:i',
               'end_time'   => 'nullable|date_format:H:i',
                // 'total_minutes' => 'nullable|integer',
                'remarks' => 'nullable|string',
            ]);

            $log = OrganizationTaskScheduleTimeLog::create($data);
            return response()->json(['message' => 'Time log created', 'data' => $log], 201);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Exception $e) {
            return $e;
            Log::error('Error creating Task Logs: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to create Task Logs'], 500);
        }
    }

    public function show($id)
    {
        try {
            $log = OrganizationTaskScheduleTimeLog::with(['taskSchedule.task', 'organizationPerson.Person', 'taskType'])->find($id);
            if (!$log)
                return response()->json(['message' => 'Time log not found'], 404);

            // Format employee/intern data using organizationPerson
            $orgPerson = $log->organizationPerson;
            $person = $orgPerson ? $orgPerson->Person : null;
            $personCode = $orgPerson ? $orgPerson->person_code : null;
            
            $taskEmployee = $person && $personCode
                ? ($person->first_name ?? '') . ' ' .
                ($person->last_name ?? '') . ' (' .
                $personCode . ')'
                : ($person ? ($person->first_name ?? '') . ' ' . ($person->last_name ?? '') : null);

            // Add formatted employee to the response
            $log->formatted_employee = $taskEmployee ?? "-";

            return response()->json(['message' => 'Time log fetched', 'data' => $log]);
        } catch (\Exception $e) {
            Log::error('Time log show error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch time log'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $log = OrganizationTaskScheduleTimeLog::find($id);
            if (!$log)
                return response()->json(['message' => 'Time log not found'], 404);

            $data = $request->validate([
                'organization_project_task_schedule_id' => 'sometimes|integer|exists:organization_project_task_schedules,organization_project_task_schedule_id',
                'organization_id' => 'sometimes|integer|exists:organizations,organization_id',
                'organization_person_id' => 'sometimes|integer|exists:organization_persons,organization_person_id',
                'organization_project_task_type_id' => 'sometimes|nullable|integer|exists:organization_project_task_types,organization_project_task_type_id',
                'log_date' => 'sometimes|date',
 'start_time' => 'nullable|date_format:H:i',
'end_time'   => 'nullable|date_format:H:i',

                // 'total_minutes' => 'nullable|integer',
                'remarks' => 'nullable|string',
            ]);

            $log->update($data);
            
            // Reload relationships after update
            $log->load(['taskSchedule.task', 'organizationPerson.Person', 'taskType']);
            
            // Format employee/intern data using organizationPerson
            $orgPerson = $log->organizationPerson;
            $person = $orgPerson ? $orgPerson->Person : null;
            $personCode = $orgPerson ? $orgPerson->person_code : null;
            
            $taskEmployee = $person && $personCode
                ? ($person->first_name ?? '') . ' ' .
                ($person->last_name ?? '') . ' (' .
                $personCode . ')'
                : ($person ? ($person->first_name ?? '') . ' ' . ($person->last_name ?? '') : null);

            // Add formatted employee to the response
            $log->formatted_employee = $taskEmployee ?? "-";
            
            return response()->json(['message' => 'Time log updated', 'data' => $log]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $ve->errors()
            ], 422);
        } catch (\Exception $e) {
            return $e;
            Log::error('Error updating Time Log: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to update Time Log'], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $log = OrganizationTaskScheduleTimeLog::find($id);
            if (!$log)
                return response()->json(['message' => 'Time log not found'], 404);

            $log->delete();
            return response()->json(['message' => 'Time log deleted']);
        } catch (\Exception $e) {
            Log::error('Time log destroy error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to delete time log'], 500);
        }
    }
}
