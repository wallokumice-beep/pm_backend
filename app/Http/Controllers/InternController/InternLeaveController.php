<?php

namespace App\Http\Controllers\InternController;
use App\Models\PersonModel\OrganizationPersonLeaves;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InternLeaveController extends Controller
{
    public function index(Request $request, $org_id)
    {
        try {
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            if ($request->input('mode') == 1) {
                $leaves = OrganizationPersonLeaves::with([
                     'organizationPerson.Person',
                    'leaveReasonType',
                    'leaveReason', 
                    'leaveType', 
                    'leaveCategory', 
                    'ApprovedBy' => function($q) {
                        $q->with('Person');
                    },
                    'RejectedBy' => function($q) {
                        $q->with('Person');
                    }
                ])->where('organization_id', $org_id)
                ->whereHas('organizationPerson', function($q) {
                    $q->where('person_type_id', 2); // Filter for interns only
                })->get();
                if ($leaves->isEmpty()) {
                    return response()->json([
                        'message' => 'Intern Leaves not found.'
                    ], 404);
                }
                $mappedLeaves = $leaves->map(function ($dep) {
                    $person = $dep->organizationPerson?->Person;
                    $orgPerson = $dep->organizationPerson;
                    
                    $personFirstName = $person?->first_name ?? '';
                    $personMiddleName = $person?->middle_name ?? '';
                    $personLastName = $person?->last_name ?? '';
                    $personName = trim("$personFirstName $personMiddleName $personLastName");
                    
                    $approvedByPerson = $dep->ApprovedBy?->Person;
                    $approvedByFirstName = $approvedByPerson->first_name ?? '';
                    $approvedByMiddleName = $approvedByPerson->middle_name ?? '';
                    $approvedByLastName = $approvedByPerson->last_name ?? '';
                    $approvedByName = trim($approvedByFirstName . ' ' . $approvedByMiddleName . ' ' . $approvedByLastName);
                    
                    $rejectedByPerson = $dep->RejectedBy?->Person;
                    $rejectedByFirstName = $rejectedByPerson->first_name ?? '';
                    $rejectedByMiddleName = $rejectedByPerson->middle_name ?? '';
                    $rejectedByLastName = $rejectedByPerson->last_name ?? '';
                    $rejectedByName = trim($rejectedByFirstName . ' ' . $rejectedByMiddleName . ' ' . $rejectedByLastName);
                    
                    return [
                       'intern_name' => $personName,
                       'intern_code' => $orgPerson->person_code ?? '',
                       'organization_person_leave_id' => $dep->organization_person_leave_id ?? '',
                       'organization_person_id' => $dep->organization_person_id ?? '',
                        'leave_type' => $dep->leaveType->leave_type_name ?? '',
                        'leave_category' => $dep->leaveCategory->leave_category_name ?? '',
                        'leave_reason' => $dep->leaveReason->leave_reason_name ?? '',
                        'leave_duration_type' => $dep->leave_duration_type ?? '',
                        'total_leave_days' => $dep->total_leave_days ?? '',
                        'leave_start_date' => $dep->leave_start_date ?? '',
                        'leave_end_date' => $dep->leave_end_date ?? '',
                        'total_leave_hours' => $dep->total_leave_hours ?? '',
                        'person_remarks' => $dep->person_remarks ?? '',
                        'leave_start_time' => $dep->leave_start_time ?? '',
                        'leave_end_time' => $dep->leave_end_time ?? '',
                        'leave_status' => $dep->leave_status ?? '',
                        'approved_by' => $approvedByName,
                        'approval_date' => $dep->approval_date ?? '',
                        'rejected_by' => $rejectedByName,
                        'rejection_date' => $dep->rejection_date ?? '',
                        'leave_rejection_reason' => $dep->leave_rejection_reason ?? '',
                        'leave_reason_type' => $dep->leaveReason?->leaveReasonType?->leave_reason_type_name ?? '',
                    ];
                });
                return response()->json($mappedLeaves);
            }



            $query = OrganizationPersonLeaves::with([
                'organizationPerson.Person',
                'leaveReason', 
                'leaveType', 
                'leaveCategory', 
                'ApprovedBy' => function($q) {
                    $q->with('Person');
                },
                'RejectedBy' => function($q) {
                    $q->with('Person');
                }
            ])->where('organization_id', $org_id)
            ->whereHas('organizationPerson', function($q) {
                $q->where('person_type_id', 2); // Filter for interns only
            });
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('leave_duration_type', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'internleaves' => $data,

            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $request, $org_id)
    {
        try {
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer|exists:organization_persons,organization_person_id',
                'organization_leave_type_id' => 'nullable|integer|exists:organization_leave_types,organization_leave_type_id',
                'organization_leave_reason_type_id' => 'nullable|integer|exists:organization_leave_reason_types,organization_leave_reason_type_id',
                'organization_leave_category_id' => 'nullable|integer|exists:organization_leave_categories,organization_leave_category_id',
                'organization_leave_reason_id' => 'nullable|integer|exists:organization_leave_reasons,organization_leave_reason_id',
                'leave_duration_type' => 'nullable|in:full_day,half_day,short_leave',
                'total_leave_days' => 'nullable|numeric|min:0',
                'leave_start_date' => 'nullable|date',
                'leave_end_date' => 'nullable|date|after_or_equal:leave_start_date',
                'total_leave_hours' => 'nullable|numeric|min:0',
                'person_remarks' => 'nullable|string|max:512',
                'leave_start_time' => 'nullable|date_format:H:i',
                'leave_end_time' => 'nullable|date_format:H:i',
                'leave_status' => 'nullable|in:Pending,Approved,Rejected',
                'approved_by' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'rejected_by' => 'nullable|integer|exists:organization_persons,organization_person_id',
                'approval_date' => 'nullable|date',
                'rejection_date' => 'nullable|date',
                'supporting_document_url' => 'nullable|url|max:512',
                'leave_rejection_reason' => 'nullable|string|max:512',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            
            // Double-check organization_person_id is present and valid
            if (!$request->has('organization_person_id') || empty($request->organization_person_id)) {
                return response()->json([
                    'error' => 'organization_person_id is missing or empty in request',
                    'request_keys' => array_keys($request->all()),
                    'request_data' => $request->all()
                ], 422);
            }
            
            // Get organization_person_id FIRST and validate it
            $organizationPersonId = $request->input('organization_person_id');
            
            // Validate that organization_person_id is not empty BEFORE casting
            if (empty($organizationPersonId) || !is_numeric($organizationPersonId) || (int)$organizationPersonId <= 0) {
                return response()->json([
                    'error' => 'organization_person_id is required and must be a valid integer',
                    'received_value' => $organizationPersonId,
                    'request_all_keys' => array_keys($request->all()),
                    'request_all' => $request->all()
                ], 422);
            }
            
            // Verify that the organization_person_id belongs to an intern (person_type_id = 2)
            $orgPerson = DB::table('organization_persons')
                ->where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->where('person_type_id', 2) // Filter for interns only
                ->first();
            
            if (!$orgPerson) {
                return response()->json([
                    'error' => 'The provided organization_person_id does not belong to an intern in this organization.',
                    'organization_person_id' => $organizationPersonId
                ], 422);
            }
            
            // Build data array manually to ensure organization_person_id is included
            // Handle both 'intern_remarks' and 'person_remarks' for backward compatibility
            $personRemarks = $request->input('person_remarks') ?: $request->input('intern_remarks');
            
            $data = [
                'organization_person_id' => (int) $organizationPersonId,
                'organization_id' => (int) $org_id,
                'organization_leave_type_id' => $request->input('organization_leave_type_id'),
                'organization_leave_category_id' => $request->input('organization_leave_category_id'),
                'organization_leave_reason_id' => $request->input('organization_leave_reason_id') ?: null,
                'organization_leave_reason_type_id' => $request->input('organization_leave_reason_type_id') ?: null,
                'leave_duration_type' => $request->input('leave_duration_type'),
                'total_leave_days' => $request->input('total_leave_days'),
                'leave_start_date' => $request->input('leave_start_date'),
                'leave_end_date' => $request->input('leave_end_date'),
                'total_leave_hours' => $request->input('total_leave_hours') ?: null,
                'person_remarks' => $personRemarks ?: null,
                'leave_start_time' => $request->input('leave_start_time') ?: null,
                'leave_end_time' => $request->input('leave_end_time') ?: null,
                'leave_status' => $request->input('leave_status'),
                'approved_by' => $request->input('approved_by') ? (int) $request->input('approved_by') : null,
                'approval_date' => $request->input('approval_date') ?: null,
                'rejection_date' => $request->input('rejection_date') ?: null,
                'rejected_by' => $request->input('rejected_by') ? (int) $request->input('rejected_by') : null,
                'supporting_document_url' => $request->input('supporting_document_url') ?: null,
                'leave_rejection_reason' => $request->input('leave_rejection_reason') ?: null,
            ];
            
            // Filter out empty strings but PRESERVE organization_person_id and organization_id
            $filteredData = [];
            foreach ($data as $key => $value) {
                // Always include organization_person_id and organization_id, even if empty
                if ($key === 'organization_person_id' || $key === 'organization_id') {
                    $filteredData[$key] = $value;
                } elseif ($value !== '' && $value !== null) {
                    // For other fields, only include if not empty
                    $filteredData[$key] = $value;
                }
            }
            
            // CRITICAL: Ensure organization_person_id and organization_id are ALWAYS set (override any issues)
            $filteredData['organization_person_id'] = (int) $organizationPersonId;
            $filteredData['organization_id'] = (int) $org_id;
            
            $data = $filteredData;
            
            // Debug logging BEFORE create
            \Log::info('InternLeave Store - BEFORE CREATE:', [
                'organization_person_id_from_request' => $request->organization_person_id,
                'organization_person_id_in_data' => $data['organization_person_id'] ?? 'MISSING',
                'organization_id' => $data['organization_id'] ?? 'MISSING',
                'all_request_data' => $request->all(),
                'data_to_create' => $data,
                'data_keys' => array_keys($data),
                'has_organization_person_id' => isset($data['organization_person_id']),
                'organization_person_id_type' => gettype($data['organization_person_id'] ?? null),
                'organization_person_id_value' => $data['organization_person_id'] ?? 'NULL'
            ]);
            
            // Create the record - use fill() and save() to ensure all attributes are set
            $internleave = new OrganizationPersonLeaves();
            $internleave->fill($data);
            
            // Force set organization_person_id one more time before saving
            $internleave->organization_person_id = (int) $organizationPersonId;
            $internleave->organization_id = (int) $org_id;
            
            \Log::info('InternLeave Store - BEFORE SAVE:', [
                'organization_person_id' => $internleave->organization_person_id,
                'organization_id' => $internleave->organization_id,
                'attributes' => $internleave->getAttributes()
            ]);
            
            $internleave->save();
            
            // Refresh to get the actual saved data
            $internleave->refresh();
            
            // Log after creation
            \Log::info('OrganizationPersonLeave Created (Intern):', [
                'organization_person_leave_id' => $internleave->organization_person_leave_id,
                'organization_person_id' => $internleave->organization_person_id,
                'organization_id' => $internleave->organization_id
            ]);
            
            return response()->json([
                'message' => 'Intern Leave Added Successfully.',
                'internleave' => $internleave->toArray() // Use toArray() to ensure all attributes are included
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $leave_id)
    {
        try {
            $request->merge(['organization_id' => $org_id, 'organization_person_leave_id' => $leave_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_leave_id' => 'required|integer|exists:organization_person_leaves,organization_person_leave_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $internleave = OrganizationPersonLeaves::where('organization_id', $org_id)
                ->where('organization_person_leave_id', $leave_id)
                ->whereHas('organizationPerson', function($q) {
                    $q->where('person_type_id', 2); // Only intern leaves
                })
                ->first();
            
            if (!$internleave) {
                return response()->json(['error' => 'Intern leave not found.'], 404);
            }
            
            $internleave->load('organizationPerson.Person', 'leaveType', 'leaveReason.leaveReasonType', 'leaveCategory', 'ApprovedBy.Person', 'RejectedBy.Person');

            $leaveData = $internleave->toArray();
            $leaveData['leave_start_date'] = $internleave->leave_start_date ? Carbon::parse($internleave->leave_start_date)->format('Y-m-d') : null;
            $leaveData['leave_end_date'] = $internleave->leave_end_date ? Carbon::parse($internleave->leave_end_date)->format('Y-m-d') : null;
            $leaveData['approval_date'] = $internleave->approval_date ? Carbon::parse($internleave->approval_date)->format('Y-m-d') : null;
            $leaveData['rejection_date'] = $internleave->rejection_date ? Carbon::parse($internleave->rejection_date)->format('Y-m-d') : null;

            return response()->json([
                'message' => 'Intern Leave Found',
                'intership' => $leaveData
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $leave_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'intern_leave_id' => $leave_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_leave_id' => 'required|integer|exists:organization_person_leaves,organization_person_leave_id',
                'organization_person_id' => 'nullable|exists:interns,organization_person_id',
                'organization_leave_type_id' => 'sometimes|integer|exists:organization_leave_types,organization_leave_type_id',
                'organization_leave_category_id' => 'nullable|integer|exists:organization_leave_categories,organization_leave_category_id',
                'organization_leave_reason_type_id' => 'nullable|integer|exists:organization_leave_reason_types,organization_leave_reason_type_id',
                'organization_leave_reason_id' => 'sometimes|integer|exists:organization_leave_reasons,organization_leave_reason_id',
                'leave_duration_type' => 'nullable|in:full_day,half_day,short_leave',
                'total_leave_days' => 'nullable|numeric|min:0',
                'leave_start_date' => 'nullable|date',
                'leave_end_date' => 'date|after_or_equal:leave_start_date',
                'total_leave_hours' => 'nullable|numeric|min:0',
                'person_remarks' => 'nullable|string|max:512',
                'leave_start_time' => 'nullable|date_format:H:i:s',
                'leave_end_time' => 'nullable|date_format:H:i:s',
                'leave_status' => 'nullable|in:Pending,Approved,Rejected',
                'approved_by' => 'nullable|integer',
                'approval_date' => 'nullable|date',
                'rejection_date' => 'nullable|date',
                'rejected_by' => 'nullable|integer',
                'supporting_document_url' => 'nullable|url|max:512',
                'leave_rejection_reason' => 'nullable|string|max:512',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            
            $employeeleave = OrganizationPersonLeaves::where('organization_id', $org_id)
                ->where('organization_person_leave_id', $leave_id)
                ->whereHas('organizationPerson', function($q) {
                    $q->where('person_type_id', 2); // Only intern leaves
                })
                ->first();
            
            if (!$employeeleave) {
                return response()->json(['error' => 'Intern leave not found.'], 404);
            }
            
            $employeeleave->update($request->only([
                'leave_duration_type',
                'total_leave_days',
                'leave_start_date',
                'leave_end_date',
                'total_leave_hours',
                'person_remarks',
                'leave_start_time',
                'rejected_by',
                'leave_end_time',
                'leave_status',
                'approved_by',
                'approval_date',
                'supporting_document_url',
                'leave_rejection_reason',
                'organization_person_id',
                'rejection_date',
                'organization_leave_type_id',
                'organization_leave_category_id',
                'organization_leave_reason_id',
                'organization_leave_reason_type_id'
            ]));

            return response()->json([
                'message' => 'Intern Leave Updated Successfully.',
                'intership' => $employeeleave
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $leave_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'organization_person_leave_id' => $leave_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_leave_id' => 'required|integer|exists:organization_person_leaves,organization_person_leave_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            
            // Get the leave record before deleting (observer needs the data)
            $employeeleave = OrganizationPersonLeaves::where('organization_id', $org_id)
                ->where('organization_person_leave_id', $leave_id)
                ->whereHas('organizationPerson', function($q) {
                    $q->where('person_type_id', 2); // Only intern leaves
                })
                ->first();
            
            if (!$employeeleave) {
                return response()->json([
                    'error' => 'Intern leave not found.'
                ], 404);
            }

            // Delete the leave - the observer will automatically:
            // 1. Recalculate the monthly summary (and delete if no leaves remain)
            // 2. Update the leave balance
            $employeeleave->delete();
            
            return response()->json([
                'message' => 'Intern Leave Deleted Successfully'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    // public function AllLeaves(Request $request, $org_id)
    // {
    //     try {
    //         $request->merge(['organization_id' => $org_id]);
    //         $validator = Validator::make($request->all(), [
    //             'organization_id' => 'required|integer|exists:organizations,organization_id',
    //         ]);
    //         if ($validator->fails()) {
    //             return response()->json(['errors' => $validator->errors()], 422);
    //         }
    //         $query = EmployeeLeaves::with('employee.designation', 'leaveReason', 'leaveType', 'leaveCategory', 'ApprovedBy', 'RejectedBy')->where('organization_id', $org_id);
    //         $per = $request->input('per_page', 100);
    //         $search = $request->input('search');
    //         if ($search) {
    //             $query->where(function ($q) use ($search) {
    //                 $q->where('leave_duration_type', 'like', "%{$search}%");
    //             });
    //         }
    //         $data = $query->orderBy('created_at', 'desc')->paginate($per);
    //         return response()->json([$data]);
    //     } catch (\Exception $e) {
    //         return response()->json([
    //             'error' => 'Something went wrong. Please try again later.',
    //             'details' => $e->getMessage()
    //         ], 500);
    //     }
    // }

}




