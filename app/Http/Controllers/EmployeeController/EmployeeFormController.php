<?php

namespace App\Http\Controllers\EmployeeController;
use App\Models\EmployeesModel\EmployeeAddress;
use App\Models\EmployeesModel\EmployeeBankAccount;
use App\Models\EmployeesModel\EmployeeContact;
use App\Models\EmployeesModel\EmployeeDocument;
use App\Models\EmployeesModel\EmployeeDocumentSectionLink;
use App\Models\PersonModel\PersonDocument;
use App\Models\PersonModel\PersonDocumentSectionLink;
use App\Models\EmployeesModel\EmployeeEducation;
use App\Models\EmployeesModel\EmployeeExperience;
use App\Models\EmployeesModel\EmployeeFamilyMember;
use App\Models\PersonModel\PersonIdentification;
use App\Models\EmployeesModel\EmployeeLanguage;
use App\Models\EmployeesModel\EmployeeMedical;
use App\Models\EmployeesModel\Employees;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\PersonModel\OrganizationPerson;
use App\Models\PersonModel\Person;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;


class EmployeeFormController extends Controller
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
                    'is_dependent' => 'nullable|boolean',
                ];

            case 'address':
                return [
                    'organization_employee_address_type_id' => 'sometimes|integer|exists:organization_employee_address_types,organization_employee_address_type_id',
                    'organization_residential_ownership_type_id' => 'sometimes|integer|exists:organization_residential_ownership_types,organization_residential_ownership_type_id',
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
                    'alternate_personal_email' => 'nullable|email|max:100',
                    'preferred_contact_method' => 'nullable|string|max:50',
                    'emergency_person_phone_number_1' => 'nullable|string|max:15',
                    'emergency_person_name_1' => 'nullable|string|max:100',
                    'emergency_person_relation_1' => 'nullable|String|max:255',
                    'emergency_person_phone_number_2' => 'nullable|string|max:15',
                    'emergency_person_name_2' => 'nullable|string|max:100',
                    'emergency_person_relation_2' => 'nullable|String|max:255',
                    'work_phone_number' => 'nullable|string|max:15',
                    'work_email' => 'nullable|email|max:100',
                ];

            case 'experience':
                return [
                    'organization_name' => 'sometimes|string|max:100',
                    'job_title' => 'nullable|string|max:100',
                    'employment_type' => 'nullable|string|max:50',
                    'internship_compensation_type' => 'nullable|string|max:50',
                    'general_industry_id' => 'nullable|integer|exists:general_industries,general_industry_id',
                    'start_date' => 'sometimes|date',
                    'end_date' => 'nullable|date|after_or_equal:start_date',
                    'is_current_job' => 'nullable|boolean',
                    'last_drawn_ctc' => 'nullable|numeric|min:0',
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
                    'ifsc_code' => 'nullable|string|max:20',
                    'account_number' => 'nullable|string|max:30',
                    'account_type' => 'nullable|string|max:20',
                    'is_primary' => 'nullable|boolean',
                    'qr_code_url' => 'nullable|string|max:255',
                    'remarks' => 'nullable|string|max:255',
                ];

            case 'document':
                return [
                    'person_document_type_id' => 'nullable|integer|exists:person_document_types,person_document_type_id',
                    'document_name' => 'nullable|string|max:100',
                    // 'document_url' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
                    'organization_person_profile_section_id' => 'nullable|array',
                    'organization_person_profile_section_id.*' => 'integer',
                    'organization_entity_id' => 'nullable|integer',


                ];

             case 'identification':
                return [
                    'organization_person_identification_type_id' => 'nullable|integer|exists:organization_person_identification_types,organization_person_identification_type_id',
                    'identification_number' => 'nullable|string|max:100',
                    'issuing_authority' => 'nullable|string|max:100',
                    'effective_date' => 'nullable|date',
                    'valid_till' => 'nullable|date',
                    'is_primary' => 'nullable|boolean',
                    'is_verified' => 'nullable|boolean',
                    'verified_by' => 'nullable|string|max:100',
                    'verified_at' => 'nullable|date',
                    'person_document_id' => 'nullable|integer|exists:person_documents,person_document_id',
                    'remarks' => 'nullable|string|max:255',
                ];

            default:
                return [];
        }
    }

    //  for online  only  
    //  public function store1(Request $request, $org_id)
    // {
    //     try {
    //         $user = Auth::guard('applicationusers')->user();
    //         $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

    //         if (!in_array($org_id, $organizationIds)) {
    //             return response()->json(['message' => 'Unauthenticated'], 401);
    //         }

    //         // ONLINE MODE: Check for organization_person_id instead of employee_id
    //         $isUpdate = $request->has('organization_person_id') && !empty($request->organization_person_id);

    //         // Validation rules
    //         $coreValidation = Validator::make($request->all(), [
    //             'employee_code' => [
    //                 $isUpdate ? 'sometimes' : 'required',
    //                 'string',
    //                 'max:10',
    //                 Rule::unique('employees')->where(fn($q) => $q->where('organization_id', $org_id))
    //                     ->ignore($request->organization_person_id, 'organization_person_id')
    //             ],
    //             'first_name' => $isUpdate ? 'sometimes|string|max:30' : 'required|string|max:30',
    //             'middle_name' => 'nullable|string|max:30',
    //             'last_name' => 'nullable|string|max:30',
    //             'date_of_birth' => 'nullable|date|before:today',
    //             'gender' => 'nullable|in:Male,Female,Other',
    //             'marital_status' => 'nullable|in:Single,Married,Divorced,Widowed',
    //             'organization_unit_id' => 'nullable|integer|exists:organization_units,organization_unit_id',
    //             'organization_designation_id' => 'nullable|integer|exists:organization_designations,organization_designation_id',
    //             'organization_employment_type_id' => 'nullable|integer|exists:organization_employment_types,organization_employment_type_id',
    //             'organization_department_location_id' => 'nullable|integer|exists:organization_department_locations,organization_department_location_id',
    //             'organization_work_model_id' => 'nullable|integer|exists:organization_work_models,organization_work_model_id',
    //             'organization_work_shift_id' => 'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
    //             'organization_employment_stage_id' => 'nullable|integer|exists:organization_employment_stages,organization_employment_stage_id',
    //             'organization_employment_status_id' => 'nullable|integer|exists:organization_employment_statuses,organization_employment_status_id',
    //              'date_of_joining' => 'nullable|date',
    //             'reporting_manager_id' => [
    //                 'nullable',
    //                 function ($attribute, $value, $fail) use ($org_id) {
    //                     // Allow empty string, null, or 0
    //                     if ($value === '' || $value === null || $value === 0 || $value === '0') {
    //                         return; // Allow empty string, null, or 0
    //                     }
    //                     if (!is_numeric($value)) {
    //                         $fail('The reporting manager id must be a valid number.');
    //                         return;
    //                     }
    //                     $personId = (int)$value;
    //                     if ($personId <= 0) {
    //                         $fail('The reporting manager id must be a positive number.');
    //                         return;
    //                     }
    //                     // Frontend may send organization_person_id (from dropdown) or employee_id (from loaded data)
    //                     // Accept either: look up by organization_person_id first, then by employee_id
    //                     $employee = DB::table('employees')
    //                         ->where('organization_id', $org_id)
    //                         ->where(function ($q) {
    //                             $q->whereNull('is_deleted')
    //                                 ->orWhere('is_deleted', 0);
    //                         }) // Exclude deleted employees (handle both NULL and 0)
    //                         ->where(function ($q) use ($personId) {
    //                             $q->where('organization_person_id', $personId)
    //                                 ->orWhere('employee_id', $personId);
    //                         })
    //                         ->first();
    //                     if (!$employee) {
    //                         $fail('The selected reporting manager is invalid or does not belong to this organization.');
    //                     }
    //                 },
    //             ],
    //              'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
    //             'organization_user_id' => 'nullable|integer|exists:organization_users,organization_user_id',
    //         ]);

    //         if ($coreValidation->fails()) {
    //             return response()->json(['errors' => $coreValidation->errors(), 'section' => 'employee'], 422);
    //         }

    //         if ($isUpdate) {
    //             // UPDATE - ONLINE MODE: Find employee by organization_person_id
    //             // Frontend sends organization_person_id, so we need to find the employee by organization_person_id
    //             $employee = Employees::where('organization_id', $org_id)
    //                 ->where('organization_person_id', $request->organization_person_id)
    //                 ->first();

    //             if (!$employee) {
    //                 return response()->json(['message' => 'Employee not found.'], 404);
    //             }

    //             $employeeData = $request->except('profile_image_url', 'organization_person_id', 'first_name', 'middle_name', 'last_name', 'full_name', 'date_of_birth', 'gender', 'marital_status', 'employee_code');

    //             // Store organization_person_id in reporting_manager_id (frontend sends organization_person_id)
    //             // If frontend sends employee_id, resolve to organization_person_id for storage
    //             if (isset($employeeData['reporting_manager_id']) && $employeeData['reporting_manager_id'] !== null && $employeeData['reporting_manager_id'] !== '') {
    //                 $managerEmployee = DB::table('employees')
    //                     ->where('organization_id', $org_id)
    //                     ->where(function ($q) {
    //                         $q->whereNull('is_deleted')
    //                             ->orWhere('is_deleted', 0);
    //                     })
    //                     ->where(function ($q) use ($employeeData) {
    //                         $q->where('organization_person_id', $employeeData['reporting_manager_id'])
    //                             ->orWhere('employee_id', $employeeData['reporting_manager_id']);
    //                     })
    //                     ->first();
    //                 if ($managerEmployee) {
    //                     $employeeData['reporting_manager_id'] = $managerEmployee->organization_person_id;
    //                 } else {
    //                     $employeeData['reporting_manager_id'] = null;
    //                 }
    //             } else {
    //                 $employeeData['reporting_manager_id'] = null;
    //             }

    //             $employee->fill($employeeData);
    //             $employee->save();

    //             // ONLINE MODE: Update Person table with personal data (first_name, last_name, etc.)
    //             // Personal information is stored in the persons table, accessed via organization_persons
    //             if ($employee->OrgPersons && $employee->OrgPersons->Person) {
    //                 $person = $employee->OrgPersons->Person;
                    
    //                 $personData = [
    //                     'first_name' => $request->first_name ?? $person->first_name,
    //                     'middle_name' => $request->middle_name ?? $person->middle_name,
    //                     'last_name' => $request->last_name ?? $person->last_name,
    //                     'full_name' => $request->full_name ?? $person->full_name,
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
    //             if ($employee->OrgPersons) {
    //                 $orgPersonData = [];
                    
    //                 if ($request->has('employee_code')) {
    //                     $orgPersonData['person_code'] = $request->employee_code;
    //                 }
                    
    //                 if ($request->has('date_of_joining')) {
    //                     $orgPersonData['organization_join_date'] = $request->date_of_joining;
    //                 }
                    
    //                 if (!empty($orgPersonData)) {
    //                     $employee->OrgPersons->update($orgPersonData);
    //                 }
    //             }


    //             // Handle Employee Documents - UPDATE section
    //             // ONLINE MODE: Use organization_person_id instead of employee_id
    //             if ($request->has('document')) {
    //                 foreach ($request->document as $index => $doc) {
    //                     $doc['organization_id'] = $org_id;
    //                     $doc['organization_person_id'] = $employee->organization_person_id;

    //                     // Handle file upload using array-based checking
    //                     $documentFiles = $request->file('document', []);
    //                     if (isset($documentFiles[$index]['document_url']) && $documentFiles[$index]['document_url'] instanceof \Illuminate\Http\UploadedFile) {
    //                         $file = $documentFiles[$index]['document_url'];
    //                         if ($file->isValid()) {
    //                             $path = $file->store('documents', 'public');
    //                             $doc['document_url'] = $path;
    //                         }
    //                     }

    //                     // Upsert logic
    //                     if (!empty($doc['person_document_id'])) {
    //                         $existingDoc = PersonDocument::where('person_document_id', $doc['person_document_id'])
    //                             ->where('organization_id', $org_id)
    //                             ->first();
    //                         if ($existingDoc) {
    //                             $existingDoc->update($doc);
    //                         } else {
    //                             PersonDocument::create($doc);
    //                         }
    //                     } else {
    //                         $createdDoc = PersonDocument::create($doc);
    //                         $doc['person_document_id'] = $createdDoc->person_document_id;
    //                     }

    //                     // Handle profile section links
    //                     if (!empty($doc['organization_person_profile_section_id'])) {
    //                         PersonDocumentSectionLink::where('person_document_id', $doc['person_document_id'])->delete();
    //                         foreach ($doc['organization_person_profile_section_id'] as $sectionId) {
    //                             PersonDocumentSectionLink::create([
    //                                 'person_document_id' => $doc['person_document_id'],
    //                                 'organization_id' => $org_id,
    //                                 'organization_person_profile_section_id' => $sectionId,
    //                                 'organization_entity_id' => $doc['organization_entity_id'] ?? null,
    //                             ]);
    //                         }
    //                     }
    //                 }
    //             }

    //             // Handle Employee Identification - UPDATE section
    //             // ONLINE MODE: Use organization_person_id and get person_id from OrganizationPerson
    //             if ($request->has('identification')) {
    //                 // Get person_id from OrganizationPerson
    //                 $organizationPerson = OrganizationPerson::where('organization_person_id', $employee->organization_person_id)
    //                     ->where('organization_id', $org_id)
    //                     ->first();
    //                 $personId = $organizationPerson ? $organizationPerson->person_id : null;

    //                 foreach ($request->identification as $index => $ident) {
    //                     $ident['organization_id'] = $org_id;
    //                     $ident['organization_person_id'] = $employee->organization_person_id;
    //                     if ($personId) {
    //                         $ident['person_id'] = (int) $personId;
    //                     }

    //                     // Handle file upload for identification - create or update PersonDocument (same as store2)
    //                     $identificationFiles = $request->file('identification', []);
    //                     if (isset($identificationFiles[$index]['person_document_file']) && $identificationFiles[$index]['person_document_file'] instanceof \Illuminate\Http\UploadedFile) {
    //                         $file = $identificationFiles[$index]['person_document_file'];
    //                         if ($file->isValid()) {
    //                             $path = $file->store('documents', 'public');
    //                             $fileSizeKB = round($file->getSize() / 1024, 2);

    //                             if (!empty($ident['person_document_id'])) {
    //                                 $existingDocument = PersonDocument::where('person_document_id', $ident['person_document_id'])
    //                                     ->where('organization_id', $org_id)
    //                                     ->first();

    //                                 if ($existingDocument) {
    //                                     if ($existingDocument->document_url) {
    //                                         Storage::disk('public')->delete($existingDocument->document_url);
    //                                     }
    //                                     $existingDocument->update([
    //                                         'document_name' => $file->getClientOriginalName() ?? 'Identification Document',
    //                                         'document_url' => $path,
    //                                         'document_size_kb' => $fileSizeKB,
    //                                     ]);
    //                                     $ident['person_document_id'] = $existingDocument->person_document_id;
    //                                 } else {
    //                                     $personDocument = PersonDocument::create([
    //                                         'organization_id' => $org_id,
    //                                         'organization_person_id' => $employee->organization_person_id,
    //                                         'organization_entity_id' => $ident['organization_entity_id'] ?? null,
    //                                         'document_name' => $file->getClientOriginalName() ?? 'Identification Document',
    //                                         'document_url' => $path,
    //                                         'document_size_kb' => $fileSizeKB,
    //                                         'is_identification' => 1,
    //                                     ]);
    //                                     $ident['person_document_id'] = $personDocument->person_document_id;
    //                                 }
    //                             } else {
    //                                 $personDocument = PersonDocument::create([
    //                                     'organization_id' => $org_id,
    //                                     'organization_person_id' => $employee->organization_person_id,
    //                                     'organization_entity_id' => $ident['organization_entity_id'] ?? null,
    //                                     'document_name' => $file->getClientOriginalName() ?? 'Identification Document',
    //                                     'document_url' => $path,
    //                                     'document_size_kb' => $fileSizeKB,
    //                                     'is_identification' => 1,
    //                                 ]);
    //                                 $ident['person_document_id'] = $personDocument->person_document_id;
    //                             }
    //                         }
    //                     }

    //                     // Upsert logic
    //                     if (!empty($ident['person_identification_id'])) {
    //                         $existingIdent = PersonIdentification::where('person_identification_id', $ident['person_identification_id'])
    //                             ->where('organization_id', $org_id)
    //                             ->first();
    //                         if ($existingIdent) {
    //                             $existingIdent->update($ident);
    //                         } else {
    //                             PersonIdentification::create($ident);
    //                         }
    //                     } else {
    //                         $createdIdent = PersonIdentification::create($ident);
    //                         $ident['person_identification_id'] = $createdIdent->person_identification_id;
    //                     }
    //                 }
    //             }



    //             // ONLINE MODE: Fetch related data using organization_person_id instead of employee_id
    //             $education = EmployeeEducation::where("organization_person_id", $employee->organization_person_id)->get();
    //             $language = EmployeeLanguage::where("organization_person_id", $employee->organization_person_id)->get();
    //             $family = EmployeeFamilyMember::where("organization_person_id", $employee->organization_person_id)->get();
    //             $address = EmployeeAddress::where("organization_person_id", $employee->organization_person_id)->get();
    //             $contact = EmployeeContact::where("organization_person_id", $employee->organization_person_id)->get();
    //             $experience = EmployeeExperience::where("organization_person_id", $employee->organization_person_id)->get();
    //             $medical = EmployeeMedical::where("organization_person_id", $employee->organization_person_id)->get();
    //             $payment_method = EmployeeBankAccount::where("organization_person_id", $employee->organization_person_id)->get();
    //             // Documents: exclude those used for identification (is_identification = 1)
    //             $document = PersonDocument::where("organization_person_id", $employee->organization_person_id)
    //                 ->where('organization_id', $org_id)
    //                 ->where(function ($q) {
    //                     $q->where('is_identification', '!=', 1)->orWhereNull('is_identification');
    //                 })
    //                 ->get();
    //             // Identification: include linked document (person_documents with is_identification = 1)
    //             $identification = PersonIdentification::with('personDocument')
    //                 ->where("organization_person_id", $employee->organization_person_id)
    //                 ->where('organization_id', $org_id)
    //                 ->get();

    //             return response()->json([
    //                 'message' => 'Employee updated successfully.',
    //                 'employee' => $this->transformEmployee($employee),
    //                 'education' => $education,
    //                 'language' => $language,
    //                 'family' => $family,
    //                 'address' => $address,
    //                 'contact' => $contact,
    //                 'experience' => $experience,
    //                 'medical' => $medical,
    //                 'payment_method' => $payment_method,
    //                 'document' => $document,
    //                 'identification' => $identification

    //             ], 200);

    //         } else {
    //             // CREATE
    //             $employee = new Employees();


    //             // for document   that is to be added   
    //             $employee->organization_id = $org_id;
    //             // Note: employee_code, first_name, etc. are now in organization_persons table
    //             $employee->organization_unit_id = $request->organization_unit_id;
    //             $employee->organization_department_location_id = $request->organization_department_location_id;
    //             $employee->organization_designation_id = $request->organization_designation_id;
    //             $employee->organization_employment_type_id = $request->organization_employment_type_id;
    //             $employee->organization_work_model_id = $request->organization_work_model_id;
    //             $employee->organization_work_shift_id = $request->organization_work_shift_id;


    //             $employee->organization_employment_status_id = $request->organization_employment_status_id;
    //               $employee->organization_employment_stage_id = $request->organization_employment_stage_id;
    //             // $employee->date_of_joining = $request->date_of_joining;
                
    //             // Store organization_person_id in reporting_manager_id (frontend sends organization_person_id)
    //             // If frontend sends employee_id, resolve to organization_person_id for storage
    //             if ($request->has('reporting_manager_id') && $request->reporting_manager_id !== null && $request->reporting_manager_id !== '') {
    //                 $managerEmployee = DB::table('employees')
    //                     ->where('organization_id', $org_id)
    //                     ->where(function ($q) {
    //                         $q->whereNull('is_deleted')
    //                             ->orWhere('is_deleted', 0);
    //                     })
    //                     ->where(function ($q) use ($request) {
    //                         $q->where('organization_person_id', $request->reporting_manager_id)
    //                             ->orWhere('employee_id', $request->reporting_manager_id);
    //                     })
    //                     ->first();
    //                 if ($managerEmployee) {
    //                     $employee->reporting_manager_id = $managerEmployee->organization_person_id;
    //                 } else {
    //                     $employee->reporting_manager_id = null;
    //                 }
    //             } else {
    //                 $employee->reporting_manager_id = null;
    //             }
                
    //             $employee->organization_entity_id = $request->organization_entity_id;
    //             $employee->organization_user_id = $request->organization_user_id;

    //             // Note: profile_image_url is stored in persons table, not employees table
    //             $employee->save();

    //             // ONLINE MODE: Create Person record with personal information
    //             // Personal data (name, DOB, gender, etc.) goes into the persons table
    //             $person = [
    //                 'first_name' => $request->first_name,
    //                 'middle_name' => $request->middle_name ?? null,
    //                 'last_name' => $request->last_name,
    //                 'full_name' => $request->full_name,
    //                 'date_of_birth' => $request->date_of_birth,
    //                 'gender' => $request->gender,
    //                 'marital_status' => $request->marital_status,
    //                       'organization_id'=>$org_id,
    //             ];

    //             // Handle profile image upload - stored in persons table
    //             if ($request->hasFile('profile_image_url') && $request->file('profile_image_url')->isValid()) {
    //                 $file = $request->file('profile_image_url');
    //                 $path = $file->store('persons', 'public');
    //                 $person['profile_image_url'] = $path; 
    //             } else {
    //                 $person['profile_image_url'] = $request->input('profile_image_url');
    //             }

    //             // Create Person record
    //             $createdperson = Person::create($person);

    //             // ONLINE MODE: Create OrganizationPerson record with organization-specific information
    //             // Organization-specific data (person_code, join_date) goes into organization_persons table
    //             $personorganization = OrganizationPerson::create([
    //                 'person_id' => $createdperson->person_id,
    //                 'organization_id' => $org_id,
    //                 'person_type_id' => 1, // Employee type
    //                 'person_code' => $request->employee_code, // employee_code maps to person_code
    //                 'organization_join_date' => $request->date_of_joining // date_of_joining maps to organization_join_date
    //             ]);

    //             // Link employee to organization_person_id
    //             $employee->organization_person_id = $personorganization->organization_person_id;
    //             $employee->save();

    //             // Handle Employee Documents - CREATE section
    //             // ONLINE MODE: Use organization_person_id instead of employee_id
    //             if ($request->has('document')) {
    //                 foreach ($request->document as $index => $doc) {
    //                     $doc['organization_id'] = $org_id;
    //                     $doc['organization_person_id'] = $employee->organization_person_id;

    //                     // Handle file upload using array-based checking
    //                     $documentFiles = $request->file('document', []);
    //                     if (isset($documentFiles[$index]['document_url']) && $documentFiles[$index]['document_url'] instanceof \Illuminate\Http\UploadedFile) {
    //                         $file = $documentFiles[$index]['document_url'];
    //                         if ($file->isValid()) {
    //                             $path = $file->store('documents', 'public');
    //                             $doc['document_url'] = $path;
    //                         }
    //                     }

    //                     if (!empty($doc['person_document_id'])) {
    //                         $existingDoc = PersonDocument::where('person_document_id', $doc['person_document_id'])
    //                             ->where('organization_id', $org_id)
    //                             ->first();
    //                         if ($existingDoc) {
    //                             $existingDoc->update($doc);
    //                         } else {
    //                             PersonDocument::create($doc);
    //                         }
    //                     } else {
    //                         $createdDoc = PersonDocument::create($doc);
    //                         $doc['person_document_id'] = $createdDoc->person_document_id;
    //                     }

    //                     if (!empty($doc['organization_person_profile_section_id'])) {
    //                         PersonDocumentSectionLink::where('person_document_id', $doc['person_document_id'])->delete();
    //                         foreach ($doc['organization_person_profile_section_id'] as $sectionId) {
    //                             PersonDocumentSectionLink::create([
    //                                 'person_document_id' => $doc['person_document_id'],
    //                                 'organization_id' => $org_id,
    //                                 'organization_person_profile_section_id' => $sectionId,
    //                                 'organization_entity_id' => $doc['organization_entity_id'] ?? null,
    //                             ]);
    //                         }
    //                     }
    //                 }
    //             }





    //             // Handle Employee Identification - CREATE section
    //             // ONLINE MODE: Use organization_person_id and get person_id from OrganizationPerson
    //             if ($request->has('identification')) {
    //                 // Get person_id from OrganizationPerson (already created above)
    //                 $personId = $personorganization->person_id ?? null;

    //                 foreach ($request->identification as $index => $ident) {
    //                     $ident['organization_id'] = $org_id;
    //                     $ident['organization_person_id'] = $employee->organization_person_id;
    //                     if ($personId) {
    //                         $ident['person_id'] = (int) $personId;
    //                     }

    //                     // Handle file upload for identification - create PersonDocument (same as store2)
    //                     $identificationFiles = $request->file('identification', []);
    //                     if (isset($identificationFiles[$index]['person_document_file']) && $identificationFiles[$index]['person_document_file'] instanceof \Illuminate\Http\UploadedFile) {
    //                         $file = $identificationFiles[$index]['person_document_file'];
    //                         if ($file->isValid()) {
    //                             $path = $file->store('documents', 'public');
    //                             $fileSizeKB = round($file->getSize() / 1024, 2);

    //                             $personDocument = PersonDocument::create([
    //                                 'organization_id' => $org_id,
    //                                 'organization_person_id' => $employee->organization_person_id,
    //                                 'organization_entity_id' => $ident['organization_entity_id'] ?? null,
    //                                 'document_name' => $file->getClientOriginalName() ?? 'Identification Document',
    //                                 'document_url' => $path,
    //                                 'document_size_kb' => $fileSizeKB,
    //                                 'is_identification' => 1,
    //                             ]);
    //                             $ident['person_document_id'] = $personDocument->person_document_id;
    //                         }
    //                     }

    //                     if (!empty($ident['person_identification_id'])) {
    //                         $existingIdent = PersonIdentification::where('person_identification_id', $ident['person_identification_id'])
    //                             ->where('organization_id', $org_id)
    //                             ->first();
    //                         if ($existingIdent) {
    //                             $existingIdent->update($ident);
    //                         } else {
    //                             PersonIdentification::create($ident);
    //                         }
    //                     } else {
    //                         $createdIdent = PersonIdentification::create($ident);
    //                         $ident['person_identification_id'] = $createdIdent->person_identification_id;
    //                     }
    //                 }
    //             }

    //             return response()->json([
    //                 'message' => 'Employee added successfully.',
    //                 'employee' => $this->transformEmployee($employee),
    //                 'education' => [],
    //                 'language' => [],
    //                 'family' => [],
    //                 'address' => [],
    //                 'contact' => [],
    //                 'experience' => [],
    //                 'medical' => [],
    //                 'payment_method' => [],
    //                 'document' => [],
    //                 'identification' => []
    //             ], 201);
    //         }

    //     } catch (\Exception $e) {
    //         return response()->json([
    //             'error' => 'Something went wrong.',
    //             'details' => $e->getMessage(),
    //         ], 500);
    //     }
    // }








        // new  code for tye persons 
    public function store1(Request $request, $org_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['message' => 'Unauthenticated'], 401);
            }
            $isUpdate = $request->has('employee_id') && !empty($request->employee_id);

            // Validation rules
            $coreValidation = Validator::make($request->all(), [
                'employee_code' => [
                    $isUpdate ? 'sometimes' : 'required',
                    'string',
                    'max:10',
                    Rule::unique('employees')->where(fn($q) => $q->where('organization_id', $org_id))
                        ->ignore($request->organization_person_id, 'organization_person_id')
                ],
                'first_name' => $isUpdate ? 'sometimes|string|max:30' : 'required|string|max:30',
                'middle_name' => 'nullable|string|max:30',
                'last_name' => 'nullable|string|max:30',
                'date_of_birth' => 'nullable|date|before:today',
                'gender' => 'nullable|in:Male,Female,Other',
                'marital_status' => 'nullable|in:Single,Married,Divorced,Widowed',
                'organization_unit_id' => 'nullable|integer|exists:organization_units,organization_unit_id',
                'organization_designation_id' => 'nullable|integer|exists:organization_designations,organization_designation_id',
                'organization_employment_type_id' => 'nullable|integer|exists:organization_employment_types,organization_employment_type_id',
                'organization_department_location_id' => 'nullable|integer|exists:organization_department_locations,organization_department_location_id',
                'organization_work_model_id' => 'nullable|integer|exists:organization_work_models,organization_work_model_id',
                'organization_work_shift_id' => 'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
                'organization_employment_status_id' => 'nullable|integer|exists:organization_employment_statuses,organization_employment_status_id',
                'organization_employment_stage_id' => 'nullable|integer|exists:organization_employment_stages,organization_employment_stage_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'date_of_joining' => 'nullable|date',
                'reporting_manager_id' => [
                    'nullable',
                    function ($attribute, $value, $fail) use ($org_id) {
                        // Allow empty string, null, or 0
                        if ($value === '' || $value === null || $value === 0 || $value === '0') {
                            return; // Allow empty string, null, or 0
                        }
                        if (!is_numeric($value)) {
                            $fail('The reporting manager id must be a valid number.');
                            return;
                        }
                        $personId = (int)$value;
                        if ($personId <= 0) {
                            $fail('The reporting manager id must be a positive number.');
                            return;
                        }
                        // Frontend may send organization_person_id (from dropdown) or employee_id (from loaded data)
                        // Accept either: look up by organization_person_id first, then by employee_id
                        $employee = DB::table('employees')
                            ->where('organization_id', $org_id)
                            ->where(function ($q) {
                                $q->whereNull('is_deleted')
                                    ->orWhere('is_deleted', 0);
                            }) // Exclude deleted employees (handle both NULL and 0)
                            ->where(function ($q) use ($personId) {
                                $q->where('organization_person_id', $personId)
                                    ->orWhere('employee_id', $personId);
                            })
                            ->first();
                        if (!$employee) {
                            $fail('The selected reporting manager is invalid or does not belong to this organization.');
                        }
                    },
                ],
                'organization_user_id' => 'nullable|integer|exists:organization_users,organization_user_id',
            ]);

            if ($coreValidation->fails()) {
                return response()->json(['errors' => $coreValidation->errors(), 'section' => 'employee'], 422);
            }

            if ($isUpdate) {
                // UPDATE
                $employee = Employees::with('OrgPersons.Person')->where('organization_id', $org_id)
                    ->where('organization_person_id', $request->organization_person_id)
                    ->first();

                if (!$employee) {
                    return response()->json(['message' => 'Employee not found.'], 404);
                }

                // Update Person table with personal data
                if ($employee->OrgPersons && $employee->OrgPersons->Person) {
                    $person = $employee->OrgPersons->Person;
                    
                    $personData = [
                        'first_name' => $request->first_name ?? $person->first_name,
                        'middle_name' => $request->middle_name ?? $person->middle_name,
                        'last_name' => $request->last_name ?? $person->last_name,
                        'full_name' => $request->full_name ?? $person->full_name,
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
                if ($employee->OrgPersons) {
                    $orgPersonData = [];
                    
                    if ($request->has('employee_code')) {
                        $orgPersonData['person_code'] = $request->employee_code;
                    }
                    
                    if ($request->has('date_of_joining')) {
                        $orgPersonData['organization_join_date'] = $request->date_of_joining;
                    }
                    
                    if (!empty($orgPersonData)) {
                        $employee->OrgPersons->update($orgPersonData);
                    }
                }

                // Update only non-personal data in employees table
                $employeeData = $request->except([
                    'profile_image_url', 
                    'employee_id',
                    'first_name',
                    'middle_name',
                    'last_name',
                    'full_name',
                    'date_of_birth',
                    'gender',
                    'marital_status',
                    'employee_code' // This is now person_code in organization_persons
                ]);

                // Store organization_person_id in reporting_manager_id (frontend sends organization_person_id)
                // If frontend sends employee_id, resolve to organization_person_id for storage
                if (isset($employeeData['reporting_manager_id']) && $employeeData['reporting_manager_id'] !== null && $employeeData['reporting_manager_id'] !== '') {
                    $managerEmployee = DB::table('employees')
                        ->where('organization_id', $org_id)
                        ->where(function ($q) {
                            $q->whereNull('is_deleted')
                                ->orWhere('is_deleted', 0);
                        })
                        ->where(function ($q) use ($employeeData) {
                            $q->where('organization_person_id', $employeeData['reporting_manager_id'])
                                ->orWhere('employee_id', $employeeData['reporting_manager_id']);
                        })
                        ->first();
                    if ($managerEmployee) {
                        $employeeData['reporting_manager_id'] = $managerEmployee->organization_person_id;
                    } else {
                        $employeeData['reporting_manager_id'] = null;
                    }
                } else {
                    $employeeData['reporting_manager_id'] = null;
                }

                $employee->fill($employeeData);
                $employee->save();


                // Handle Employee Documents - UPDATE section
                if ($request->has('document')) {
                    foreach ($request->document as $index => $doc) {
                        $doc['organization_id'] = $org_id;
                        $doc['organization_person_id'] = $employee->organization_person_id;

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
                        if (!empty($doc['person_document_id'])) {
                            $existingDoc = PersonDocument::where('person_document_id', $doc['person_document_id'])
                                ->where('organization_id', $org_id)
                                ->first();
                            if ($existingDoc) {
                                $existingDoc->update($doc);
                            } else {
                                PersonDocument::create($doc);
                            }
                        } else {
                            $createdDoc = PersonDocument::create($doc);
                            $doc['person_document_id'] = $createdDoc->person_document_id;
                        }

                        // Handle profile section links
                        if (!empty($doc['organization_person_profile_section_id'])) {
                            PersonDocumentSectionLink::where('person_document_id', $doc['person_document_id'])->delete();
                            foreach ($doc['organization_person_profile_section_id'] as $sectionId) {
                                PersonDocumentSectionLink::create([
                                    'person_document_id' => $doc['person_document_id'],
                                    'organization_id' => $org_id,
                                    'organization_person_profile_section_id' => $sectionId,
                                    'organization_entity_id' => $doc['organization_entity_id'] ?? null,
                                ]);
                            }
                        }
                    }
                }


                $education = EmployeeEducation::where("organization_person_id", $employee->organization_person_id)->get();
                $language = EmployeeLanguage::where("organization_person_id", $employee->organization_person_id)->get();
                $family = EmployeeFamilyMember::where("organization_person_id", $employee->organization_person_id)->get();
                $address = EmployeeAddress::where("organization_person_id", $employee->organization_person_id)->get();
                $contact = EmployeeContact::where("organization_person_id", $employee->organization_person_id)->get();
                $experience = EmployeeExperience::where("organization_person_id", $employee->organization_person_id)->get();
                $medical = EmployeeMedical::where("organization_person_id", $employee->organization_person_id)->get();
                $payment_method = EmployeeBankAccount::where("organization_person_id", $employee->organization_person_id)->get();
                $document = PersonDocument::where("organization_person_id", $employee->organization_person_id)->get();
                $identification = PersonIdentification::where("organization_person_id", $employee->organization_person_id)->get();

                return response()->json([
                    'message' => 'Employee updated successfully.',
                    'employee' => $this->transformEmployee($employee),
                    'education' => $education,
                    'language' => $language,
                    'family' => $family,
                    'address' => $address,
                    'contact' => $contact,
                    'experience' => $experience,
                    'medical' => $medical,
                    'payment_method' => $payment_method,
                    'document' => $document,
                    'identification' => $identification
                ], 200);
            } else {
                // CREATE
                $employee = new Employees();
                // for document   that is to be added   
                $employee->organization_id = $org_id;
                // $employee->employee_code = $request->employee_code;
                // $employee->first_name = $request->first_name;
                // $employee->middle_name = $request->middle_name;
                // $employee->last_name = $request->last_name;
                // $employee->date_of_birth = $request->date_of_birth;
                // $employee->gender = $request->gender;
                // $employee->marital_status = $request->marital_status;
                $employee->organization_unit_id = $request->organization_unit_id;
                $employee->organization_department_location_id = $request->organization_department_location_id;
                $employee->organization_designation_id = $request->organization_designation_id;
                $employee->organization_employment_type_id = $request->organization_employment_type_id;
                $employee->organization_work_model_id = $request->organization_work_model_id;
                $employee->organization_work_shift_id = $request->organization_work_shift_id;
                $employee->organization_employment_status_id = $request->organization_employment_status_id;
                $employee->organization_employment_stage_id = $request->organization_employment_stage_id;
                // $employee->date_of_joining = $request->date_of_joining;

                $employee->organization_entity_id = $request->organization_entity_id;
                
                // Store organization_person_id in reporting_manager_id (frontend sends organization_person_id)
                // If frontend sends employee_id, resolve to organization_person_id for storage
                if ($request->has('reporting_manager_id') && $request->reporting_manager_id !== null && $request->reporting_manager_id !== '') {
                    $managerEmployee = DB::table('employees')
                        ->where('organization_id', $org_id)
                        ->where(function ($q) {
                            $q->whereNull('is_deleted')
                                ->orWhere('is_deleted', 0);
                        })
                        ->where(function ($q) use ($request) {
                            $q->where('organization_person_id', $request->reporting_manager_id)
                                ->orWhere('employee_id', $request->reporting_manager_id);
                        })
                        ->first();
                    if ($managerEmployee) {
                        $employee->reporting_manager_id = $managerEmployee->organization_person_id;
                    } else {
                        $employee->reporting_manager_id = null;
                    }
                } else {
                    $employee->reporting_manager_id = null;
                }
                
                $employee->organization_user_id = $request->organization_user_id;

                // if ($request->hasFile('profile_image_url') && $request->file('profile_image_url')->isValid()) {
                //     $file = $request->file('profile_image_url');
                //     $path = $file->store('persons', 'public');
                //     $employee['profile_image_url'] = $path; // Store only relative path
                // } else {
                //     $employee['profile_image_url'] = $request->input('profile_image_url');
                // }

                $employee->save();


                //   create the 
                $person = [
                'first_name' => $request->first_name,
                'middle_name' => $request->middle_name ?? null,
                'last_name' => $request->last_name,
                'full_name' => $request->full_name,
                'date_of_birth' => $request->date_of_birth,
                'gender' => $request->gender,
                'marital_status' => $request->marital_status,
                'organization_id' => $org_id,
                

                ];

            if ($request->hasFile('profile_image_url') && $request->file('profile_image_url')->isValid()) {
                    $file = $request->file('profile_image_url');
                    $path = $file->store('persons', 'public');
                    $person['profile_image_url'] = $path; 
                } else {
                    $person['profile_image_url'] = $request->input('profile_image_url');
                }


             $createdperson= Person::create($person);


             $personorganization= OrganizationPerson::create([
                'person_id'=>$createdperson->person_id,
                'organization_id'=>$org_id,
                'person_type_id'=>1,
                'person_code'=>$request->employee_code,
                'organization_join_date'=>$request->date_of_joining
             ]);
            //  add add in the employees 

            $employee->organization_person_id= $personorganization->organization_person_id;
            $employee->save();


                // Handle Employee Documents - CREATE section
                if ($request->has('document')) {
                    foreach ($request->document as $index => $doc) {
                        $doc['organization_id'] = $org_id;
                        $doc['organization_person_id'] = $employee->organization_person_id;

                        // Handle file upload using array-based checking
                        $documentFiles = $request->file('document', []);
                        if (isset($documentFiles[$index]['document_url']) && $documentFiles[$index]['document_url'] instanceof \Illuminate\Http\UploadedFile) {
                            $file = $documentFiles[$index]['document_url'];
                            if ($file->isValid()) {
                                $path = $file->store('documents', 'public');
                                $doc['document_url'] = $path;
                            }
                        }

                        if (!empty($doc['person_document_id'])) {
                            $existingDoc = PersonDocument::where('person_document_id', $doc['person_document_id'])
                                ->where('organization_id', $org_id)
                                ->first();
                            if ($existingDoc) {
                                $existingDoc->update($doc);
                            } else {
                                PersonDocument::create($doc);
                            }
                        } else {
                            $createdDoc = PersonDocument::create($doc);
                            $doc['person_document_id'] = $createdDoc->person_document_id;
                        }

                        if (!empty($doc['organization_person_profile_section_id'])) {
                            PersonDocumentSectionLink::where('person_document_id', $doc['person_document_id'])->delete();
                            foreach ($doc['organization_person_profile_section_id'] as $sectionId) {
                                PersonDocumentSectionLink::create([
                                    'person_document_id' => $doc['person_document_id'],
                                    'organization_id' => $org_id,
                                    'organization_person_profile_section_id' => $sectionId,
                                    'organization_entity_id' => $doc['organization_entity_id'] ?? null,
                                ]);
                            }
                        }
                    }
                }


                return response()->json([
                    'message' => 'Employee added successfully.',
                    'employee' => $this->transformEmployee($employee),
                    'education' => [],
                    'language' => [],
                    'family' => [],
                    'address' => [],
                    'contact' => [],
                    'experience' => [],
                    'medical' => [],
                    'payment_method' => [],
                    'document' => [],
                    'identification' => []
                ], 201);
            }
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage(),
            ], 500);
        }
    }






    private function transformEmployee($employee)
    {
        $employeeArray = $employee->toArray();
        $employeeArray['profile_image_url'] = $employee->profile_image_url
            ? asset('storage/' . $employee->profile_image_url)
            : null;

        return $employeeArray;
    }


    public function store2(Request $request, $org_id)
    {
        try {

            $sections = [];
            $primaryKeys = [];

            if ($request->has('education'))
                $sections['education'] = EmployeeEducation::class;
            $primaryKeys['education'] = 'person_education_id';
            if ($request->has('language'))
                $sections['language'] = EmployeeLanguage::class;
            $primaryKeys['language'] = 'person_language_id';
            if ($request->has('family'))
                $sections['family'] = EmployeeFamilyMember::class;
            $primaryKeys['family'] = 'person_family_member_id';
            if ($request->has('address'))
                $sections['address'] = EmployeeAddress::class;
            $primaryKeys['address'] = 'person_address_id';
            if ($request->has('contact'))
                $sections['contact'] = EmployeeContact::class;
            $primaryKeys['contact'] = 'person_contact_id';
            if ($request->has('experience'))
                $sections['experience'] = EmployeeExperience::class;
            $primaryKeys['experience'] = 'person_experience_id';
            if ($request->has('medical'))
                $sections['medical'] = EmployeeMedical::class;
            $primaryKeys['medical'] = 'person_medical_id';
            if ($request->has('payment_method'))
                $sections['payment_method'] = EmployeeBankAccount::class;
            $primaryKeys['payment_method'] = 'employee_bank_account_id';
            if ($request->has('document'))
                $sections['document'] = PersonDocument::class;
            $primaryKeys['document'] = 'person_document_id';
            if ($request->has('identification'))
                $sections['identification'] = PersonIdentification::class;
            $primaryKeys['identification'] = 'person_identification_id';

            // ✅ Get organization_person_id from request (top-level or from any section)
            $organizationPersonId = $request->input('organization_person_id') 
                ?? $request->input('employee_id') // Fallback to employee_id if provided
                ?? null;
            
            // If not found at top level, try to get from any section's first entry
            if (!$organizationPersonId) {
                foreach ($sections as $sectionKey => $modelClass) {
                    $entries = $request->input($sectionKey);
                    if (is_array($entries) && !empty($entries) && isset($entries[0]['organization_person_id'])) {
                        $organizationPersonId = $entries[0]['organization_person_id'];
                        break;
                    }
                }
            }
            
            // If still not found, try to get from employee_id in request and look up the employee
            if (!$organizationPersonId && $request->has('employee_id')) {
                $employee = Employees::where('employee_id', $request->input('employee_id'))
                    ->where('organization_id', $org_id)
                    ->first();
                if ($employee && $employee->organization_person_id) {
                    $organizationPersonId = $employee->organization_person_id;
                }
            }
            
            // Final check - if still not found, return error
            if (!$organizationPersonId) {
                return response()->json([
                    'error' => 'Organization Person ID is required. Please provide organization_person_id in the request or in at least one section.',
                    'hint' => 'You can provide it at the top level of the request or in any section entry.'
                ], 400);
            }
            
            // Cast to integer
            $organizationPersonId = (int) $organizationPersonId;

            // Get person_id from OrganizationPerson table
            $organizationPerson = OrganizationPerson::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->first();
            $personId = $organizationPerson ? $organizationPerson->person_id : null;

            $sectionErrors = [];
            $validatedData = [];

            // 1️⃣ Validate entries
            foreach ($sections as $sectionKey => $modelClass) {
                $entries = $request->input($sectionKey);
                $validatedData[$sectionKey] = [];

                if (!is_array($entries))
                    continue;

                foreach ($entries as $index => $entry) {
                    // ✅ Always set organization_person_id from the one we found/validated
                    $entry['organization_person_id'] = $organizationPersonId;
                    
                    $validator = Validator::make($entry, $this->getValidationRules($sectionKey, $entry));
                    if ($validator->fails()) {
                        $sectionErrors[$sectionKey][$index] = $validator->errors();
                    } else {
                        // Ensure organization_person_id is set after validation
                        $entry['organization_person_id'] = $organizationPersonId;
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
                    // CRITICAL: Always set organization_id and organization_person_id first as integers
                    $entry['organization_id'] = (int) $org_id;
                    $entry['organization_person_id'] = (int) $organizationPersonId; // Force set organization_person_id
                    
                    // For identification section, also set person_id
                    if ($sectionKey === 'identification' && $personId) {
                        $entry['person_id'] = (int) $personId;
                    }
                    
                    // Convert empty strings to null for other fields (but preserve organization_id and organization_person_id)
                    // Also validate and normalize emergency_person_relation values to match ENUM
                    foreach ($entry as $key => $value) {
                        if ($value === '' && !in_array($key, ['organization_id', 'organization_person_id', 'person_family_member_id', 'person_education_id', 'person_language_id', 'person_address_id', 'person_contact_id', 'person_experience_id', 'person_medical_id', 'employee_bank_account_id', 'person_document_id', 'person_identification_id'])) {
                            $entry[$key] = null;
                        }
                        
                        // Validate emergency_person_relation values - convert invalid values to null or default
                        if (in_array($key, ['emergency_person_relation_1', 'emergency_person_relation_2']) && !empty($value)) {
                            $allowedValues = ['Parent', 'Spouse', 'Inlaws', 'Sibling', 'Child', 'Friend', 'Other'];
                            if (!in_array($value, $allowedValues)) {
                                // If value doesn't match ENUM, set to null or default to 'Other'
                                \Log::warning("Invalid emergency_person_relation value: {$value}. Setting to null.", [
                                    'key' => $key,
                                    'value' => $value,
                                    'entry' => $entry
                                ]);
                                $entry[$key] = null; // Set to null instead of invalid value
                            }
                        }
                    }
                    
                    // Double-check: Ensure organization_person_id is definitely set (in case it was null/empty)
                    if (empty($entry['organization_person_id']) || $entry['organization_person_id'] === '') {
                        $entry['organization_person_id'] = (int) $organizationPersonId;
                    }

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
                            if (!empty($entry['organization_person_profile_section_id'])) {
                                PersonDocumentSectionLink::where('person_document_id', $entry['person_document_id'])->delete();
                                foreach ($entry['organization_person_profile_section_id'] as $sectionId) {
                                    PersonDocumentSectionLink::create([
                                        'person_document_id' => $entry['person_document_id'],
                                        'organization_id' => $org_id,
                                        'organization_person_profile_section_id' => $sectionId,
                                        'organization_entity_id' => $entry['organization_entity_id'] ?? null,
                                    ]);
                                }
                            }
                        }

                        if ($sectionKey === 'identification') {
                            // Handle file upload for identification - create or update PersonDocument
                            $identificationFiles = $request->file('identification', []);
                            if (isset($identificationFiles[$index]['person_document_file']) && $identificationFiles[$index]['person_document_file'] instanceof \Illuminate\Http\UploadedFile) {
                                $file = $identificationFiles[$index]['person_document_file'];
                                if ($file->isValid()) {
                                    // Upload the file
                                    $path = $file->store('documents', 'public');
                                    
                                    // Get file size in KB
                                    $fileSizeKB = round($file->getSize() / 1024, 2);
                                    
                                    // Check if there's an existing person_document_id
                                    if (!empty($entry['person_document_id'])) {
                                        // Update existing PersonDocument
                                        $existingDocument = PersonDocument::where('person_document_id', $entry['person_document_id'])
                                            ->where('organization_id', $org_id)
                                            ->first();
                                        
                                        if ($existingDocument) {
                                            // Delete old file if exists
                                            if ($existingDocument->document_url) {
                                                Storage::disk('public')->delete($existingDocument->document_url);
                                            }
                                            
                                            // Update the document
                                            $existingDocument->update([
                                                'document_name' => $file->getClientOriginalName() ?? 'Identification Document',
                                                'document_url' => $path,
                                                'document_size_kb' => $fileSizeKB,
                                            ]);
                                            
                                            // Keep the existing person_document_id
                                            $entry['person_document_id'] = $existingDocument->person_document_id;
                                        } else {
                                            // Existing ID not found, create new
                                            $personDocument = PersonDocument::create([
                                                'organization_id' => $org_id,
                                                'organization_person_id' => (int) $organizationPersonId,
                                                'organization_entity_id' => $entry['organization_entity_id'] ?? null,
                                                'document_name' => $file->getClientOriginalName() ?? 'Identification Document',
                                                'document_url' => $path,
                                                'document_size_kb' => $fileSizeKB,
                                                'is_identification'=>1,
                                            ]);
                                            
                                            $entry['person_document_id'] = $personDocument->person_document_id;
                                        }
                                    } else {
                                        // No existing document, create new PersonDocument
                                        $personDocument = PersonDocument::create([
                                            'organization_id' => $org_id,
                                            'organization_person_id' => (int) $organizationPersonId,
                                            'organization_entity_id' => $entry['organization_entity_id'] ?? null,
                                            'document_name' => $file->getClientOriginalName() ?? 'Identification Document',
                                            'document_url' => $path,
                                            'document_size_kb' => $fileSizeKB,
                                        ]);
                                        
                                        // Set person_document_id in the entry
                                        $entry['person_document_id'] = $personDocument->person_document_id;
                                    }
                                }
                            }
                        }

                        // Final check: Ensure organization_person_id is set before filling
                        $entry['organization_person_id'] = (int) $organizationPersonId;
                        $entry['organization_id'] = (int) $org_id;
                        
                        // Use only fillable fields to avoid mass assignment issues
                        $modelFillable = (new $modelClass)->getFillable();
                        $fillableData = array_intersect_key($entry, array_flip($modelFillable));
                        
                        // CRITICAL: Always ensure organization_person_id and organization_id are set
                        // Even if they were filtered out by array_intersect_key
                        $fillableData['organization_person_id'] = (int) $organizationPersonId;
                        $fillableData['organization_id'] = (int) $org_id;
                        
                        // CRITICAL for contact section: Ensure emergency_person_relation fields are included if they exist in entry
                        if ($sectionKey === 'contact') {
                            if (isset($entry['emergency_person_relation_2']) && in_array('emergency_person_relation_2', $modelFillable)) {
                                $fillableData['emergency_person_relation_2'] = $entry['emergency_person_relation_2'];
                            }
                            if (isset($entry['emergency_person_relation_1']) && in_array('emergency_person_relation_1', $modelFillable)) {
                                $fillableData['emergency_person_relation_1'] = $entry['emergency_person_relation_1'];
                            }
                        }
                        
                        // Log for debugging - especially for address and contact sections
                        if ($sectionKey === 'address') {
                            \Log::info("Updating ADDRESS - Detailed Debug", [
                                'organization_person_id' => $fillableData['organization_person_id'] ?? 'MISSING',
                                'organization_id' => $fillableData['organization_id'] ?? 'MISSING',
                                'entry_organization_person_id' => $entry['organization_person_id'] ?? 'MISSING',
                                'organizationPersonId_var' => $organizationPersonId,
                                'fillable_keys' => array_keys($fillableData),
                                'model_fillable' => $modelFillable,
                                'fillableData' => $fillableData,
                                'entry_keys' => array_keys($entry),
                                'model_id' => $model->{$primaryKeys[$sectionKey]} ?? 'N/A'
                            ]);
                        } elseif ($sectionKey === 'contact') {
                            \Log::info("Updating CONTACT - Detailed Debug", [
                                'organization_person_id' => $fillableData['organization_person_id'] ?? 'MISSING',
                                'organization_id' => $fillableData['organization_id'] ?? 'MISSING',
                                'entry_organization_person_id' => $entry['organization_person_id'] ?? 'MISSING',
                                'organizationPersonId_var' => $organizationPersonId,
                                'fillable_keys' => array_keys($fillableData),
                                'model_fillable' => $modelFillable,
                                'emergency_person_relation_1' => $fillableData['emergency_person_relation_1'] ?? 'MISSING',
                                'emergency_person_relation_2' => $fillableData['emergency_person_relation_2'] ?? 'MISSING',
                                'entry_emergency_person_relation_2' => $entry['emergency_person_relation_2'] ?? 'MISSING',
                                'fillableData' => $fillableData,
                                'entry_keys' => array_keys($entry),
                                'model_id' => $model->{$primaryKeys[$sectionKey]} ?? 'N/A'
                            ]);
                        } else {
                            \Log::info("Updating {$sectionKey}", [
                                'organization_person_id' => $fillableData['organization_person_id'] ?? 'MISSING',
                                'organization_id' => $fillableData['organization_id'] ?? 'MISSING',
                                'fillable_keys' => array_keys($fillableData),
                                'model_fillable' => $modelFillable
                            ]);
                        }
                        
                        // Use fill and save with explicit assignment
                        $model->fill($fillableData);
                        $model->organization_person_id = (int) $organizationPersonId; // Force set again
                        $model->organization_id = (int) $org_id; // Force set again
                        
                        // For identification section, also set person_id
                        if ($sectionKey === 'identification' && $personId) {
                            $model->person_id = (int) $personId;
                        }
                        
                        // CRITICAL for contact: Force set emergency_person_relation fields if they exist in entry
                        if ($sectionKey === 'contact') {
                            if (isset($entry['emergency_person_relation_2'])) {
                                $model->emergency_person_relation_2 = $entry['emergency_person_relation_2'];
                            }
                            if (isset($entry['emergency_person_relation_1'])) {
                                $model->emergency_person_relation_1 = $entry['emergency_person_relation_1'];
                            }
                        }
                        
                        $model->save();
                        
                        // Double-check after update
                        if ($sectionKey === 'address') {
                            $model->refresh();
                            \Log::info("ADDRESS Updated - Verification", [
                                'model_id' => $model->{$primaryKeys[$sectionKey]},
                                'saved_organization_person_id' => $model->organization_person_id ?? 'MISSING',
                                'saved_organization_id' => $model->organization_id ?? 'MISSING'
                            ]);
                        }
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

                        if ($sectionKey === 'identification') {
                            // Handle file upload for identification - create PersonDocument
                            $identificationFiles = $request->file('identification', []);
                            if (isset($identificationFiles[$index]['person_document_file']) && $identificationFiles[$index]['person_document_file'] instanceof \Illuminate\Http\UploadedFile) {
                                $file = $identificationFiles[$index]['person_document_file'];
                                if ($file->isValid()) {
                                    // Upload the file
                                    $path = $file->store('documents', 'public');
                                    
                                    // Get file size in KB
                                    $fileSizeKB = round($file->getSize() / 1024, 2);
                                    
                                    // Create new PersonDocument record
                                    $personDocument = PersonDocument::create([
                                        'organization_id' => $org_id,
                                        'organization_person_id' => (int) $organizationPersonId,
                                        'organization_entity_id' => $entry['organization_entity_id'] ?? null,
                                        'document_name' => $file->getClientOriginalName() ?? 'Identification Document',
                                        'document_url' => $path,
                                        'document_size_kb' => $fileSizeKB,
                                        'is_identification'=>1,
                                    ]);
                                    
                                    // Set person_document_id in the entry
                                    $entry['person_document_id'] = $personDocument->person_document_id;
                                }
                            }
                        }

                        // Final check: Ensure organization_person_id is set before creating
                        $entry['organization_person_id'] = (int) $organizationPersonId;
                        $entry['organization_id'] = (int) $org_id;
                        
                        // For identification section, also set person_id
                        if ($sectionKey === 'identification' && $personId) {
                            $entry['person_id'] = (int) $personId;
                        }
                        
                        // Use only fillable fields to avoid mass assignment issues
                        $modelFillable = (new $modelClass)->getFillable();
                        $fillableData = array_intersect_key($entry, array_flip($modelFillable));
                        
                        // CRITICAL: Always ensure organization_person_id and organization_id are set
                        // Even if they were filtered out by array_intersect_key
                        $fillableData['organization_person_id'] = (int) $organizationPersonId;
                        $fillableData['organization_id'] = (int) $org_id;
                        
                        // For identification section, also set person_id
                        if ($sectionKey === 'identification' && $personId) {
                            $fillableData['person_id'] = (int) $personId;
                        }
                        
                        // CRITICAL for contact section: Ensure emergency_person_relation fields are included if they exist in entry
                        if ($sectionKey === 'contact') {
                            if (isset($entry['emergency_person_relation_2']) && in_array('emergency_person_relation_2', $modelFillable)) {
                                $fillableData['emergency_person_relation_2'] = $entry['emergency_person_relation_2'];
                            }
                            if (isset($entry['emergency_person_relation_1']) && in_array('emergency_person_relation_1', $modelFillable)) {
                                $fillableData['emergency_person_relation_1'] = $entry['emergency_person_relation_1'];
                            }
                        }
                        
                        // Log for debugging - especially for address and contact sections
                        if ($sectionKey === 'address') {
                            \Log::info("Creating ADDRESS - Detailed Debug", [
                                'organization_person_id' => $fillableData['organization_person_id'] ?? 'MISSING',
                                'organization_id' => $fillableData['organization_id'] ?? 'MISSING',
                                'entry_organization_person_id' => $entry['organization_person_id'] ?? 'MISSING',
                                'organizationPersonId_var' => $organizationPersonId,
                                'fillable_keys' => array_keys($fillableData),
                                'model_fillable' => $modelFillable,
                                'fillableData' => $fillableData,
                                'entry_keys' => array_keys($entry)
                            ]);
                        } else {
                            \Log::info("Creating {$sectionKey}", [
                                'organization_person_id' => $fillableData['organization_person_id'] ?? 'MISSING',
                                'organization_id' => $fillableData['organization_id'] ?? 'MISSING',
                                'fillable_keys' => array_keys($fillableData),
                                'model_fillable' => $modelFillable
                            ]);
                        }
                        
                        // Use create with explicit assignment to ensure organization_person_id is saved
                        // Create the model first
                        $model = $modelClass::create($fillableData);
                        
                        // Force set organization_person_id again after creation (in case it wasn't saved)
                        if ($model->organization_person_id != $organizationPersonId) {
                            $model->organization_person_id = (int) $organizationPersonId;
                            $model->organization_id = (int) $org_id;
                            $model->save();
                        }
                        
                        // For identification section, also set person_id after creation
                        if ($sectionKey === 'identification' && $personId && $model->person_id != $personId) {
                            $model->person_id = (int) $personId;
                            $model->save();
                        }
                        
                        // CRITICAL for contact: Force set emergency_person_relation_2 if it exists in entry and wasn't saved
                        if ($sectionKey === 'contact' && isset($entry['emergency_person_relation_2'])) {
                            $model->emergency_person_relation_2 = $entry['emergency_person_relation_2'];
                            $model->save();
                        }
                        if ($sectionKey === 'contact' && isset($entry['emergency_person_relation_1'])) {
                            $model->emergency_person_relation_1 = $entry['emergency_person_relation_1'];
                            $model->save();
                        }
                        
                        // Double-check after creation
                        if ($sectionKey === 'address') {
                            $model->refresh();
                            \Log::info("ADDRESS Created - Verification", [
                                'model_id' => $model->{$primaryKeys[$sectionKey]},
                                'saved_organization_person_id' => $model->organization_person_id ?? 'MISSING',
                                'saved_organization_id' => $model->organization_id ?? 'MISSING',
                                'expected_organization_person_id' => $organizationPersonId,
                                'fillableData_organization_person_id' => $fillableData['organization_person_id'] ?? 'MISSING'
                            ]);
                        }

                            if ($sectionKey === 'document' && !empty($entry['organization_person_profile_section_id'])) {
                            foreach ($entry['organization_person_profile_section_id'] as $sectionId) {
                                PersonDocumentSectionLink::create([
                                    'person_document_id' => $model->person_document_id,
                                    'organization_id' => $org_id,
                                    'organization_person_profile_section_id' => $sectionId,
                                    'organization_entity_id' => $entry['organization_entity_id'] ?? null,
                                ]);
                            }
                        }
                    }
                }
            }

            DB::commit();

            return response()->json([
                'message' => 'Employee sections saved successfully.',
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
    public function getEmployeeById(Request $request, $org_id, $organization_person_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds =
                $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['message' => 'Unauthenticated'], 401);
            }

            // Main employee data
            // First try to find by organization_person_id
            $employee = Employees::with([
                'workmodel',
                'OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id); // ✅ Only same organization
                },
                'OrgPersons.Person', 
                'departmentLocation.department', 
                'Stages'
            ])->where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)
                ->first();

            // If not found, try to find by employee_id (for backward compatibility)
            if (!$employee && is_numeric($organization_person_id)) {
                $employee = Employees::with([
                    'workmodel',
                    'OrgPersons' => function($query) use ($org_id) {
                        $query->where('organization_id', $org_id);
                    },
                    'OrgPersons.Person', 
                    'departmentLocation.department', 
                    'Stages'
                ])->where('employee_id', $organization_person_id)
                    ->where('organization_id', $org_id)
                    ->first();
            }

            if (!$employee) {
                return response()->json([
                    'message' => 'Employee not found.'
                ], 404);
            }

            // ✅ Use the employee's actual organization_person_id (not the parameter which might be employee_id)
            $actualOrgPersonId = $employee->organization_person_id;
            
            if (!$actualOrgPersonId) {
                return response()->json([
                    'error' => 'Employee does not have organization_person_id set. Please update the employee record.',
                    'employee_id' => $employee->employee_id,
                    'message' => 'The employee record exists but organization_person_id is missing.'
                ], 400);
            }

            // ✅ Fetch all related data using the actual organization_person_id
            // Log for debugging
            \Log::info('Fetching employee related data', [
                'employee_id' => $employee->employee_id,
                'organization_person_id' => $actualOrgPersonId,
                'org_id' => $org_id
            ]);

            $education = EmployeeEducation::with(['degree', 'stream'])->where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)->get();
            $language = EmployeeLanguage::where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)->get();
            $family = EmployeeFamilyMember::where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)->get();
            $address = EmployeeAddress::with('city')->where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)->get();
            $contact = EmployeeContact::where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)->get();
            $experience = EmployeeExperience::where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)->get();
            $medical = EmployeeMedical::where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)->get();
            $payment_method = EmployeeBankAccount::where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)->get();
            // Documents: exclude those used for identification (is_identification = 1)
            $document = PersonDocument::with('SectionLink.ProfileSection')
                ->where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)
                ->where(function ($q) {
                    $q->where('is_identification', '!=', 1)->orWhereNull('is_identification');
                })
                ->get();

            // Identification: include linked document (person_documents with is_identification = 1)
            $identification = PersonIdentification::with('personDocument')
                ->where('organization_person_id', $actualOrgPersonId)
                ->where('organization_id', $org_id)
                ->get();

            // Append reporting_manager_name (reporting_manager_id stores organization_person_id)
            if ($employee->reporting_manager_id) {
                $managerOrgPerson = OrganizationPerson::with('Person')->find($employee->reporting_manager_id);
                $managerPerson = $managerOrgPerson?->Person;
                $employee->reporting_manager_name = $managerPerson ? trim(
                    ($managerPerson->first_name ?? '') . ' ' .
                    ($managerPerson->middle_name ?? '') . ' ' .
                    ($managerPerson->last_name ?? '')
                ) : '';
                $employee->reporting_manager_person_code = $managerOrgPerson?->person_code ?? '';
            } else {
                $employee->reporting_manager_name = '';
                $employee->reporting_manager_person_code = '';
            }

            // Return everything
            return response()->json([
                'employee' => $employee,
                'education' => $education,
                'language' => $language,
                'family' => $family,
                'address' => $address,
                'contact' => $contact,
                'experience' => $experience,
                'medical' => $medical,
                'payment_method' => $payment_method,
                'document' => $document,
                'identification' => $identification
            ], 200);
        } catch (\Exception $e) {

            return response()->json([
                'error' => 'Something went wrong.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function transferEmployee(Request $request, $org_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['message' => 'Unauthenticated'], 401);
            }

            // Validate request
            $validator = Validator::make($request->all(), [
                'employee_id' => 'required|integer|exists:employees,employee_id',
                'target_organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $employeeId = $request->employee_id;
            $targetOrgId = $request->target_organization_id;

            // Check if target organization belongs to the same client
            if (!in_array($targetOrgId, $organizationIds)) {
                return response()->json(['message' => 'Target organization does not belong to your client'], 403);
            }

            // Check if employee exists in source organization
            $employee = Employees::where('employee_id', $employeeId)
                ->where('organization_id', $org_id)
                ->first();

            if (!$employee) {
                return response()->json(['message' => 'Employee not found in source organization'], 404);
            }

            // Check if employee code already exists in target organization
            $existingEmployee = Employees::where('employee_code', $employee->employee_code)
                ->where('organization_id', $targetOrgId)
                ->first();

            if ($existingEmployee) {
                return response()->json([
                    'message' => 'Employee code already exists in target organization',
                    'errors' => ['employee_code' => ['This employee code is already in use in the target organization']]
                ], 422);
            }

            DB::beginTransaction();

            // Update employee organization
            $employee->organization_id = $targetOrgId;

            // Reset organization-specific fields that may not exist in target org
            $employee->organization_unit_id = null;
            $employee->organization_department_location_id = null;
            $employee->organization_designation_id = null;
            $employee->organization_employment_type_id = null;
            $employee->organization_work_model_id = null;
            $employee->organization_work_shift_id = null;
            $employee->organization_employment_status_id = null;
            $employee->organization_employment_stage_id = null;
            $employee->reporting_manager_id = null;
            $employee->organization_user_id = null;

            $employee->save();

            // Get organization_person_id from employee
            $employee = Employees::where('employee_id', $employeeId)->first();
            if (!$employee || !$employee->organization_person_id) {
                return response()->json([
                    'error' => 'Employee not found or missing organization_person_id'
                ], 404);
            }
            $organizationPersonId = $employee->organization_person_id;

            // Update all related records using organization_person_id
            EmployeeEducation::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);

            EmployeeLanguage::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);

            EmployeeFamilyMember::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);

            EmployeeAddress::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);

            EmployeeContact::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);

            EmployeeExperience::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);

            EmployeeMedical::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);

            EmployeeBankAccount::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);

            PersonDocument::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);

            PersonDocumentSectionLink::where('organization_id', $org_id)
                ->whereIn('person_document_id', function ($query) use ($organizationPersonId) {
                    $query->select('person_document_id')
                        ->from('person_documents')
                        ->where('organization_person_id', $organizationPersonId);
                })
                ->update(['organization_id' => $targetOrgId]);

            PersonIdentification::where('organization_person_id', $organizationPersonId)
                ->where('organization_id', $org_id)
                ->update(['organization_id' => $targetOrgId]);



            DB::commit();

            return response()->json([
                'message' => 'Employee transferred successfully',
                'employee' => $employee
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Something went wrong during transfer',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function copyEmployee(Request $request, $org_id)
    {
        $user = Auth::guard('applicationusers')->user();
        $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

        if (!in_array($org_id, $organizationIds)) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        // ✅ Validate request
        $validator = Validator::make($request->all(), [
            'from_employee_id' => 'required|integer|exists:employees,employee_id',
            'from_organization_id' => 'required|integer|exists:organizations,organization_id',
            'to_employee_id' => 'required|integer|exists:employees,employee_id',
            'to_organization_id' => 'required|integer|exists:organizations,organization_id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $fromEmployeeId = $request->from_employee_id;
        $fromOrgId = $request->from_organization_id;
        $toEmployeeId = $request->to_employee_id;
        $toOrgId = $request->to_organization_id;

        // ✅ Ensure both orgs belong to same client
        if (!in_array($fromOrgId, $organizationIds) || !in_array($toOrgId, $organizationIds)) {
            return response()->json(['message' => 'Organizations must belong to your client'], 403);
        }

        // ✅ Check source and target employee existence
        $sourceEmployee = Employees::where('employee_id', $fromEmployeeId)
            ->where('organization_id', $fromOrgId)
            ->first();

        $targetEmployee = Employees::where('employee_id', $toEmployeeId)
            ->where('organization_id', $toOrgId)
            ->first();

        if (!$sourceEmployee) {
            return response()->json(['message' => 'Source employee not found in source organization'], 404);
        }
        if (!$targetEmployee) {
            return response()->json(['message' => 'Target employee not found in target organization'], 404);
        }

        try {
            // ✅ use Illuminate\Support\Facades\DB;::transaction() for automatic rollback on any error
            $result = DB::transaction(function () use ($sourceEmployee, $targetEmployee, $fromEmployeeId, $fromOrgId, $toEmployeeId, $toOrgId) {

                // ✅ Update target employee with source personal details
                $personalFields = [
                    'first_name',
                    'middle_name',
                    'last_name',
                    'employee_code',
                    'date_of_birth',
                    'gender',
                    'marital_status',
                    'profile_image_url'
                ];
                foreach ($personalFields as $field) {
                    $targetEmployee->$field = $sourceEmployee->$field;
                }
                $targetEmployee->save();

                // ✅ Related models to copy
                $relatedModels = [
                    EmployeeEducation::class,
                    EmployeeLanguage::class,
                    EmployeeFamilyMember::class,
                    EmployeeAddress::class,
                    EmployeeContact::class,
                    EmployeeExperience::class,
                    EmployeeMedical::class,
                    EmployeeBankAccount::class,
                    PersonDocument::class,
                    PersonIdentification::class,
                ];

                // Get organization_person_id for both employees
                $fromOrgPersonId = $sourceEmployee->organization_person_id;
                $toOrgPersonId = $targetEmployee->organization_person_id;

                if (!$fromOrgPersonId || !$toOrgPersonId) {
                    throw new \Exception('Missing organization_person_id for source or target employee');
                }

                // ✅ Delete + copy related data using organization_person_id
                foreach ($relatedModels as $model) {
                    $model::where('organization_person_id', $toOrgPersonId)
                        ->where('organization_id', $toOrgId)
                        ->delete();

                    $model::where('organization_person_id', $fromOrgPersonId)
                        ->where('organization_id', $fromOrgId)
                        ->get()
                        ->each(function ($record) use ($toOrgPersonId, $toOrgId) {
                            $newRecord = $record->replicate();
                            $newRecord->organization_person_id = $toOrgPersonId;
                            $newRecord->organization_id = $toOrgId;
                            $newRecord->save();
                        });
                }

                // ✅ Delete target documents and section links
                $existingDocuments = PersonDocument::where('organization_person_id', $toOrgPersonId)
                    ->where('organization_id', $toOrgId)
                    ->get();

                foreach ($existingDocuments as $doc) {
                    PersonDocumentSectionLink::where('person_document_id', $doc->person_document_id)
                        ->where('organization_id', $toOrgId)
                        ->delete();
                }

                PersonDocument::where('organization_person_id', $toOrgPersonId)
                    ->where('organization_id', $toOrgId)
                    ->delete();

                $existingIdentifications = PersonIdentification::where('organization_person_id', $toOrgPersonId)
                    ->where('organization_id', $toOrgId)
                    ->get();

                foreach ($existingIdentifications as $identification) {
                    PersonIdentificationSectionLink::where('person_identification_id', $identification->person_identification_id)
                        ->where('organization_id', $toOrgId)
                        ->delete();
                }

                PersonIdentification::where('organization_person_id', $toOrgPersonId)
                    ->where('organization_id', $toOrgId)
                    ->delete();

                // ✅ Copy source documents + section links
                $documents = PersonDocument::where('organization_person_id', $fromOrgPersonId)
                    ->where('organization_id', $fromOrgId)
                    ->get();

                foreach ($documents as $document) {
                    $oldDocumentId = $document->person_document_id;
                    $newDocument = $document->replicate();
                    $newDocument->organization_person_id = $toOrgPersonId;
                    $newDocument->organization_id = $toOrgId;
                    $newDocument->save();

                    $newDocumentId = $newDocument->person_document_id;

                    PersonDocumentSectionLink::where('person_document_id', $oldDocumentId)
                        ->where('organization_id', $fromOrgId)
                        ->get()
                        ->each(function ($link) use ($toOrgId, $newDocumentId) {
                            $newLink = $link->replicate();
                            $newLink->person_document_id = $newDocumentId;
                            $newLink->organization_id = $toOrgId;
                            $newLink->save();
                        });
                }

                return $targetEmployee->fresh();
            });

            // ✅ All operations successful, transaction committed
            return response()->json([
                'message' => 'Person details copied successfully to target person',
                'source_employee' => $sourceEmployee,
                'updated_target_employee' => $result,
            ], 200);
        } catch (\Throwable $e) {
            // ✅ Automatically rolled back if exception occurred
            return response()->json([
                'error' => 'Something went wrong during copy person',
                'details' => $e->getMessage(),
            ], 500);
        }
    }
}
