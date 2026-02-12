<?php

namespace App\Http\Controllers\InternController;

use App\Models\InterModel\Interns;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InternController extends Controller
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

                 $interns = Interns::with([
                'address.city',
                'organization',
                'OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                },
                'OrgPersons.Person',
                'Mentor' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                },
                'Mentor.OrgPersons.Person',
                'contact',
                'IntershipType',
                'organizationunit',
                'workshift',
                'Status',
                'Stages',
                'departmentLocation.department',
                'FunctionRole.functionRole'
            ])->where('organization_id', $org_id)->get();

            // $interns = $interns->filter(function ($emp) {
            //     return optional($emp->Status)->internship_status_name !== 'Exited';
            // });

            if ($interns->isEmpty()) {
                return response()->json([
                    'message' => 'Intern not found.'
                ], 404);
            }

            $mappedEmployees = $interns->map(function ($emp) {
                // Get Person data from OrgPersons.Person relationship
                $person = $emp->OrgPersons?->Person;
                $orgPerson = $emp->OrgPersons;
                
                // Get Mentor Person data
                $mentorPerson = $emp->Mentor?->OrgPersons?->Person;

                // Use Person data for personal information (primary source)
                $firstName = $person->first_name ?? '';
                $middleName = $person->middle_name ?? '';
                $lastName = $person->last_name ?? '';
                $fullName = trim("$firstName $middleName $lastName");
                $gender = $person->gender ?? '';
                $dateOfBirth = $person->date_of_birth ?? null;
                $maritalStatus = $person->marital_status ?? '';
                $profileImageUrl = $person->profile_image_url ?? '';
                
                // Use person_code from organization_persons (primary source)
                $internCode = $orgPerson->person_code ?? '';

                $dob = $dateOfBirth ? Carbon::parse($dateOfBirth) : null;
                $internship_start_date = $emp->internship_start_date ? Carbon::parse($emp->internship_start_date) : null;
              $internship_end_date = $emp->internship_end_date
                ? Carbon::parse($emp->internship_end_date)
                : null;


                $internshipDuration = null;
                if ($internship_start_date && $internship_end_date) {
                    $internshipDuration = $internship_start_date->diffInMonths($internship_end_date);
                }

                $age = $dob ? $dob->age : null;
                $workingSince = $internship_start_date ? $internship_start_date->diff(Carbon::now()) : null;
                
                // Get mentor name from Person data (primary source)
                $mentorFirstName = $mentorPerson?->first_name ?? '';
                $mentorMiddleName = $mentorPerson?->middle_name ?? '';
                $mentorLastName = $mentorPerson?->last_name ?? '';
                $mentorName = trim("$mentorFirstName $mentorMiddleName $mentorLastName");
                
                return array_merge([
                    'id' => $emp->organization_person_id ?? '',
                    'Name' => $fullName,
                    'Intern_Code' => $internCode,
                    'Department' => $emp->departmentLocation->first()?->department?->department_name ?? '',
                    'Gender' => $gender,
                    'Date_of_Birth' => $dateOfBirth,
                    'Age' => $age,
                    'Marital_Status' => $maritalStatus,
                    'Date_of_Joining' => $emp->internship_start_date
                        ? Carbon::parse($emp->internship_start_date)->format('d-m-Y')
                        : null,

                    'Internship_End_Date' => $emp->internship_end_date
                        ? Carbon::parse($emp->internship_end_date)->format('d-m-Y')
                        : null,

                        
                         'Internship_Duration_Months' => $internshipDuration,
                    'Working_Since' => $workingSince
                        ? $workingSince->y . ' years ' . $workingSince->m . ' months ' . $workingSince->d . ' days'
                        : null,
                    'Organization_Unit' => $emp->organizationunit->unit_name ?? '',
                    'Internship_Type' => $emp->IntershipType->internship_type_name ?? '',
                    'Internship_Status' => $emp->Status->internship_status_name ?? '',
                     'Functional_Role'=>$emp->FunctionRole->functionRole->functional_role_name ?? '',
                    'Work_Shift' => $emp->workshift->work_shift_name ?? '',
                    'Personal_Email' => $emp->contact->personal_email ?? '',
                    'Personal_Phone_No.' => $emp->contact->personal_phone_number ?? '',
                    'Location' => $emp->address?->city?->city_name ?? '',
                    'Reporting_Manager' => $mentorName,
                    'profile_image_url' => $profileImageUrl,
                    'Stages'=>$emp->Stages->internship_stage_name ?? '',
                  
                  

                ]);
            });

            return response()->json( $mappedEmployees);
                
            }

            $query = Interns::with('Education.degree','Mentor.OrgPersons.Person','OrgPersons.Person', 'Status','Stages')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('internship_type_name', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'intership' => $data,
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
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthorized'
                ], 401);
            }

            $request->merge(['organization_id' => $org_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',

                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'intern_code' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:10',
                    Rule::unique('interns', 'intern_code')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],
                'first_name' => 'nullable|string|max:30',
                'middle_name' => 'nullable|string|max:30',
                'last_name' => 'nullable|string|max:30',
                'date_of_birth' => 'nulllable|date',
                'gender' => 'nullable|in:Male,Female,Other',
                'marital_status' => 'nullable|in:Single,Married,Divorced,Widowed,Separated',
                'profile_image_url' => 'nullable|string|max:255',
                'internship_start_date' => 'nullable|date',
                
                'internship_end_date' => 'nullable|date',
                'stipend_amount' => 'nullable|numeric|between:0,9999999999.99',
                'organization_unit_id' => 'required|integer|exists:organization_units,organization_unit_id',
                'organization_department_location_id' => 'required|integer|exists:organization_department_locations,organization_department_location_id',
                'organization_internship_type_id' => 'required|integer|exists:organization_internship_types,organization_internship_type_id',
                'organization_internship_status_id' => 'required|integer|exists:organization_internship_statuses,organization_internship_status_id',
                'mentor_organization_person_id' => 'required|integer|exists:employees,organization_person_id',
                'organization_user_id' => 'required|integer|exists:organization_users,organization_user_id',

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->all();
            // Ensure organization_person_id is set
            if (!isset($data['organization_person_id'])) {
                return response()->json([
                    'error' => 'organization_person_id is required.'
                ], 422);
            }
            $intership = Interns::create($data);
            return response()->json([
                'message' => 'Organization Inter Successfully.',
                'intership' => $intership
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $organization_person_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_person_id' => $organization_person_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer|exists:interns,organization_person_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            // Load Person data via OrgPersons relationship
            $intership = Interns::with([
                'OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                },
                'OrgPersons.Person',
                'Mentor' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                },
                'Mentor.OrgPersons.Person'
            ])->where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)
                ->first();
                
            if (!$intership) {
                return response()->json([
                    'message' => 'Intern not found.'
                ], 404);
            }
            
            return response()->json([
                'intership' => $intership
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $organization_person_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge([
                'organization_id' => $org_id,
                'organization_person_id' => $organization_person_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer|exists:interns,organization_person_id',
                'first_name' => 'nullable|string|max:30',
                'middle_name' => 'nullable|string|max:30',
                'last_name' => 'nullable|string|max:30',
                'date_of_birth' => 'nulllable|date',
                'gender' => 'nullable|in:Male,Female,Other',
                'marital_status' => 'nullable|in:Single,Married,Divorced,Widowed,Separated',
                'profile_image_url' => 'nullable|string|max:255',
                'internship_start_date' => 'nullable|date',
                'internship_end_date' => 'nullable|date',
                'stipend_amount' => 'nullable|numeric|between:0,9999999999.99',
                'organization_unit_id' => 'required|integer|exists:organization_units,organization_unit_id',
                'organization_department_location_id' => 'required|integer|exists:organization_department_locations,organization_department_location_id',
                'organization_internship_type_id' => 'required|integer|exists:organization_internship_types,organization_internship_type_id',
                'organization_internship_status_id' => 'required|integer|exists:organization_internship_statuses,organization_internship_status_id',
                'mentor_organization_person_id' => 'required|integer|exists:employees,organization_person_id',
                'organization_user_id' => 'required|integer|exists:organization_users,organization_user_id',



            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $intership = Interns::where('organization_person_id', $organization_person_id)->where('organization_id', $org_id)->first();
            if (!$intership) {
                return response()->json(['message' => 'Intern not found.'], 404);
            }
            $intership->update($request->only([
                'organization_id',
                'organization_entity_id',
                'intern_code',
                'first_name',
                'middle_name',
                'last_name',
                'date_of_birth',
                'gender',
                'marital_status',
                'profile_image_url',
                'organization_unit_id',
                'organization_department_location_id',
                'organization_internship_type_id',
                'organization_internship_status_id',
                'internship_start_date',
                'internship_end_date',
                'stipend_amount',
                'mentor_organization_person_id',
                'organization_user_id'
            ]));
            return response()->json([
                'intership' => $intership
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

     public function destroy(Request $request, $org_id, $organization_person_id)
    {
        try {
            DB::beginTransaction(); // ✅ Start transaction at the very top

            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['message' => 'Unauthenticated'], 401);
            }

            // ✅ Validate request data
            $request->merge(['organization_id' => $org_id, 'organization_person_id' => $organization_person_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer|exists:interns,organization_person_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            
            // ✅ Ensure employee belongs to organization
            $intern = Interns::where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)
                ->first();

            if (!$intern) {
                return response()->json(['message' => 'Intern not found in this organization.'], 404);
            }

            // ✅ Define related tables
            $tables = [
                'person_addresses',
                'intern_bank_accounts',
                'person_contacts',
                'person_educations',
                'person_languages',
                'person_family_members',
                'person_medicals',
                'person_experiences',
                'intern_documents',
                'organization_person_attendance_deviation_records',
                'organization_person_attendance_monthly_summaries',
                'organization_person_attendance_overtime_records',
                'organization_person_attendance_records',
                'organization_person_attendance_timelogs',
                'organization_person_leaves',
                'organization_person_leave_balances',
                'organization_person_leave_category_monthly_summaries',
                'organization_person_leave_monthly_summaries',
                'organization_person_leave_type_monthly_summaries',
                'intern_stipends',
                'intern_exit_records',
                'intern_stipend_payments',
                'intern_functional_roles',
            ];

            // ✅ Delete related records
            foreach ($tables as $table) {
                DB::table($table)
                    ->where('organization_id', $org_id)
                    ->where('organization_person_id', $organization_person_id)
                    ->delete();
            }

            // ✅ Delete employee record itself
            $intern->delete();

            DB::commit(); // ✅ Commit all if successful

            return response()->json(['message' => 'Intern deleted successfully'], 200);

        } catch (\Exception $e) {
            DB::rollBack();



            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage(),
            ], 500);
        }
    }



    public function getallFilterInter(Request $request, $org_id)
    {
        try {
            // Main employee data
            $interns = Interns::with([
                'address.city',
                'organization',
                'OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                },
                'OrgPersons.Person',
                'Mentor' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id);
                },
                'Mentor.OrgPersons.Person',
                'contact',
                'IntershipType',
                'organizationunit',
                'workshift',
                'Status',
                'departmentLocation.department',
            ])->where('organization_id', $org_id)
                ->whereHas('Status', function ($query) {
                    $query->where('internship_status_name', '!=', 'Exited');
                })
                ->get();

            if ($interns->isEmpty()) {
                return response()->json([
                    'message' => 'Intern not found.'
                ], 404);
            }

            $mappedEmployees = $interns->map(function ($emp) {
                // Get Person data from OrgPersons.Person relationship
                $person = $emp->OrgPersons?->Person;
                $orgPerson = $emp->OrgPersons;
                
                // Get Mentor Person data
                $mentorPerson = $emp->Mentor?->OrgPersons?->Person;

                // Use Person data for personal information (primary source)
                $firstName = $person->first_name ?? '';
                $middleName = $person->middle_name ?? '';
                $lastName = $person->last_name ?? '';
                $fullName = trim("$firstName $middleName $lastName");
                $gender = $person->gender ?? '';
                $dateOfBirth = $person->date_of_birth ?? null;
                $maritalStatus = $person->marital_status ?? '';
                $profileImageUrl = $person->profile_image_url ?? '';
                
                // Use person_code from organization_persons (primary source)
                $internCode = $orgPerson->person_code ?? '';

                $dob = $dateOfBirth ? Carbon::parse($dateOfBirth) : null;
                $internship_start_date = $emp->internship_start_date ? Carbon::parse($emp->internship_start_date) : null;

                $age = $dob ? $dob->age : null;
                $workingSince = $internship_start_date ? $internship_start_date->diff(Carbon::now()) : null;
                
                // Get mentor name from Person data (primary source)
                $mentorFirstName = $mentorPerson?->first_name ?? '';
                $mentorMiddleName = $mentorPerson?->middle_name ?? '';
                $mentorLastName = $mentorPerson?->last_name ?? '';
                $mentorName = trim("$mentorFirstName $mentorMiddleName $mentorLastName");
                
                return array_merge([
                    'id' => $emp->organization_person_id ?? '',
                    'Intern_Code' => $internCode,
                    'Name' => $fullName,
                    'Department' => $emp->departmentLocation->first()?->department?->department_name ?? '',

                    'Gender' => $gender,
                    'Date_of_Birth' => $dateOfBirth,
                    'Age' => $age,
                    'Marital_Status' => $maritalStatus,
                    'Date_of_Joining' => $emp->internship_start_date
                        ? Carbon::parse($emp->internship_start_date)->format('d-M-Y')
                        : null,
                    'Working_Since' => $workingSince
                        ? $workingSince->y . ' years ' . $workingSince->m . ' months ' . $workingSince->d . ' days'
                        : null,
                    'Organization_Unit' => $emp->organizationunit->unit_name ?? '',
                    'Internship_Type' => $emp->IntershipType->internship_type_name ?? '',
                    'Internship_Status' => $emp->Status->internship_status_name ?? '',
                    'Work_Shift' => $emp->workshift->work_shift_name ?? '',
                    'Personal_Email' => $emp->contact->personal_email ?? '',
                    'Personal_Phone_No.' => $emp->contact->personal_phone_number ?? '',
                    'Location' => $emp->address?->city?->city_name ?? '',
                    'Reporting_Manager' => $mentorName,
                    'profile_image_url' => $profileImageUrl

                ]);
            });

            return response()->json($mappedEmployees);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


}
