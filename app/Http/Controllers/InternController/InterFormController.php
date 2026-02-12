<?php

namespace App\Http\Controllers\InternController;
use App\Models\EmployeesModel\EmployeeDocumentSectionLink;
use App\Models\InterModel\InternAddress;
use App\Models\InterModel\InternBankAccount;
use App\Models\InterModel\InternContact;
use App\Models\InterModel\InternDocument;
use App\Models\InterModel\InternEducation;
use App\Models\InterModel\InternExperience;
use App\Models\InterModel\InternFamilyMember;
use App\Models\InterModel\InternLanguages;
use App\Models\InterModel\InternMedical;
use App\Models\InterModel\Interns;
use App\Models\PersonModel\Person;
use App\Models\PersonModel\OrganizationPerson;
use App\Models\PersonModel\PersonType;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;


class InterFormController extends Controller
{

    private function getValidationRules($section)
    {
        switch ($section) {
            case 'education':
                return [
                    'organization_education_level_id' => 'sometimes|integer|exists:organization_education_levels,organization_education_level_id',
                    'organization_education_degree_id' => 'nullable|integer|exists:organization_education_degrees,organization_education_degree_id',
                    'organization_education_stream_id' => 'nullable|integer|exists:organization_education_streams,organization_education_stream_id',
                    'organization_education_level_degree_stream_id' => 'nullable|integer',
                    'institute_name' => 'sometimes|string|max:100',
                    'board_university_name' => 'nullable|string|max:100',
                    'marks_percentage' => 'nullable|numeric|min:0|max:100',
                    'year_of_passing' => 'nullable|digits:4',
                    'is_pursuing' => 'nullable|boolean',
                ];

            case 'language':
                return [
                    'language_id' => 'sometimes|integer|exists:organization_languages,organization_language_id',
                    'can_read' => 'sometimes|boolean',
                    'can_write' => 'sometimes|boolean',
                    'can_speak' => 'sometimes|boolean',
                    'is_native' => 'nullable|boolean',
                    'description' => 'nullable|string|max:255',
                ];

            case 'family':
                return [
                    'name' => 'sometimes|string|max:100',
                    'relationship' => 'sometimes|string|max:50',
                    'phone' => 'nullable|string|max:20',
                    'date_of_birth' => 'nullable|date|before:today',
                    'email' => 'nullable|email|max:100',
                    'gender' => 'nullable|String|max:100',
                    'is_dependent' => 'nullable|boolean',
                ];

            case 'address':
                return [
                 
                    'address_line1' => 'nullable|string|max:255',
                    'address_line2' => 'nullable|string|max:255',
                    'address_line3' => 'nullable|string|max:255',
                    'general_city_id' => 'sometimes|integer|exists:general_cities,general_city_id',
                    'postal_code' => 'sometimes|string|max:10',

                ];

            case 'contact':
                return [
                    'personal_phone_number' => 'sometimes|string|max:15',
                    'alternate_personal_phone_number' => 'nullable|string|max:15',
                    'personal_email' => 'sometimes|email|max:100',
                    'emergency_person_name_1' => 'nullable|string|max:100',
                    'emergency_person_relation_1' => 'nullable|string|max:255',
                    'emergency_person_phone_number_1' => 'nullable|string|max:15',
                 
                ];

            case 'experience':
                return [
                    'organization_name' => 'sometimes|string|max:100',
                    'work_title' => 'nullable|string|max:100',
                    'work_mode' => 'nullable|string|max:100',
                    'experience_type' => 'nullable|string|max:50',
                    'compensation_status' => 'nullable|string|max:50',
                    'compensation_amount'=>'nullable|numeric',
                    'general_industry_id' => 'nullable|integer|exists:general_industries,general_industry_id',
                    'start_date' => 'sometimes|date',
                    'end_date' => 'nullable|date|after_or_equal:start_date',
                    'currency_code' => 'nullable|string|max:10',
                    'location' => 'nullable|string|max:100',
                    'reporting_manager_name' => 'nullable|string|max:100',
                    'reporting_manager_contact' => 'nullable|string|max:20',
                    'description' => 'nullable|string|max:500',
                    'is_verified' => 'nullable|boolean',
                    'verified_by' => 'nullable|string|max:100',
                    'verification_date' => 'nullable|date',
                    'verification_notes' => 'nullable|string|max:500',
                ];

            case 'medical':
                return [
                    'blood_group' => 'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-,Unknown',
                    'allergies' => 'nullable|string|max:255',
                    'diseases' => 'nullable|string|max:255',
                    'disability_status' => 'nullable|string|max:100',
                    'disability_description' => 'nullable|string|max:255',
                    'is_fit_for_duty' => 'nullable|boolean',
                    'last_health_check_date' => 'nullable|date',
                    'medical_notes' => 'nullable|string|max:500',
                ];


            case 'payment_method':
                return [
                    'account_holder_name' => 'nullable|string|max:100',
                    'bank_name' => 'nullable|string|max:100',
                    'branch_name' => 'nullable|string|max:100',
                    'ifsc_code' => 'nullable|string|max:20',
                    'swift_code' => 'nullable|string|max:20',
                    'iban_number' => 'nullable|string|max:50',
                    'account_number' => 'nullable|string|max:30',
                    // 'account_type' => 'nullable|string|max:20',
                    'is_primary' => 'nullable|boolean',
                    'upi_id' => 'nullable|string|max:255',
                    'wallet_id' => 'nullable|string|max:100',
                 
                   
                ];

            case 'document':
                return [
                    'intern_document_type_id' => 'nullable|integer|exists:employee_document_types,employee_document_type_id',
                    'document_name' => 'nullable|string|max:100',
                    // 'document_url' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
                    'organization_employee_profile_section_id' => 'nullable|array',
                    'organization_employee_profile_section_id.*' => 'integer',
                    'organization_entity_id' => 'nullable|integer',


                ];

            default:
                return [];
        }
    }
  

    // for online upload 


   
    // for online upload 
    // public function store1(Request $request, $org_id)
    // {
    //     try {


    //         $user = Auth::guard('applicationusers')->user();
    //         $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

    //         if (!in_array($org_id, $organizationIds)) {
    //             return response()->json(['message' => 'Unauthenticated'], 401);
    //         }

    //         // ONLINE MODE: Check for organization_person_id instead of intern_id
    //         $isUpdate = $request->has('organization_person_id') && !empty($request->organization_person_id);

    //         // Validation rules
    //         $coreValidation = Validator::make($request->all(), [
    //             'intern_code' => [
    //                 $isUpdate ? 'sometimes' : 'required',
    //                 'string',
    //                 'max:10',
    //                 Rule::unique('interns')->where(fn($q) => $q->where('organization_id', $org_id))
    //                     ->ignore($request->organization_person_id, 'organization_person_id')
    //             ],
    //             'first_name' => $isUpdate ? 'sometimes|string|max:30' : 'required|string|max:30',
    //             'middle_name' => 'nullable|string|max:30',
    //             'last_name' => 'nullable|string|max:30',
    //             'date_of_birth' => 'nullable|date|before:today',
    //             'gender' => 'nullable|in:Male,Female,Other',
    //             'marital_status' => 'nullable|in:Single,Married,Divorced,Widowed',
    //             'organization_unit_id' => 'nullable|integer|exists:organization_units,organization_unit_id',
    //             // 'organization_designation_id' => 'nullable|integer|exists:organization_designations,organization_designation_id',
    //             'organization_internship_type_id' => 'nullable|integer|exists:organization_internship_types,organization_internship_type_id',
    //             'organization_department_location_id' => 'nullable|integer|exists:organization_department_locations,organization_department_location_id',
    //             'organization_internship_status_id' => 'nullable|integer|exists:organization_internship_statuses,organization_internship_status_id',
    //              'organization_work_shift_id'=>'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
                  
    //             'organization_internship_stage_id' => 'nullable|integer|exists:organization_internship_stages,organization_internship_stage_id',
    //             'internship_start_date' => 'nullable|date',
    //             'internship_end_date' => 'nullable|date|after_or_equal:internship_start_date',
    //             // ONLINE MODE: Frontend sends organization_person_id for mentor, stored as mentor_organization_person_id
    //             'mentor_organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
    //             'organization_user_id' => 'nullable|integer|exists:organization_users,organization_user_id',
    //               'is_paid'=>'nullable|boolean',
    //         ]);

    //         if ($coreValidation->fails()) {
    //             return response()->json(['errors' => $coreValidation->errors(), 'section' => 'intern'], 422);
    //         }

    //         if ($isUpdate) {
    //             // UPDATE - ONLINE MODE: Find intern by organization_person_id
    //             // Frontend sends organization_person_id, so we need to find the intern by organization_person_id
    //             $intern = Interns::with('OrgPersons.Person')->where('organization_id', $org_id)
    //                 ->where('organization_person_id', $request->organization_person_id)
    //                 ->first();

    //             if (!$intern) {
    //                 return response()->json(['message' => 'Intern not found.'], 404);
    //             }

    //             // ONLINE MODE: Update Person table with personal data (first_name, last_name, etc.)
    //             // Personal information is stored in the persons table, accessed via organization_persons
    //             if ($intern->OrgPersons && $intern->OrgPersons->Person) {
    //                 $person = $intern->OrgPersons->Person;
                    
    //                 $personData = [
    //                     'first_name' => $request->first_name ?? $person->first_name,
    //                     'middle_name' => $request->middle_name ?? $person->middle_name,
    //                     'last_name' => $request->last_name ?? $person->last_name,
    //                     'name' => $request->name ?? $person->name,
    //                     'date_of_birth' => $request->date_of_birth ?? $person->date_of_birth,
    //                     'gender' => $request->gender ?? $person->gender,
    //                     'marital_status' => $request->marital_status ?? $person->marital_status,
    //                 ];

    //                 // Handle profile image upload - stored in persons table
    //                 if ($request->hasFile('profile_image_url')) {
    //                     $file = $request->file('profile_image_url');
    //                     if ($file->isValid()) {
    //                         // Delete old file if it exists
    //                         if ($person->profile_image_url) {
    //                             Storage::disk('public')->delete($person->profile_image_url);
    //                         }
    //                         $path = $file->store('persons', 'public');
    //                         $personData['profile_image_url'] = $path;
    //                     } else {
    //                         return response()->json(['error' => 'Uploaded profile image file is invalid.'], 400);
    //                     }
    //                 } else {
    //                     if ($request->has('profile_image_url') && $request->profile_image_url == '') {
    //                         // Delete old file if exists
    //                         if ($person->profile_image_url) {
    //                             Storage::disk('public')->delete($person->profile_image_url);
    //                         }
    //                         $personData['profile_image_url'] = null;
    //                     }
    //                 }

    //                 $person->update($personData);
    //             }

    //             // ONLINE MODE: Update OrganizationPerson table with organization-specific data
    //             // Organization-specific info like person_code and join_date are stored in organization_persons table
    //             if ($intern->OrgPersons) {
    //                 $orgPersonData = [];
                    
    //                 if ($request->has('intern_code')) {
    //                     $orgPersonData['person_code'] = $request->intern_code;
    //                 }
                    
    //                 if ($request->has('internship_start_date')) {
    //                     $orgPersonData['organization_join_date'] = $request->internship_start_date;
    //                 }
                    
    //                 if (!empty($orgPersonData)) {
    //                     $intern->OrgPersons->update($orgPersonData);
    //                 }
    //             }

    //             // Update only non-personal data in interns table
    //             $internData = $request->except([
    //                 'profile_image_url', 
    //                 'organization_person_id',
    //                 'first_name',
    //                 'middle_name',
    //                 'last_name',
    //                 'name',
    //                 'date_of_birth',
    //                 'gender',
    //                 'marital_status',
    //                 'intern_code' // This is now person_code in organization_persons
    //             ]);

    //             $intern->fill($internData);
    //             $intern->save();


    //             // Handle Intern Documents - UPDATE section
    //             // ONLINE MODE: Use organization_person_id instead of intern_id
    //             if ($request->has('document')) {
    //                 foreach ($request->document as $index => $doc) {
    //                     $doc['organization_id'] = $org_id;
    //                     $doc['organization_person_id'] = $intern->organization_person_id;

    //                     // Handle file upload using array-based checking
    //                     $documentFiles = $request->file('document', []);
    //                     if (isset($documentFiles[$index]['document_url']) && $documentFiles[$index]['document_url'] instanceof \Illuminate\Http\UploadedFile) {
    //                         $file = $documentFiles[$index]['document_url'];
    //                         if ($file->isValid()) {
    //                             $path = $file->store('documents', 'public');
    //                             $doc['document_url'] = $path;
    //                         }
    //                     }

    //                     // update logic 
    //                     if (!empty($doc['intern_document_id'])) {
    //                         $existingDoc = InternDocument::where('intern_document_id', $doc['intern_document_id'])
    //                             ->where('organization_id', $org_id)
    //                             ->first();
    //                         if ($existingDoc) {
    //                             $existingDoc->update($doc);
    //                         } else {
    //                             InternDocument::create($doc);
    //                         }
    //                     } else {
    //                         $createdDoc = InternDocument::create($doc);
    //                         $doc['intern_document_id'] = $createdDoc->intern_document_id;
    //                     }

    //                     // Handle profile section links
    //                     if (!empty($doc['organization_employee_profile_section_id'])) {
    //                         EmployeeDocumentSectionLink::where('employee_document_id', $doc['intern_document_id'])->delete();
    //                         foreach ($doc['organization_employee_profile_section_id'] as $sectionId) {
    //                             EmployeeDocumentSectionLink::create([
    //                                 'employee_document_id' => $doc['intern_document_id'],
    //                                 'organization_id' => $org_id,
    //                                 'organization_employee_profile_section_id' => $sectionId,
    //                                 'organization_entity_id' => $doc['organization_entity_id'] ?? null,
    //                             ]);
    //                         }
    //                     }
    //                 }
    //             }

    //             // ONLINE MODE: Fetch related data using organization_person_id instead of intern_id
    //             $education = InternEducation::where("organization_person_id", $intern->organization_person_id)->get();
    //             $language = InternLanguages::where("organization_person_id", $intern->organization_person_id)->get();
    //             $family = InternFamilyMember::where("organization_person_id", $intern->organization_person_id)->get();
    //             $address = InternAddress::where("organization_person_id", $intern->organization_person_id)->get();
    //             $contact = InternContact::where("organization_person_id", $intern->organization_person_id)->get();
    //             $experience = InternExperience::where("organization_person_id", $intern->organization_person_id)->get();
    //             $medical = InternMedical::where("organization_person_id", $intern->organization_person_id)->get();
    //             $payment_method = InternBankAccount::where("organization_person_id", $intern->organization_person_id)->get();
    //             $document = InternDocument::where("organization_person_id", $intern->organization_person_id)->get();

    //             return response()->json([
    //                 'message' => 'Intern updated successfully.',
    //                 'intern' => $this->transformEmployee($intern),
    //                 'education' => $education,
    //                 'language' => $language,
    //                 'family' => $family,
    //                 'address' => $address,
    //                 'contact' => $contact,
    //                 'experience' => $experience,
    //                 'medical' => $medical,
    //                 'payment_method' => $payment_method,
    //                 'document' => $document
    //             ], 200);

    //         } else {
    //             // CREATE - ONLINE MODE: Data Flow: Person -> PersonType -> OrganizationPerson -> Interns
                
    //             // Start database transaction to ensure data integrity
    //             DB::beginTransaction();
                
    //             try {
    //                 // ============================================
    //                 // STEP 1: Create Person record in persons table
    //                 // ============================================
    //                 // ONLINE MODE: Create Person record with personal information
    //                 // Personal data (name, DOB, gender, etc.) goes into the persons table
    //                 $person = [
    //                     'first_name' => $request->first_name,
    //                     'middle_name' => $request->middle_name ?? null,
    //                     'last_name' => $request->last_name,
    //                     'name' => $request->name ?? trim(
    //                         ($request->first_name ?? '') . ' ' . 
    //                         ($request->middle_name ?? '') . ' ' . 
    //                         ($request->last_name ?? '')
    //                     ),
    //                     'date_of_birth' => $request->date_of_birth,
    //                     'gender' => $request->gender,
    //                     'marital_status' => $request->marital_status,
    //                      'organization_id'=>$org_id,
    //                 ];

    //                 // Handle profile image upload - stored in persons table
    //                 if ($request->hasFile('profile_image_url') && $request->file('profile_image_url')->isValid()) {
    //                     $file = $request->file('profile_image_url');
    //                     $path = $file->store('persons', 'public');
    //                     $person['profile_image_url'] = $path; 
    //                 } else {
    //                     $person['profile_image_url'] = $request->input('profile_image_url');
    //                 }

    //                 // Create Person record
    //                 $createdPerson = Person::create($person);

    //                 // ============================================
    //                 // STEP 2: Get Intern person_type_id from person_types table
    //                 // ============================================
    //                 $internPersonType = PersonType::where(function($query) {
    //                     $query->where('person_type_name', 'Intern')
    //                           ->orWhere('person_type_name', 'LIKE', '%intern%');
    //                 })
    //                 ->where('is_active', 1)
    //                 ->first();

    //                 if (!$internPersonType) {
    //                     DB::rollBack();
    //                     return response()->json([
    //                         'error' => 'Intern person type not found in person_types table. Please ensure "Intern" person type exists and is active.'
    //                     ], 404);
    //                 }

    //                 // ============================================
    //                 // STEP 3: Create OrganizationPerson record with organization-specific information
    //                 // ============================================
    //                 // Organization-specific data (person_code, join_date) goes into organization_persons table
    //                 $personOrganization = OrganizationPerson::create([
    //                     'person_id' => $createdPerson->person_id,
    //                     'organization_id' => $org_id,
    //                     'person_type_id' => 2, // Intern type
    //                     'person_code' => $request->intern_code, // intern_code maps to person_code
    //                     'organization_join_date' => $request->internship_start_date // internship_start_date maps to organization_join_date
    //                 ]);

    //                 // ============================================
    //                 // STEP 4: Create Intern record in interns table
    //                 // ============================================
    //                 // Note: personal data (name, DOB, etc.) is now in persons table, not interns table
    //                 $intern = Interns::create([
    //                     'organization_id' => $org_id,
    //                     'organization_person_id' => $personOrganization->organization_person_id, // Link to organization_persons
    //                     'intern_code' => $request->intern_code, // Keep for backward compatibility
    //                     'organization_unit_id' => $request->organization_unit_id,
    //                     'organization_department_location_id' => $request->organization_department_location_id,
    //                     'organization_internship_type_id' => $request->organization_internship_type_id,
    //                     'organization_internship_status_id' => $request->organization_internship_status_id,
    //                     'organization_internship_stage_id' => $request->organization_internship_stage_id,
    //                     'organization_work_shift_id' => $request->organization_work_shift_id,
    //                     'internship_start_date' => $request->internship_start_date,
    //                     'internship_end_date' => $request->internship_end_date,
    //                     'mentor_organization_person_id' => $request->mentor_organization_person_id, // ONLINE MODE: Uses organization_person_id
    //                     'organization_user_id' => $request->organization_user_id,
    //                     'is_paid' => $request->is_paid,
    //                     'organization_entity_id' => $request->organization_entity_id,
    //                 ]);

    //                 // Commit transaction if all steps succeed
    //                 DB::commit();

    //             } catch (\Exception $e) {
    //                 // Rollback transaction on error
    //                 DB::rollBack();
    //                 return response()->json([
    //                     'error' => 'Failed to create intern.',
    //                     'details' => $e->getMessage(),
    //                 ], 500);
    //             }

    //             // Handle Intern Documents - CREATE section
    //             // ONLINE MODE: Use organization_person_id instead of intern_id
    //             if ($request->has('document')) {
    //                 foreach ($request->document as $index => $doc) {
    //                     $doc['organization_id'] = $org_id;
    //                     $doc['organization_person_id'] = $intern->organization_person_id;

    //                     // Handle file upload using array-based checking
    //                     $documentFiles = $request->file('document', []);
    //                     if (isset($documentFiles[$index]['document_url']) && $documentFiles[$index]['document_url'] instanceof \Illuminate\Http\UploadedFile) {
    //                         $file = $documentFiles[$index]['document_url'];
    //                         if ($file->isValid()) {
    //                             $path = $file->store('documents', 'public');
    //                             $doc['document_url'] = $path;
    //                         }
    //                     }

    //                     if (!empty($doc['intern_document_id'])) {
    //                         $existingDoc = InternDocument::where('intern_document_id', $doc['intern_document_id'])
    //                             ->where('organization_id', $org_id)
    //                             ->first();
    //                         if ($existingDoc) {
    //                             $existingDoc->update($doc);
    //                         } else {
    //                             InternDocument::create($doc);
    //                         }
    //                     } else {
    //                         $createdDoc = InternDocument::create($doc);
    //                         $doc['intern_document_id'] = $createdDoc->intern_document_id;
    //                     }

    //                     if (!empty($doc['organization_employee_profile_section_id'])) {
    //                         EmployeeDocumentSectionLink::where('employee_document_id', $doc['intern_document_id'])->delete();
    //                         foreach ($doc['organization_employee_profile_section_id'] as $sectionId) {
    //                             EmployeeDocumentSectionLink::create([
    //                                 'employee_document_id' => $doc['intern_document_id'],
    //                                 'organization_id' => $org_id,
    //                                 'organization_employee_profile_section_id' => $sectionId,
    //                                 'organization_entity_id' => $doc['organization_entity_id'] ?? null,
    //                             ]);
    //                         }
    //                     }
    //                 }
    //             }


    //             return response()->json([
    //                 'message' => 'Intern added successfully.',
    //                 'intern' => $this->transformEmployee($intern),
    //                 'education' => [],
    //                 'language' => [],
    //                 'family' => [],
    //                 'address' => [],
    //                 'contact' => [],
    //                 'experience' => [],
    //                 'medical' => [],
    //                 'payment_method' => [],
    //                 'document' => []
    //             ], 201);
    //         }

    //     } catch (\Exception $e) {
    //         return response()->json([
    //             'error' => 'Something went wrong.',
    //             'details' => $e->getMessage(),
    //         ], 500);
    //     }
    // } 



    public function store1(Request $request, $org_id)
    {
        try {


            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['message' => 'Unauthenticated'], 401);
            }

            $isUpdate = $request->has('organization_person_id') && !empty($request->organization_person_id);

            // Validation rules
            $coreValidation = Validator::make($request->all(), [
                'intern_code' => [
                    $isUpdate ? 'sometimes' : 'required',
                    'string',
                    'max:10',
                    Rule::unique('interns')->where(fn($q) => $q->where('organization_id', $org_id))
                        ->ignore($request->organization_person_id, 'organization_person_id')
                ],
                'first_name' => $isUpdate ? 'sometimes|string|max:30' : 'required|string|max:30',
                'middle_name' => 'nullable|string|max:30',
                'last_name' => 'nullable|string|max:30',
                'date_of_birth' => 'nullable|date|before:today',
                'gender' => 'nullable|in:Male,Female,Other',
                'marital_status' => 'nullable|in:Single,Married,Divorced,Widowed',
                'organization_unit_id' => 'nullable|integer|exists:organization_units,organization_unit_id',
                // 'organization_designation_id' => 'nullable|integer|exists:organization_designations,organization_designation_id',
                'organization_internship_type_id' => 'nullable|integer|exists:organization_internship_types,organization_internship_type_id',
                'organization_department_location_id' => 'nullable|integer|exists:organization_department_locations,organization_department_location_id',
                'organization_internship_status_id' => 'nullable|integer|exists:organization_internship_statuses,organization_internship_status_id',
                'organization_internship_stage_id' => 'nullable|integer|exists:organization_internship_stages,organization_internship_stage_id',
                'internship_start_date' => 'nullable|date',
                'organization_work_shift_id'=>'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
               'internship_end_date' => 'nullable|date|after_or_equal:internship_start_date',
                'mentor_organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'organization_user_id' => 'nullable|integer|exists:organization_users,organization_user_id',
                'is_paid'=>'nullable|boolean',
               
            ]);

            if ($coreValidation->fails()) {
                return response()->json(['errors' => $coreValidation->errors(), 'section' => 'intern'], 422);
            }

            if ($isUpdate) {
                // UPDATE
                $intern = Interns::with('OrgPersons.Person')->where('organization_id', $org_id)
                    ->where('organization_person_id', $request->organization_person_id)
                    ->first();

                if (!$intern) {
                    return response()->json(['message' => 'Intern not found.'], 404);
                }

                // Update Person table with personal data
                if ($intern->OrgPersons && $intern->OrgPersons->Person) {
                    $person = $intern->OrgPersons->Person;
                    
                    $personData = [
                        'first_name' => $request->first_name ?? $person->first_name,
                        'middle_name' => $request->middle_name ?? $person->middle_name,
                        'last_name' => $request->last_name ?? $person->last_name,
                        'name' => $request->name ?? $person->name,
                        'person_code' => $request->person_code ?? $person->person_code,
                        'date_of_birth' => $request->date_of_birth ?? $person->date_of_birth,
                        'gender' => $request->gender ?? $person->gender,
                        'marital_status' => $request->marital_status ?? $person->marital_status,
                    ];

                    // Handle profile image upload
                    if ($request->hasFile('profile_image_url')) {
                        $file = $request->file('profile_image_url');
                        if ($file->isValid()) {
                            // Delete old file if it exists (get raw attribute value, not accessor)
                            $oldImagePath = $person->getAttributes()['profile_image_url'] ?? null;
                            if ($oldImagePath) {
                                Storage::disk('public')->delete($oldImagePath);
                            }
                            $path = $file->store('persons', 'public');
                            $personData['profile_image_url'] = $path;
                        } else {
                            return response()->json(['error' => 'Uploaded profile image file is invalid.'], 400);
                        }
                    } else {
                        if ($request->has('profile_image_url') && $request->profile_image_url == '') {
                            // Delete old file if exists (get raw attribute value, not accessor)
                            $oldImagePath = $person->getAttributes()['profile_image_url'] ?? null;
                            if ($oldImagePath) {
                                Storage::disk('public')->delete($oldImagePath);
                            }
                            $personData['profile_image_url'] = null;
                        }
                    }

                    $person->update($personData);
                }

                // Update OrganizationPerson table
                if ($intern->OrgPersons) {
                    $orgPersonData = [];
                    
                    if ($request->has('intern_code')) {
                        $orgPersonData['person_code'] = $request->person_code ?? $intern->OrgPersons->person_code;
                    }
                    
                    if ($request->has('internship_start_date')) {
                        $orgPersonData['organization_join_date'] = $request->internship_start_date;
                    }
                    
                    if (!empty($orgPersonData)) {
                        $intern->OrgPersons->update($orgPersonData);
                    }
                }

                // Update only non-personal data in interns table
                $internData = $request->except([
                    'profile_image_url', 
                    'organization_person_id',
                    'first_name',
                    'middle_name',
                    'person_code',
                    'last_name',
                    'name',
                    'date_of_birth',
                    'gender',
                    'marital_status',
                ]);

                // Keep intern_code in interns table for backward compatibility (also stored as person_code in organization_persons)
                if ($request->has('intern_code')) {
                    $internData['intern_code'] = $request->person_code ?? $intern->OrgPersons->person_code;
                }

                $intern->fill($internData);
                $intern->save();


                // Handle Intern Documents - UPDATE section
                if ($request->has('document')) {
                    foreach ($request->document as $index => $doc) {
                        $doc['organization_id'] = $org_id;
                        $doc['organization_person_id'] = $intern->organization_person_id; // ✅ Use organization_person_id

                        // Handle file upload using array-based checking
                        $documentFiles = $request->file('document', []);
                        if (isset($documentFiles[$index]['document_url']) && $documentFiles[$index]['document_url'] instanceof \Illuminate\Http\UploadedFile) {
                            $file = $documentFiles[$index]['document_url'];
                            if ($file->isValid()) {
                                $path = $file->store('documents', 'public');
                                $doc['document_url'] = $path;
                            }
                        }

                        // update logic 
                        if (!empty($doc['intern_document_id'])) {
                            $existingDoc = InternDocument::where('intern_document_id', $doc['intern_document_id'])
                                ->where('organization_id', $org_id)
                                ->first();
                            if ($existingDoc) {
                                $existingDoc->update($doc);
                            } else {
                                InternDocument::create($doc);
                            }
                        } else {
                            $createdDoc = InternDocument::create($doc);
                            $doc['intern_document_id'] = $createdDoc->intern_document_id;
                        }

                        // Handle profile section links
                        if (!empty($doc['organization_employee_profile_section_id'])) {
                            EmployeeDocumentSectionLink::where('employee_document_id', $doc['intern_document_id'])->delete();
                            foreach ($doc['organization_employee_profile_section_id'] as $sectionId) {
                                EmployeeDocumentSectionLink::create([
                                    'employee_document_id' => $doc['intern_document_id'],
                                    'organization_id' => $org_id,
                                    'organization_employee_profile_section_id' => $sectionId,
                                    'organization_entity_id' => $doc['organization_entity_id'] ?? null,
                                ]);
                            }
                        }
                    }
                }



                $education = InternEducation::where("organization_person_id", $intern->organization_person_id)->get();
                $language = InternLanguages::where("organization_person_id", $intern->organization_person_id)->get();
                $family = InternFamilyMember::where("organization_person_id", $intern->organization_person_id)->get();
                $address = InternAddress::where("organization_person_id", $intern->organization_person_id)->get();
                $contact = InternContact::where("organization_person_id", $intern->organization_person_id)->get();
                $experience = InternExperience::where("organization_person_id", $intern->organization_person_id)->get();
                $medical = InternMedical::where("organization_person_id", $intern->organization_person_id)->get();
                $payment_method = InternBankAccount::where("organization_person_id", $intern->organization_person_id)->get();
                $document = InternDocument::where("organization_person_id", $intern->organization_person_id)->get();

                return response()->json([
                    'message' => 'Intern updated successfully.',
                    'intern' => $this->transformEmployee($intern),
                    'education' => $education,
                    'language' => $language,
                    'family' => $family,
                    'address' => $address,
                    'contact' => $contact,
                    'experience' => $experience,
                    'medical' => $medical,
                    'payment_method' => $payment_method,
                    'document' => $document
                ], 200);

            } else {
                // CREATE - Data Flow: Person -> PersonType -> OrganizationPerson -> Interns
                
                // Start database transaction to ensure data integrity
                DB::beginTransaction();
                
                try {
                    // ============================================
                    // STEP 1: Create Person record in persons table
                    // ============================================
                    $person = [
                        'first_name' => $request->first_name,
                        'middle_name' => $request->middle_name ?? null,
                        'last_name' => $request->last_name,
                        'name' => $request->name ?? trim(
                            ($request->first_name ?? '') . ' ' . 
                            ($request->middle_name ?? '') . ' ' . 
                            ($request->last_name ?? '')
                        ),
                        'date_of_birth' => $request->date_of_birth,
                        'person_code' => $request->person_code,
                        'gender' => $request->gender,
                        'marital_status' => $request->marital_status,
                        'is_active' => 1, // Set person as active by default
                    ];

                    // Handle profile image upload
                    if ($request->hasFile('profile_image_url') && $request->file('profile_image_url')->isValid()) {
                        $file = $request->file('profile_image_url');
                        $path = $file->store('persons', 'public');
                        $person['profile_image_url'] = $path;
                    } elseif ($request->has('profile_image_url') && $request->input('profile_image_url')) {
                        // If profile_image_url is provided as a string (existing URL/path)
                        $person['profile_image_url'] = $request->input('profile_image_url');
                    } else {
                        // No profile image provided, set to null
                        $person['profile_image_url'] = null;
                    }

                    $createdPerson = Person::create($person);

                    // ============================================
                    // STEP 2: Get Intern person_type_id from person_types table
                    // ============================================
                    $internPersonType = PersonType::where(function($query) {
                        $query->where('person_type_name', 'Intern')
                              ->orWhere('person_type_name', 'LIKE', '%intern%');
                    })
                    ->where('is_active', 1) // Only get active person types
                    ->first();

                    if (!$internPersonType) {
                        DB::rollBack();
                        return response()->json([
                            'error' => 'Intern person type not found in person_types table. Please ensure "Intern" person type exists and is active.'
                        ], 404);
                    }

                    // ============================================
                    // STEP 3: Create OrganizationPerson record in organization_persons table
                    // Links: person_id (from persons), person_type_id (from person_types), organization_id
                    // ============================================
                    $personOrganization = OrganizationPerson::create([
                        'person_id' => $createdPerson->person_id, // From persons table
                        'organization_id' => $org_id,
                        'person_type_id' => $internPersonType->person_type_id, // From person_types table
                        'person_code' => $request->intern_code,
                        'organization_join_date' => $request->internship_start_date ?? null,
                        'is_active' => 1, // Set as active by default
                    ]);

                    // ============================================
                    // STEP 4: Create Intern record in interns table
                    // Uses: organization_person_id (from organization_persons table)
                    // ============================================
                    // Ensure intern_code is set (required field in database)
                    $internCode = $request->intern_code ?? $personOrganization->person_code ?? '';
                    
                    $intern = Interns::create([
                        'organization_id' => $org_id,
                        'organization_person_id' => $personOrganization->organization_person_id, // From organization_persons table
                        'intern_code' => $internCode, // Required field - always set
                        'organization_unit_id' => $request->organization_unit_id,
                        'organization_department_location_id' => $request->organization_department_location_id,
                        'organization_internship_type_id' => $request->organization_internship_type_id,
                        'organization_internship_status_id' => $request->organization_internship_status_id,
                        'organization_internship_stage_id' => $request->organization_internship_stage_id,
                        'organization_work_shift_id' => $request->organization_work_shift_id,
                        'internship_start_date' => $request->internship_start_date,
                        'internship_end_date' => $request->internship_end_date,
                        'mentor_organization_person_id' => $request->mentor_organization_person_id,
                        'organization_user_id' => $request->organization_user_id,
                        'is_paid' => $request->is_paid,
                        'organization_entity_id' => $request->organization_entity_id,
                    ]);

                    // Handle Intern Documents - CREATE section
                    if ($request->has('document')) {
                        foreach ($request->document as $index => $doc) {
                            $doc['organization_id'] = $org_id;
                        $doc['organization_person_id'] = $intern->organization_person_id; // ✅ Use organization_person_id

                            // Handle file upload using array-based checking
                            $documentFiles = $request->file('document', []);
                            if (isset($documentFiles[$index]['document_url']) && $documentFiles[$index]['document_url'] instanceof \Illuminate\Http\UploadedFile) {
                                $file = $documentFiles[$index]['document_url'];
                                if ($file->isValid()) {
                                    $path = $file->store('documents', 'public');
                                    $doc['document_url'] = $path;
                                }
                            }

                            if (!empty($doc['intern_document_id'])) {
                                $existingDoc = InternDocument::where('intern_document_id', $doc['intern_document_id'])
                                    ->where('organization_id', $org_id)
                                    ->first();
                                if ($existingDoc) {
                                    $existingDoc->update($doc);
                                } else {
                                    InternDocument::create($doc);
                                }
                            } else {
                                $createdDoc = InternDocument::create($doc);
                                $doc['intern_document_id'] = $createdDoc->intern_document_id;
                            }

                            if (!empty($doc['organization_employee_profile_section_id'])) {
                                EmployeeDocumentSectionLink::where('employee_document_id', $doc['intern_document_id'])->delete();
                                foreach ($doc['organization_employee_profile_section_id'] as $sectionId) {
                                    EmployeeDocumentSectionLink::create([
                                        'employee_document_id' => $doc['intern_document_id'],
                                        'organization_id' => $org_id,
                                        'organization_employee_profile_section_id' => $sectionId,
                                        'organization_entity_id' => $doc['organization_entity_id'] ?? null,
                                    ]);
                                }
                            }
                        }
                    }

                    // Commit transaction if all steps succeed
                    DB::commit();

                    return response()->json([
                        'message' => 'Intern added successfully.',
                        'intern' => $this->transformEmployee($intern),
                        'education' => [],
                        'language' => [],
                        'family' => [],
                        'address' => [],
                        'contact' => [],
                        'experience' => [],
                        'medical' => [],
                        'payment_method' => [],
                        'document' => []
                    ], 201);

                } catch (\Exception $e) {
                    // Rollback transaction on any error
                    DB::rollBack();
                    return response()->json([
                        'error' => 'Failed to create intern.',
                        'details' => $e->getMessage(),
                    ], 500);
                }
            }

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage(),
            ], 500);
        }
    }

    private function transformEmployee($intern)
    {
        $internArray = $intern->toArray();
        
        // Get Person data from OrgPersons.Person relationship
        $person = $intern->OrgPersons?->Person;
        $orgPerson = $intern->OrgPersons;
        
        // Override intern fields with Person data if available
        if ($person) {
            $internArray['first_name'] = $person->first_name ?? ($internArray['first_name'] ?? null);
            $internArray['middle_name'] = $person->middle_name ?? ($internArray['middle_name'] ?? null);
            $internArray['last_name'] = $person->last_name ?? ($internArray['last_name'] ?? null);
            $internArray['name'] = $person->name ?? ($internArray['name'] ?? null);
            $internArray['date_of_birth'] = $person->date_of_birth ?? ($internArray['date_of_birth'] ?? null);
            $internArray['gender'] = $person->gender ?? ($internArray['gender'] ?? null);
            $internArray['marital_status'] = $person->marital_status ?? ($internArray['marital_status'] ?? null);
            
            // ✅ Handle profile_image_url - Person model accessor already formats the URL
            // Use getAttributes() to get raw value for backward compatibility check
            $personProfileImageRaw = $person->getAttributes()['profile_image_url'] ?? null;
            $internProfileImage = $internArray['profile_image_url'] ?? null;
            
            if ($personProfileImageRaw) {
                // Person model accessor already handles backward compatibility (persons/, employees/, interns/)
                // So just use the accessor which returns the formatted URL
                $internArray['profile_image_url'] = $person->profile_image_url;
            } elseif ($internProfileImage) {
                // Legacy: Intern table has image, handle backward compatibility
                if (strpos($internProfileImage, '/') !== false) {
                    // Check if it's already a full path with app/public
                    if (strpos($internProfileImage, 'app/public/') !== false) {
                        $internArray['profile_image_url'] = asset('storage/' . $internProfileImage);
                    } else {
                        // Add app/public/ for employees and interns folders
                        if (str_starts_with($internProfileImage, 'employees/') || str_starts_with($internProfileImage, 'interns/')) {
                            $internArray['profile_image_url'] = asset('storage/app/public/' . $internProfileImage);
                        } else {
                            $internArray['profile_image_url'] = asset('storage/' . $internProfileImage);
                        }
                    }
                } else {
                    // Just filename, check all folders
                    $possibleFolders = ['persons', 'employees', 'interns'];
                    $foundUrl = '';
                    
                    foreach ($possibleFolders as $folder) {
                        if (Storage::disk('public')->exists($folder . '/' . $internProfileImage)) {
                            // Use app/public/ for employees and interns, regular path for persons
                            if ($folder === 'employees' || $folder === 'interns') {
                                $foundUrl = asset('storage/app/public/' . $folder . '/' . $internProfileImage);
                            } else {
                                $foundUrl = asset('storage/' . $folder . '/' . $internProfileImage);
                            }
                            break;
                        }
                    }
                    
                    $internArray['profile_image_url'] = $foundUrl ?: asset('storage/app/public/interns/' . $internProfileImage);
                }
            } else {
                $internArray['profile_image_url'] = null;
            }
        } else {
            // No Person data, use intern data safely with backward compatibility
            $internProfileImage = $internArray['profile_image_url'] ?? null;
            
            if ($internProfileImage) {
                if (strpos($internProfileImage, '/') !== false) {
                    // Check if it's already a full path with app/public
                    if (strpos($internProfileImage, 'app/public/') !== false) {
                        $internArray['profile_image_url'] = asset('storage/' . $internProfileImage);
                    } else {
                        // Add app/public/ for employees and interns folders
                        if (str_starts_with($internProfileImage, 'employees/') || str_starts_with($internProfileImage, 'interns/')) {
                            $internArray['profile_image_url'] = asset('storage/app/public/' . $internProfileImage);
                        } else {
                            $internArray['profile_image_url'] = asset('storage/' . $internProfileImage);
                        }
                    }
                } else {
                    // Just filename, check all folders
                    $possibleFolders = ['persons', 'employees', 'interns'];
                    $foundUrl = '';
                    
                    foreach ($possibleFolders as $folder) {
                        if (Storage::disk('public')->exists($folder . '/' . $internProfileImage)) {
                            // Use app/public/ for employees and interns, regular path for persons
                            if ($folder === 'employees' || $folder === 'interns') {
                                $foundUrl = asset('storage/app/public/' . $folder . '/' . $internProfileImage);
                            } else {
                                $foundUrl = asset('storage/' . $folder . '/' . $internProfileImage);
                            }
                            break;
                        }
                    }
                    
                    $internArray['profile_image_url'] = $foundUrl ?: asset('storage/app/public/interns/' . $internProfileImage);
                }
            } else {
                $internArray['profile_image_url'] = null;
            }
        }
        
        // Add person_code from organization_persons
        $internArray['person_code'] = $orgPerson->person_code ?? ($internArray['intern_code'] ?? null);
        $internArray['intern_code'] = $orgPerson->person_code ?? ($internArray['intern_code'] ?? null);

        return $internArray;
    }


       public function store2(Request $request, $org_id)
    {
        try {

            $sections = [];
            $primaryKeys = [];

            if ($request->has('education'))
                $sections['education'] = InternEducation::class;
            $primaryKeys['education'] = 'person_education_id';
            if ($request->has('language'))
                $sections['language'] = InternLanguages::class;
            $primaryKeys['language'] = 'person_language_id';
            if ($request->has('family'))
                $sections['family'] = InternFamilyMember::class;
            $primaryKeys['family'] = 'person_family_member_id';
            if ($request->has('address'))
                $sections['address'] = InternAddress::class;
            $primaryKeys['address'] = 'person_address_id';
            if ($request->has('contact'))
                $sections['contact'] = InternContact::class;
            $primaryKeys['contact'] = 'person_contact_id';
            if ($request->has('experience'))
                $sections['experience'] = InternExperience::class;
            $primaryKeys['experience'] = 'person_experience_id';
            if ($request->has('medical'))
                $sections['medical'] = InternMedical ::class;
            $primaryKeys['medical'] = 'person_medical_id';
            if ($request->has('payment_method'))
                $sections['payment_method'] = InternBankAccount::class;
            $primaryKeys['payment_method'] = 'intern_bank_account_id';
            if ($request->has('document'))
                $sections['document'] = InternDocument::class;
            $primaryKeys['document'] = 'intern_document_id';

            $sectionErrors = [];
            $validatedData = [];

            // 1️⃣ Validate entries
            foreach ($sections as $sectionKey => $modelClass) {
                $entries = $request->input($sectionKey);
                $validatedData[$sectionKey] = [];

                if (!is_array($entries))
                    continue;

                foreach ($entries as $index => $entry) {
                    $validator = Validator::make($entry, $this->getValidationRules($sectionKey, $entry));
                    if ($validator->fails()) {
                        $sectionErrors[$sectionKey][$index] = $validator->errors();
                    } else {
                        $validatedData[$sectionKey][] = $entry;
                    }
                }
            }

            if (!empty($sectionErrors)) {
                return response()->json(['errors' => $sectionErrors], 422);
            }

            DB::beginTransaction();

            foreach ($validatedData as $sectionKey => $entries) {
                $modelClass = $sections[$sectionKey];

                // Extract organization_person_id and ensure it's an integer
                $organizationPersonId = null;
                foreach ($entries as $entry) {
                    if (!empty($entry['organization_person_id'])) {
                        $organizationPersonId = (int) $entry['organization_person_id'];
                        break;
                    }
                }
                
                if (!$organizationPersonId || $organizationPersonId <= 0) {
                    DB::rollBack();
                    return response()->json(['error' => "Organization Person ID is required in section $sectionKey. Received: " . json_encode($entries[0] ?? [])], 400);
                }

                // Get existing IDs from DB
                $existing = $modelClass::where('organization_person_id', $organizationPersonId)
                    ->where('organization_id', $org_id)
                    ->get();

                $existingById = $existing->keyBy($primaryKeys[$sectionKey]);
                $submittedIds = collect($entries)->pluck($primaryKeys[$sectionKey])->filter()->all();

                // Delete entries not present in current request
                $idsToDelete = $existing->pluck($primaryKeys[$sectionKey])->diff($submittedIds);
                if ($idsToDelete->isNotEmpty()) {
                    $modelClass::whereIn($primaryKeys[$sectionKey], $idsToDelete)->delete();
                }

                foreach ($entries as $index => $entry) {
                    // Remove intern_id if present
                    unset($entry['intern_id']);
                    
                    // Set required fields
                    $entry['organization_id'] = $org_id;
                    $entry['organization_person_id'] = $organizationPersonId; // Use the extracted integer value
                    
                    // Ensure organization_person_id is an integer
                    $entry['organization_person_id'] = (int) $entry['organization_person_id'];

                    if (!empty($entry[$primaryKeys[$sectionKey]]) && $existingById->has($entry[$primaryKeys[$sectionKey]])) {
                        $model = $existingById[$entry[$primaryKeys[$sectionKey]]];

                        if ($sectionKey === 'document') {
                            // Handle file upload using the proper array-based checking
                            $documentFiles = $request->file('document', []);
                            if (isset($documentFiles[$index]['document_url']) && $documentFiles[$index]['document_url'] instanceof \Illuminate\Http\UploadedFile) {
                                $file = $documentFiles[$index]['document_url'];
                                if ($file->isValid()) {
                                    $path = $file->store('documents', 'public');
                                    $entry['document_url'] = $path;
                                }
                            } else {
                                // No new file uploaded, keep existing
                                unset($entry['document_url']);
                            }

                            // Handle EmployeeDocumentSectionLink
                            if (!empty($entry['organization_employee_profile_section_id'])) {
                                EmployeeDocumentSectionLink::where('employee_document_id', $entry['employee_document_id'])->delete();
                                foreach ($entry['organization_employee_profile_section_id'] as $sectionId) {
                                    EmployeeDocumentSectionLink::create([
                                        'employee_document_id' => $entry['employee_document_id'],
                                        'organization_id' => $org_id,
                                        'organization_employee_profile_section_id' => $sectionId,
                                        'organization_entity_id' => $entry['organization_entity_id'] ?? null,
                                    ]);
                                }
                            }
                        }

                        // Explicitly set organization_person_id on the model before fill
                        $model->organization_person_id = $entry['organization_person_id'];
                        $model->fill($entry);
                        // Set again after fill to ensure it's saved
                        $model->organization_person_id = $entry['organization_person_id'];
                        $model->save();

                    } else {
                        // Create new
                        if ($sectionKey === 'document') {
                            // Handle file upload using the proper array-based checking
                            $documentFiles = $request->file('document', []);
                            if (isset($documentFiles[$index]['document_url']) && $documentFiles[$index]['document_url'] instanceof \Illuminate\Http\UploadedFile) {
                                $file = $documentFiles[$index]['document_url'];
                                if ($file->isValid()) {
                                    $path = $file->store('documents', 'public');
                                    $entry['document_url'] = $path;
                                }
                            }
                        }

                        // Ensure organization_person_id is set as integer before create
                        $entry['organization_person_id'] = (int) $entry['organization_person_id'];
                        $model = $modelClass::create($entry);
                        
                        // Verify it was saved
                        if ($model->organization_person_id != $entry['organization_person_id']) {
                            // If not saved, update directly
                            $model->organization_person_id = $entry['organization_person_id'];
                            $model->save();
                        }

                        if ($sectionKey === 'document' && !empty($entry['organization_employee_profile_section_id'])) {
                            foreach ($entry['organization_employee_profile_section_id'] as $sectionId) {
                                EmployeeDocumentSectionLink::create([
                                    'employee_document_id' => $model->employee_document_id,
                                    'organization_id' => $org_id,
                                    'organization_employee_profile_section_id' => $sectionId,
                                    'organization_entity_id' => $entry['organization_entity_id'] ?? null,
                                ]);
                            }
                        }
                    }
                }
            }

            DB::commit();
            return response()->json([
                'message' => 'Intern Section  saved successfully.',
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage(),
            ], 500);
        }
    }

    // it only get the Employee data  of all models 
    public function update(Request $request, $org_id, $organization_person_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds =
                $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['message' => 'Unauthenticated'], 401);
            }

            // Main employee data - Load Person data via OrgPersons relationship
            $intern = Interns::with([
                'departmentLocation.department',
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

            if (!$intern) {
                return response()->json([
                    'message' => 'Intern not found.'
                ], 404);
            }


            $education = InternEducation::with('degree','Stream','Level')->where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)->get();
            $language = InternLanguages::where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)->get();
            $family = InternFamilyMember::where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)->get();
            $address = InternAddress::with('city')->where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)->get();
            $contact = InternContact::where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)->get();
            $experience = InternExperience::where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)->get();
            $medical = InternMedical::where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)->get();
            $payment_method =
                InternBankAccount::where('organization_person_id', $organization_person_id)
                    ->where('organization_id', $org_id)->get();


            $document = InternDocument::with('SectionLink.ProfileSection')->where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)->get();


            // Return everything
            return response()->json([
                'intern' => $intern,
                'education' => $education,
                'language' => $language,
                'family' => $family,
                'address' => $address,
                'contact' => $contact,
                'experience' => $experience,
                'medical' => $medical,
                'payment_method' => $payment_method,
                'document' => $document
            ], 200);

        } catch (\Exception $e) {

            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


}
