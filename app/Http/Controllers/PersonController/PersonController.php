<?php

namespace App\Http\Controllers\PersonController;

use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\PersonModel\OrganizationPerson;
use App\Models\PersonModel\Person;
use App\Models\EmployeesModel\Employees;
use App\Models\InterModel\Interns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PersonController extends Controller
{


    public function index(Request $request)
    {
        try {
            $persons = Person::all();
            return response()->json([
                'message' => 'Persons data',
                'persons' => $persons
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }



    public function store(Request $request)
    {
        try {
            DB::beginTransaction(); // START TRANSACTION

            // Validate person + organization person inputs
            $validator = Validator::make($request->all(), [
                // Person fields
                'first_name' => 'required|string|max:30',
                'middle_name' => 'nullable|string|max:30',
                'last_name' => 'required|string|max:30',
                'date_of_birth' => 'required|date',
                'gender' => 'required|in:Male,Female,Other',
                'marital_status' => 'required|in:Single,Married,Divorced,Widowed,Separated',

                // Organization person fields
                'organization_id' => 'required|integer',
                'organization_entity_id' => 'required|integer',
                'person_type_id' => 'required|integer',
                'person_code' => 'required|string|max:10',
                'organization_join_date' => 'nullable|date',
                'organization_exit_date' => 'nullable|date',
                'organization_user_id' => 'nullable|integer',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $data = $request->all();

            $data['full_name'] = trim(
                $data['first_name'] . ' ' .
                    ($data['middle_name'] ?? '') . ' ' .
                    $data['last_name']
            );

            if ($request->hasFile('profile_image_url') && $request->file('profile_image_url')->isValid()) {
                $file = $request->file('profile_image_url');
                $path = $file->store('employees', 'public');
                $data['profile_image_url'] = $path; 
            } else {
                $data['profile_image_url'] = null;
            }


            $person = Person::create([
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'full_name' => $data['full_name'],
                'date_of_birth' => $data['date_of_birth'],
                'gender' => $data['gender'],
                'marital_status' => $data['marital_status'],
                'profile_image_url' => $data['profile_image_url'] ?? null,
            ]);

            OrganizationPerson::create([
                'person_id' => $person->person_id,
                'organization_id' => $data['organization_id'],
                'organization_entity_id' => $data['organization_entity_id'],
                'person_type_id' => $data['person_type_id'],
                'person_code' => $data['person_code'],
                'organization_join_date' => $data['organization_join_date'] ?? null,
                'organization_exit_date' => $data['organization_exit_date'] ?? null,
                'is_active' => 1,
                'organization_user_id' => $data['organization_user_id'] ?? null,
            ]);

            DB::commit(); 

            return response()->json([
                'message' => 'Person & Organization Person Added Successfully.'
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack(); 
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function getPersonOfOrg(Request $request)
    {
        try {
            $organization_id = $request->organization_id;
            $request->validate([
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            $persons = Person::where('organization_id', $request->organization_id)->get();
            return response()->json([
                'message' => 'Persons data',
                'persons' => $persons
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get all persons data for an organization (org_id in URL path).
     * Returns each person with organization_person_id so frontend can filter by reporting_manager_employees.
     * Excludes employees with 'Exited' employment status and interns with 'Exited' internship status.
     * GET api/organizations/{org_id}/persons-data-all
     */
    public function getPersonOfOrgAll(Request $request, $org_id)
    {
        try {
            $organizationId = (int) $org_id;
            $request->merge(['organization_id' => $organizationId]);
            $request->validate([
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            
            // Get all organization persons with their Person data
            $orgPersons = OrganizationPerson::where('organization_id', $organizationId)
                ->with('Person')
                ->get();
            

                if(isset($request->person_type_id)){

                    $orgPersons = $orgPersons->where('person_type_id', $request->person_type_id);


                    $persons = $orgPersons->map(function ($op) {
                        $person = $op->Person;
                        $arr = $person ? $person->toArray() : [];
                        $arr['organization_person_id'] = $op->organization_person_id;
                        $arr['organization_person'] = [
                            'organization_person_id' => $op->organization_person_id,
                            'person_type_id' => $op->person_type_id,
                            'person_code' => $op->person_code,
                            'full_name' => $op->Person->first_name . ' ' . $op->Person->middle_name . ' ' . $op->Person->last_name,
                        ];
                        return $arr;
                    });

                    return response()->json([
                        'message' => 'Persons data',
                        'persons' => $persons->values()
                    ], 200);
                }
                else{
                                       // Filter out exited employees and interns
            $filteredOrgPersons = $orgPersons->filter(function ($op) use ($organizationId) {
                // For employees (person_type_id = 1), check employment status
                if ($op->person_type_id == 1) {
                    $employee = Employees::where('organization_person_id', $op->organization_person_id)
                        ->where('organization_id', $organizationId)
                        ->with('employmentsatus')
                        ->first();
                    
                    if ($employee) {
                        // Include if status is NULL OR status name is NOT 'Exited'
                        if ($employee->organization_employment_status_id === null) {
                            return true;
                        }
                        if ($employee->employmentsatus && $employee->employmentsatus->employment_status_name !== 'Exited') {
                            return true;
                        }
                        return false; // Exclude if status is 'Exited'
                    }
                    return true; // Include if employee record not found
                }
                
                // For interns (person_type_id = 2), check internship status
                if ($op->person_type_id == 2) {
                    $intern = Interns::where('organization_person_id', $op->organization_person_id)
                        ->where('organization_id', $organizationId)
                        ->with('Status')
                        ->first();
                    
                    if ($intern) {
                        // Include if status is NULL OR status name is NOT 'Exited'
                        if ($intern->organization_internship_status_id === null) {
                            return true;
                        }
                        if ($intern->Status && $intern->Status->internship_status_name !== 'Exited') {
                            return true;
                        }
                        return false; // Exclude if status is 'Exited'
                    }
                    return true; // Include if intern record not found
                }
                
                // Include other person types (if any)
                return true;
            });
            
            $persons = $filteredOrgPersons->map(function ($op) {
                $person = $op->Person;
                $arr = $person ? $person->toArray() : [];
                $arr['organization_person_id'] = $op->organization_person_id;
                $arr['organization_person'] = [
                    'organization_person_id' => $op->organization_person_id,
                    'person_type_id' => $op->person_type_id,
                    'person_code' => $op->person_code,
                    'full_name' => $op->Person->first_name . ' ' . $op->Person->middle_name . ' ' . $op->Person->last_name,
                ];
                return $arr;
            });
            
            return response()->json([
                'message' => 'Persons data',
                'persons' => $persons->values()
            ], 200);
                }


        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


   
}
