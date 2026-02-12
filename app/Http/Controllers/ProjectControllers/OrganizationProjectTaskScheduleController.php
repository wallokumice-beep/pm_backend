<?php
namespace App\Http\Controllers\ProjectControllers;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\OrganizationUser;
use App\Models\PersonModel\OrganizationPerson;
use App\Models\ProjectModels\OrganizationProjectTaskSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class OrganizationProjectTaskScheduleController extends Controller
{
    /**
     * Display a listing of the schedules.
     */
    public function index(Request $request)
    {
        try {
            $perPage = $request->get('per_page', 10);
            $page = (int)$request->get('page', 1);
            $organizationId = $request->get('organization_id');
            $organizationProjectTaskId = $request->get('organization_project_task_id');
            $personTypeId = $request->get('person_type_id');
            $mode = $request->get('mode');
            $organizationPersonIds = $request->get('organization_person_ids');

            $query = OrganizationProjectTaskSchedule::with(['task', 'organizationPerson.Person', 'organizationPerson.employee']);

            if (!empty($organizationId)) {
                $query->where('organization_id', $organizationId);
            }

            if (!empty($organizationProjectTaskId)) {
                $query->where('organization_project_task_id', $organizationProjectTaskId);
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

            // If perPage = all → get all records
            if ($perPage == 'all') {
                $taskSchedule = $query->get();

                if ($mode == 1 || $mode == 3) {
                    $taskSchedule = $taskSchedule->map(function ($tr) use ($mode) {

                        // Get person through organization_person
                        $orgPerson = $tr->organizationPerson;
                        $person = $orgPerson ? $orgPerson->Person : null;
                        $employee = $orgPerson && $orgPerson->employee ? $orgPerson->employee : null;
                        $taskEmployee = $person && $employee
                            ? $person->first_name . ' ' . $person->last_name .
                              ' (' . $employee->employee_code . ')'
                            : ($person ? $person->first_name . ' ' . $person->last_name : "-");

                        $dd = [
                            'task' => $tr->task->task_title ?? "-",
                            'employee' => $taskEmployee,
                            'scheduled_date' => $tr->scheduled_date ? $tr->scheduled_date->format("Y-m-d") : "-",
                            'scheduled_time' => $tr->scheduled_time ? $tr->scheduled_time->format("H:i") : "-",
                            'allocated_minutes' => $tr->allocated_minutes ?? "-",
                            'allocated_hours_format' => $tr->allocated_minutes
                                ? floor($tr->allocated_minutes / 60) . " hrs "
                                    . ($tr->allocated_minutes % 60) . " mins"
                                : "-",
                            'is_reassigned' => $tr->is_reassigned ?? "-",
                            'task_status' => $tr->task_status ?? "-",
                            'status_remarks' => $tr->status_remarks ?? "-",
                            // ✅ Include organizationPerson for frontend filtering
                            'organizationPerson' => $orgPerson ? [
                                'organization_person_id' => $orgPerson->organization_person_id,
                                'person_type_id' => $orgPerson->person_type_id,
                            ] : null,
                        ];

                        if ($mode == 3) {
                            $dd["organization_project_task_schedule_id"] = $tr->organization_project_task_schedule_id;
                        }

                        return $dd;
                    });
                }
            } else {
                $taskSchedule = $query->paginate((int)$perPage, ['*'], 'page', (int)$page);
            }

            return response()->json([
                'success' => true,
                'message' => 'Project Task Schedules fetched successfully',
                'data' => $taskSchedule
            ]);

        } catch (\Exception $e) {
            \Log::error('Error fetching task schedules: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch schedules'
            ], 500);
        }
    }


    /**
     * Store a newly created schedule.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'organization_project_task_id' => 'required|integer|exists:organization_project_tasks,organization_project_task_id',
            'organization_id' => 'required|integer|exists:organizations,organization_id',
            'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
            'scheduled_date' => 'nullable|date',
            'scheduled_time' => 'nullable|date_format:H:i',
            'organization_person_id' => 'nullable|integer|exists:organization_persons,organization_person_id',
            'allocated_minutes' => 'nullable|integer|min:0',
            'is_reassigned' => 'nullable|boolean',
            'task_status' => 'nullable|in:Pending,In Progress,In Review,Approved,Rejected,Completed,Blocked',
            'status_remarks' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $data = $request->all();
            
            $schedule = OrganizationProjectTaskSchedule::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Schedule created successfully.',
                'data' => $schedule,
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create schedule.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    /**
     * Display the specified schedule.
     */
    public function show($id)
    {
        try {
            $schedule = OrganizationProjectTaskSchedule::with(['task', 'organizationPerson.Person', 'organizationPerson.employee'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $schedule,
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Schedule not found.',
            ], 404);
        }
    }


    /**
     * Update a schedule.
     */
    public function update(Request $request, $id)
    {
        try {
            $schedule = OrganizationProjectTaskSchedule::findOrFail($id);

            $validator = Validator::make($request->all(), [
                'organization_project_task_id' => 'sometimes|integer|exists:organization_project_tasks,organization_project_task_id',
                'organization_id' => 'sometimes|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'sometimes|nullable|integer|exists:organization_entities,organization_entity_id',
                'scheduled_date' => 'sometimes|date',
                'scheduled_time' => 'sometimes|date_format:H:i',
                'organization_person_id' => 'sometimes|integer|exists:organization_persons,organization_person_id|nullable',
                'allocated_minutes' => 'sometimes|integer|min:0',
                'is_reassigned' => 'sometimes|boolean',
                'task_status' => 'sometimes|in:Pending,In Progress,In Review,Approved,Rejected,Completed,Blocked',
                'status_remarks' => 'sometimes|string|nullable'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors(),
                ], 422);
            }

            $data = $request->all();
            
            $schedule->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Schedule updated successfully.',
                'data' => $schedule,
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Schedule not found.',
            ], 404);
        }
    }


    /**
     * Delete a schedule.
     */
    public function destroy($id)
    {
        try {
            $schedule = OrganizationProjectTaskSchedule::findOrFail($id);
            $schedule->delete();

            return response()->json([
                'success' => true,
                'message' => 'Schedule deleted successfully.',
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Schedule not found.',
            ], 404);
        }
    }
}
 
