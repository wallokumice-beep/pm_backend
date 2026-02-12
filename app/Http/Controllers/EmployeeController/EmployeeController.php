<?php

namespace App\Http\Controllers\EmployeeController;

use App\Models\EmployeesModel\EmployeeExit;
use App\Models\OrganizationModel\Organization;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\OrganizationModel\OrganizationDepartmentLocation;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\EmployeesModel\Employees;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;

class EmployeeController extends Controller
{


    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
    }


    public function indexWithFilters(Request $request, $org_id)
    {
    
        try {
            $user = Auth::guard('applicationusers')->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated. Please log in.'
                ], 401);
            }

            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'success' => false,
                    'messages' => 'Unauthenticated - Invalid organization access'
                ], 401);
            }

            /**
             * -----------------------------------------------------------------------------------
             * ALWAYS call metadata engine — even if filters are empty
             * -----------------------------------------------------------------------------------
             */
            $metadataRequest = new Request([
                'module_id'       => 'employees',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'employee_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'asc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'employees');
//  return ["juuuuuuuuuhhh",$metadataResponse];
           
            $metaData = json_decode($metadataResponse->getContent(), true);

            // ✅ CHECK if response was successful before accessing 'data'
            if (!isset($metaData['success']) || $metaData['success'] === false) {
                // Log the error for debugging
                Log::error('Metadata engine failed', [
                    'response' => $metaData,
                    'request' => $metadataRequest->all()
                ]);
                
                // Fallback: Try to get employees directly if metadata engine fails
                // Exclude employees with employment_status = "Exited"
                $employees = Employees::where('organization_id', $org_id)
                    ->where(function($query) {
                        $query->whereNull('organization_employment_status_id')
                              ->orWhereHas('employmentsatus', function ($statusQuery) {
                                  $statusQuery->where('employment_status_name', '!=', 'Exited');
                              });
                    })
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                
                if (empty($employees)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch employee data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => [
                            'page' => $request->input('page', 1),
                            'limit' => $request->input('pageSize', 10),
                            'total' => 0,
                            'totalPages' => 0,
                            'hasPrev' => false,
                            'hasNext' => false
                        ]
                    ], 200);
                }
                
                // Set default pagination for fallback case
                $metaData['pagination'] = [
                    'page' => $request->input('page', 1),
                    'limit' => $request->input('pageSize', 10),
                    'total' => count($employees),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ];
            } else {
                // ✅ Now safe to access 'data'
                $employees = $metaData['data'] ?? [];
                
                // Filter out employees with employment_status = "Exited"
                $employees = collect($employees)->filter(function($emp) {
                    $empArray = is_array($emp) ? $emp : (array) $emp;
                    $employmentStatus = $empArray['employment_status'] ?? $empArray['employment_status_name'] ?? '';
                    return strtolower($employmentStatus) !== 'exited';
                })->values()->toArray();
                
                // Update pagination total after filtering
                if (isset($metaData['pagination'])) {
                    $metaData['pagination']['total'] = count($employees);
                    $metaData['pagination']['totalPages'] = ceil(count($employees) / ($metaData['pagination']['limit'] ?? 10));
                } else {
                    $metaData['pagination'] = [
                        'page' => $request->input('page', 1),
                        'limit' => $request->input('pageSize', 10),
                        'total' => count($employees),
                        'totalPages' => ceil(count($employees) / $request->input('pageSize', 10)),
                        'hasPrev' => false,
                        'hasNext' => false
                    ];
                }
                
       
            }
            
      
            // $formattedEmployees = collect($employees)->map(function ($emp) use ($personDataMap, $reportingManagerPersonMap, $departmentDesignationMap, $contactLocationMap) {
            //     // Handle both array and object formats from metadata engine
            //     $empArray = is_array($emp) ? $emp : (array) $emp;
                
            //     $employeeId = $empArray['employee_id'] ?? null;
            //     // Get organization_person_id from metadata engine response first (primary source)
            //     $organizationPersonId = $empArray['organization_person_id'] ?? null;
                
            //     // Get personData using organization_person_id (metadata engine returns organization_persons)
            //     $personData = $organizationPersonId && isset($personDataMap[$organizationPersonId]) ? $personDataMap[$organizationPersonId] : null;
            //     // Fallback: try using employee_id if available (for backward compatibility)
            //     if (!$personData && $employeeId && isset($personDataMap[$employeeId])) {
            //         $personData = $personDataMap[$employeeId];
            //     }
                
            //     $deptDesigData = $employeeId && isset($departmentDesignationMap[$employeeId]) ? $departmentDesignationMap[$employeeId] : null;
            //     if (!$organizationPersonId) {
            //         $organizationPersonId = $empArray['organization_person_id'] ?? null;
            //     }
                
            //     // Get department, designation, and other related fields from our query or metadata engine
            //     $departmentName = null;
            //     $designationName = null;
            //     $organizationUnitName = null;
            //     $employmentTypeName = null;
            //     $workModelName = null;
            //     $workShiftName = null;
            //     $employmentStatusName = null;
            //     $employmentStageName = null;
                
            //     if ($deptDesigData) {
            //         $departmentName = is_object($deptDesigData) ? ($deptDesigData->department_name ?? null) : ($deptDesigData['department_name'] ?? null);
            //         $designationName = is_object($deptDesigData) ? ($deptDesigData->designation_name ?? null) : ($deptDesigData['designation_name'] ?? null);
            //         $organizationUnitName = is_object($deptDesigData) ? ($deptDesigData->organization_unit_name ?? null) : ($deptDesigData['organization_unit_name'] ?? null);
            //         $employmentTypeName = is_object($deptDesigData) ? ($deptDesigData->employment_type_name ?? null) : ($deptDesigData['employment_type_name'] ?? null);
            //         $workModelName = is_object($deptDesigData) ? ($deptDesigData->work_model_name ?? null) : ($deptDesigData['work_model_name'] ?? null);
            //         $workShiftName = is_object($deptDesigData) ? ($deptDesigData->work_shift_name ?? null) : ($deptDesigData['work_shift_name'] ?? null);
            //         $employmentStatusName = is_object($deptDesigData) ? ($deptDesigData->employment_status_name ?? null) : ($deptDesigData['employment_status_name'] ?? null);
            //         $employmentStageName = is_object($deptDesigData) ? ($deptDesigData->employment_stage_name ?? null) : ($deptDesigData['employment_stage_name'] ?? null);
            //     }
            //     // Fallback to metadata engine response
            //     if (!$departmentName) {
            //         $departmentName = $empArray['department_name'] ?? '';
            //     }
            //     if (!$designationName) {
            //         $designationName = $empArray['designation_name'] ?? '';
            //     }
            //     if (!$organizationUnitName) {
            //         $organizationUnitName = $empArray['organization_unit_name'] ?? '';
            //     }
            //     if (!$employmentTypeName) {
            //         $employmentTypeName = $empArray['employment_type_name'] ?? '';
            //     }
            //     if (!$workModelName) {
            //         $workModelName = $empArray['work_model_name'] ?? '';
            //     }
            //     if (!$workShiftName) {
            //         $workShiftName = $empArray['work_shift_name'] ?? '';
            //     }
            //     if (!$employmentStatusName) {
            //         $employmentStatusName = $empArray['employment_status_name'] ?? '';
            //     }
            //     if (!$employmentStageName) {
            //         $employmentStageName = $empArray['employment_stage_name'] ?? '';
            //     }
                
            //     // Get contact and location data using organization_person_id
            //     $contactLocationData = null;
            //     if ($organizationPersonId) {
            //         $contactLocationData = isset($contactLocationMap[$organizationPersonId]) ? $contactLocationMap[$organizationPersonId] : null;
            //     }
                
            //     $personalEmail = null;
            //     $personalPhone = null;
            //     $workEmail = null;
            //     $workPhone = null;
            //     $locationName = null;
                
            //     if ($contactLocationData) {
            //         $personalEmail = is_object($contactLocationData) ? ($contactLocationData->personal_email ?? null) : ($contactLocationData['personal_email'] ?? null);
            //         $personalPhone = is_object($contactLocationData) ? ($contactLocationData->personal_phone_number ?? null) : ($contactLocationData['personal_phone_number'] ?? null);
            //         $workEmail = is_object($contactLocationData) ? ($contactLocationData->work_email ?? null) : ($contactLocationData['work_email'] ?? null);
            //         $workPhone = is_object($contactLocationData) ? ($contactLocationData->work_phone_number ?? null) : ($contactLocationData['work_phone_number'] ?? null);
            //         $locationName = is_object($contactLocationData) ? ($contactLocationData->location_name ?? null) : ($contactLocationData['location_name'] ?? null);
            //     }
            //     // Fallback to metadata engine response
            //     if (!$personalEmail) {
            //         $personalEmail = $empArray['personal_email'] ?? '';
            //     }
            //     if (!$personalPhone) {
            //         $personalPhone = $empArray['personal_phone_number'] ?? '';
            //     }
            //     if (!$workEmail) {
            //         $workEmail = $empArray['work_email'] ?? '';
            //     }
            //     if (!$workPhone) {
            //         $workPhone = $empArray['work_phone_number'] ?? '';
            //     }
            //     if (!$locationName) {
            //         $locationName = $empArray['location_name'] ?? '';
            //     }
                
            //     // Get reporting_manager_id (which stores employee_id)
            //     $reportingManagerEmployeeId = $personData?->reporting_manager_id ?? $empArray['reporting_manager_id'] ?? null;
                
            //     // Get date of birth from Person table (preferred) or employee table
            //     $dateOfBirth = $personData?->person_date_of_birth ?? $empArray['date_of_birth'] ?? null;
            //     $dob = $dateOfBirth ? Carbon::parse($dateOfBirth) : null;
            //     $joining = isset($empArray['date_of_joining']) ? Carbon::parse($empArray['date_of_joining']) : null;

            //     $age = $dob ? $dob->age : null;
            //     $workingSince = $joining ? $joining->diff(Carbon::now()) : null;

            //     // Get name from persons table (preferred) or fallback to employee table
            //     $firstName = $personData?->person_first_name ?? $empArray['first_name'] ?? '';
            //     $middleName = $personData?->person_middle_name ?? $empArray['middle_name'] ?? '';
            //     $lastName = $personData?->person_last_name ?? $empArray['last_name'] ?? '';
            //     $fullName = $personData?->person_full_name ?? trim($firstName . ' ' . $middleName . ' ' . $lastName);
                
            //     // ✅ Get gender and marital_status from persons table (primary source)
            //     // Both employees and interns store this data in persons table
            //     $gender = $personData?->person_gender ?? $empArray['gender'] ?? '';
            //     $maritalStatus = $personData?->person_marital_status ?? $empArray['marital_status'] ?? '';
            //     // ✅ Profile image URL from persons table
            //     // Supports backward compatibility: images from persons/, employees/, or interns/ folders
            //     // Format the URL properly since we're using DB queries (accessor doesn't run)
            //     $rawProfileImageUrl = $personData?->person_profile_image_url ?? $empArray['profile_image_url'] ?? '';
                
            //     // Handle profile image URL with backward compatibility for old folders
            //     if ($rawProfileImageUrl) {
            //         // If path already contains folder (persons/, employees/, interns/)
            //         if (strpos($rawProfileImageUrl, '/') !== false) {
            //             // Check if it's already a full path with app/public
            //             if (strpos($rawProfileImageUrl, 'app/public/') !== false) {
            //                 $profileImageUrl = asset('storage/' . $rawProfileImageUrl);
            //             } else {
            //                 // Add app/public/ for employees and interns folders
            //                 if (str_starts_with($rawProfileImageUrl, 'employees/') || str_starts_with($rawProfileImageUrl, 'interns/')) {
            //                     $profileImageUrl = asset('storage/app/public/' . $rawProfileImageUrl);
            //                 } else {
            //                     $profileImageUrl = asset('storage/' . $rawProfileImageUrl);
            //                 }
            //             }
            //         } else {
            //             // Legacy: Just filename, check all possible folders for backward compatibility
            //             $possibleFolders = ['persons', 'employees', 'interns'];
            //             $profileImageUrl = '';
                        
            //             foreach ($possibleFolders as $folder) {
            //                 if (Storage::disk('public')->exists($folder . '/' . $rawProfileImageUrl)) {
            //                     // Use app/public/ for employees and interns, regular path for persons
            //                     if ($folder === 'employees' || $folder === 'interns') {
            //                         $profileImageUrl = asset('storage/app/public/' . $folder . '/' . $rawProfileImageUrl);
            //                     } else {
            //                         $profileImageUrl = asset('storage/' . $folder . '/' . $rawProfileImageUrl);
            //                     }
            //                     break;
            //                 }
            //             }
                        
            //             // If not found in any folder, default to persons folder
            //             if (!$profileImageUrl) {
            //                 $profileImageUrl = asset('storage/persons/' . $rawProfileImageUrl);
            //             }
            //         }
            //     } else {
            //         $profileImageUrl = '';
            //     }
                
            //     // Get employee_code from organization_persons table (person_code), fallback to employees table
            //     $personCode = $personData?->person_code ?? '';
            //     $employeeCode = $personCode ?: ($personData?->employee_code ?? $empArray['employee_code'] ?? '');
                
            //     // Get reporting manager data from Person table using employee_id
            //     // Flow: employee.reporting_manager_id (employee_id) -> employees -> organization_person_id -> organization_persons -> persons
            //     $reportingManagerName = $empArray['reporting_manager_name'] ?? '';
            //     $reportingManagerFirstName = '';
            //     $reportingManagerLastName = '';
            //     $reportingManagerPersonCode = '';
                
            //     if ($reportingManagerEmployeeId && isset($reportingManagerPersonMap[$reportingManagerEmployeeId])) {
            //         $managerPerson = $reportingManagerPersonMap[$reportingManagerEmployeeId];
            //         $reportingManagerFirstName = $managerPerson->person_first_name ?? '';
            //         $reportingManagerLastName = $managerPerson->person_last_name ?? '';
            //         $reportingManagerName = $managerPerson->person_full_name ?? trim(
            //             ($managerPerson->person_first_name ?? '') . ' ' . 
            //             ($managerPerson->person_middle_name ?? '') . ' ' . 
            //             ($managerPerson->person_last_name ?? '')
            //         );
            //         $reportingManagerPersonCode = $managerPerson->person_code ?? '';
            //     }

            //     return [
            //         'employee_id' => $empArray['employee_id'] ?? '',
            //         'organization_person_id' => $organizationPersonId ?? '',
            //         'employee_code' => $employeeCode,
            //         'name' => $fullName,
            //         'first_name' => $firstName,
            //         'middle_name' => $middleName,
            //         'last_name' => $lastName,
            //         'department' => $departmentName ?? '',
            //         'designation' => $designationName ?? '',
            //         'gender' => $gender,
            //         'date_of_birth' => $dob ? $dob->format('Y-m-d') : null,
            //         'age' => $age,
            //         'organization_user_id' => $empArray['organization_user_id'] ?? '',
            //         'marital_status' => $maritalStatus,
            //         'date_of_joining' => $joining ? $joining->format('Y-m-d') : null,
            //         'working_since' => $workingSince
            //             ? $workingSince->y . ' years ' . $workingSince->m . ' months ' . $workingSince->d . ' days'
            //             : null,
            //         'organization_unit' => $organizationUnitName ?? '',
            //         'employment_type' => $employmentTypeName ?? '',
            //         'work_model' => $workModelName ?? '',
            //         'work_shift' => $workShiftName ?? '',
            //         'personal_email' => $personalEmail ?? '',
            //         'personal_phone_number' => $personalPhone ?? '',
            //         'work_email' => $workEmail ?? '',
            //         'work_phone_no' => $workPhone ?? '',
            //         'location' => $locationName ?? '',
            //         'reporting_manager' => $reportingManagerName,
            //         'reporting_manager_first_name' => $reportingManagerFirstName,
            //         'reporting_manager_last_name' => $reportingManagerLastName,
            //         'reporting_manager_person_code' => $reportingManagerPersonCode,
            //         'profile_image_url' => $profileImageUrl,
            //         'employment_stage' => $employmentStageName ?? '',
            //         'employment_status' => $employmentStatusName ?? ''
            //     ];
            // });




            $formattedEmployees = collect($employees)->map(function ($employees) {
                $EmployeeArray = is_array($employees) ? $employees : (array) $employees;
                
                 $fullName = trim($EmployeeArray['full_name'] ?? '');

    $firstName = '';
    $middleName = '';
    $lastName = '';

    if ($fullName !== '') {
        $nameParts = preg_split('/\s+/', $fullName);

        $firstName = $nameParts[0] ?? '';

        if (count($nameParts) === 2) {
            $lastName = $nameParts[1];
        }

        if (count($nameParts) > 2) {
            $lastName = array_pop($nameParts);
            $middleName = implode(' ', array_slice($nameParts, 1));
        }
    }

                return [
                       'employee_id' => $EmployeeArray['employee_id'] ?? '',
                           'organization_person_id' => $EmployeeArray['organization_person_id'] ?? '',
                            'name' => $EmployeeArray['full_name'] ?? '',
                            
                               'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'last_name' => $lastName,
                    'date_of_birth' => $EmployeeArray['date_of_birth'],
                    'date_of_joining' => $EmployeeArray['date_of_joining'] ?? null,
                    'department' => $EmployeeArray['department_name'] ?? '',
                    'designation' => $EmployeeArray['designation_name'] ?? '',
                    'employee_code' => $EmployeeArray['person_code'] ?? '',
                    'location' => $EmployeeArray['location_name'] ?? '',
                  
                    
                    
                    'employment_stage' => $EmployeeArray['employment_stage_name'] ?? '-',
                    'employment_type' => $EmployeeArray['employment_type_name'] ?? '',
                    
                    'gender' => $EmployeeArray['gender'] ?? '',
                   
                    'marital_status' => $EmployeeArray['marital_status'] ?? '',
                 
                    
                     'personal_email' => $EmployeeArray['personal_email'] ?? '',
                    // 'personal_phone_number' => $EmployeeArray['personal_phone_number'] ?? '',
                    'profile_image_url' => $EmployeeArray['profile_image_url'] ?? '',
                    // 'reporting_manager_name' => $EmployeeArray['reporting_manager_name'] ?? '',
                    
                    
                     'work_email' => $EmployeeArray['work_email'] ?? '',
                    'work_model_name' => $EmployeeArray['work_model_name'] ?? '',
                     'work_shift_name' => $EmployeeArray['work_shift_name'] ?? '',
                    
                    
                    
                    
                  
                  
                   
                   
                  
                 
                    // 'gender' => $gender,
                    // 'date_of_birth' => $dob ? $dob->format('Y-m-d') : null,
                    // 'age' => $age,
                    // 'organization_user_id' => $empArray['organization_user_id'] ?? '',
                    // 'marital_status' => $maritalStatus,
                    // 'date_of_joining' => $joining ? $joining->format('Y-m-d') : null,
                    // 'working_since' => $workingSince
                    //     ? $workingSince->y . ' years ' . $workingSince->m . ' months ' . $workingSince->d . ' days'
                    //     : null,
                    // 'organization_unit' => $organizationUnitName ?? '',
                    // 'employment_type' => $employmentTypeName ?? '',
                    // 'work_model' => $workModelName ?? '',
                    // 'work_shift' => $workShiftName ?? '',
                    // 'personal_email' => $personalEmail ?? '',
                    // 'personal_phone_number' => $personalPhone ?? '',
                    // 'work_email' => $workEmail ?? '',
                    // 'work_phone_no' => $workPhone ?? '',
                    // 'location' => $locationName ?? '',
                    // 'reporting_manager' => $reportingManagerName,
                    // 'reporting_manager_first_name' => $reportingManagerFirstName,
                    // 'reporting_manager_last_name' => $reportingManagerLastName,
                    // 'reporting_manager_person_code' => $reportingManagerPersonCode,
                    // 'profile_image_url' => $profileImageUrl,
                    // 'employment_stage' => $employmentStageName ?? '',
                    // 'employment_status' => $employmentStatusName ?? ''
                    
                    
                    
                    
                ];
            });
            return response()->json([
                'success' => true,
                'emp'=>$employees,
                'data' => $formattedEmployees,
                'pagination' => $metaData['pagination'] ?? [
                    'page' => $request->input('page', 1),
                    'limit' => $request->input('pageSize', 10),
                    'total' => count($formattedEmployees),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error in indexWithFilters', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'org_id' => $org_id
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Server Error',
                'error' => $e->getMessage(),
                'data' => []
            ], 500);
        }
    }



    public function index(Request $request, $org_id)
    {
        try {

            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'Unauthenticated'
                ], 401);
            }

            $request->merge(['organization_id' => $org_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }



            // ==========================================
            // ELSE → Detailed employee information mode
            // ==========================================
            $employees = Employees::with([
                'workmodel',
                'address.city',
                'organization',
                'manager' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id); // ✅ Only same organization
                },
                'manager.OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id); // ✅ Only same organization
                },
                'manager.OrgPersons.Person',
                'contact',
                'designation',
                'employemnettype',
                'organizationunit',
                'workshift',
                'departmentLocation.department',
                'TodayLatestAttendance',
                'employmentsatus',
                'Stages',
                'OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id); // ✅ Only same organization
                },
                'OrgPersons.Person'
            ])->where('organization_id', $org_id)
            ->where(function ($query) {
                // Exclude employees with employment_status = "Exited"
                $query->whereNull('organization_employment_status_id')
                      ->orWhereHas('employmentsatus', function ($statusQuery) {
                          $statusQuery->where('employment_status_name', '!=', 'Exited');
                      });
            })
            ->get();

            if ($employees->isEmpty()) {
                return response()->json([
                    'message' => 'Employee not found.'
                ], 404);
            }

            $mappedEmployees = $employees->map(function ($emp) {
                // Get person data from Person table (preferred) or fallback to employee table
                $person = $emp->OrgPersons?->Person;
                
                // Get name from Person table or fallback to employee table
                $firstName = $person->first_name ?? $emp->first_name ?? '';
                $middleName = $person->middle_name ?? $emp->middle_name ?? '';
                $lastName = $person->last_name ?? $emp->last_name ?? '';
                $fullName = $person->full_name ?? trim($firstName . ' ' . $middleName . ' ' . $lastName);
                
                // Get other person attributes
                $gender = $person->gender ?? $emp->gender ?? '';
                $maritalStatus = $person->marital_status ?? $emp->marital_status ?? '';
                $profileImageUrl = $person->profile_image_url ?? $emp->profile_image_url ?? '';
                $dateOfBirth = $person->date_of_birth ?? $emp->date_of_birth;
                
                // Get person_code from OrganizationPerson
                $personCode = $emp->OrgPersons?->person_code ?? '';
                
                $dob = $dateOfBirth ? Carbon::parse($dateOfBirth) : null;
                $joiningDate = $emp->date_of_joining ? Carbon::parse($emp->date_of_joining) : null;

                $age = $dob ? $dob->age : null;
                $workingSince = $joiningDate ? $joiningDate->diff(Carbon::now()) : null;

                // Get reporting manager data from Person table using employee_id
                // Flow: employee.reporting_manager_id (employee_id) -> employees -> organization_person_id -> organization_persons -> persons
                $managerEmployee = $emp->manager;
                $managerPerson = $managerEmployee?->OrgPersons?->Person;
                $managerOrgPerson = $managerEmployee?->OrgPersons;
                $managerName = '';
                $managerFirstName = '';
                $managerLastName = '';
                $managerPersonCode = '';
                
                if ($managerPerson) {
                    $managerFirstName = $managerPerson->first_name ?? '';
                    $managerLastName = $managerPerson->last_name ?? '';
                    $managerName = $managerPerson->full_name ?? trim(
                        ($managerPerson->first_name ?? '') . ' ' . 
                        ($managerPerson->middle_name ?? '') . ' ' . 
                        ($managerPerson->last_name ?? '')
                    );
                    $managerPersonCode = $managerOrgPerson?->person_code ?? '';
                }

                return [
                    'employee_id' => $emp->employee_id ?? '',
                    'organization_person_id' => $emp->organization_person_id ?? '',
                    'employee_code' => $personCode?? '',
                    
                    'name' => $fullName,
                    'first_name' => $firstName,
                    'middle_name' => $middleName,
                    'last_name' => $lastName,
                    'department' => $emp->departmentLocation->first()?->department?->department_name ?? '',
                    'designation' => $emp->designation->designation_name ?? '',
                    'gender' => $gender,


                    'date_of_birth' => $dob ? $dob->format('Y-m-d') : null,
                    'age' => $age,
                    'organization_user_id' => $emp->organization_user_id ?? '',
                    'marital_status' => $maritalStatus,
                    'date_of_joining' => $emp->date_of_joining
                        ? Carbon::parse($emp->date_of_joining)->format('Y-m-d')
                        : null,
                    'working_since' => $workingSince
                        ? $workingSince->y . ' years ' . $workingSince->m . ' months ' . $workingSince->d . ' days'
                        : null,
                    'organization_unit' => $emp->organizationunit->unit_name ?? '',
                    'employment_type' => $emp->employemnettype->employment_type_name ?? '',
                    'work_model' => $emp->workmodel->work_model_name ?? '',
                    'work_shift' => $emp->workshift->work_shift_name ?? '',
                    'personal_email' => $emp->contact->personal_email ?? '',
                    'personal_phone_number' => $emp->contact->personal_phone_number ?? '',
                    'work_email' => $emp->contact->work_email ?? '',
                    'work_phone_no' => $emp->contact->work_phone_number ?? '',
                    'location' => $emp->address?->city?->city_name ?? '',
                    'reporting_manager' => $managerName,
                    'reporting_manager_first_name' => $managerFirstName,
                    'reporting_manager_last_name' => $managerLastName,
                    'reporting_manager_person_code' => $managerPersonCode,
                    'profile_image_url' => $profileImageUrl,
                    'employment_stage' => $emp->Stages->employment_stage_name ?? '',
                    'employment_status' => $emp->employmentsatus->employment_status_name ?? ''
                ];
            });

            return response()->json($mappedEmployees);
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
                    'messages' => 'Unauthenticated'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id]);
            // add organization department location   
            $department = OrganizationDepartmentLocation::where('organization_department_id', $request->organization_department_id)
                ->where('organization_id', $org_id)
                ->first();

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer|exists:organization_persons,organization_person_id',
                'employee_code' => [
                    'required',
                    'string',
                    'max:10',
                    Rule::unique('employees')->where(function ($query) use ($org_id) {
                        return $query->where('organization_id', $org_id);
                    })->ignore($request->organization_person_id, 'organization_person_id'),
                ],
                'first_name' => 'required|string|max:30',
                'middle_name' => 'nullable|string|max:30',
                'last_name' => 'nullable|string|max:30',
                'date_of_birth' => 'required|date|before:today',
                'gender' => 'required|in:Male,Female,Other',
                'marital_status' => 'required|in:Single,Married,Divorced,Widowed',
                'disability_flag' => 'nullable|boolean',
                'organization_unit_id' => 'nullable|integer|exists:organization_units,organization_unit_id',
                'organization_designation_id' => 'nullable|integer|exists:organization_designations,organization_designation_id',
                'organization_employment_type_id' => 'nullable|integer|exists:organization_employment_types,organization_employment_type_id',
                'organization_work_model_id' => 'nullable|integer|exists:organization_work_models,organization_work_model_id',
                'organization_work_shift_id' => 'nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
                'organization_employment_status_id' => 'nullable|integer|exists:organization_employment_statuses,organization_employment_status_id',
                'date_of_joining' => 'nullable|date|before_or_equal:today',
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
                        // Frontend sends organization_person_id, so we need to find the employee by organization_person_id
                        // and get their employee_id to store in reporting_manager_id field
                        $employee = DB::table('employees')
                            ->where('organization_person_id', $personId)
                            ->where('organization_id', $org_id)
                            ->whereNull('is_deleted') // Exclude deleted employees
                            ->first();
                        if (!$employee) {
                            $fail('The selected reporting manager is invalid or does not belong to this organization.');
                        }
                    },
                ],
                'organization_user_id' => 'nullable|integer|exists:organization_users,organization_user_id'
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            // Normalize empty string to null for reporting_manager_id
            if (isset($data['reporting_manager_id']) && $data['reporting_manager_id'] === '') {
                $data['reporting_manager_id'] = null;
            }
            // Store organization_person_id in reporting_manager_id (frontend sends organization_person_id)
            if (isset($data['reporting_manager_id']) && $data['reporting_manager_id'] !== null) {
                $managerEmployee = DB::table('employees')
                    ->where('organization_id', $org_id)
                    ->where(function ($q) {
                        $q->whereNull('is_deleted')->orWhere('is_deleted', 0);
                    })
                    ->where(function ($q) use ($data) {
                        $q->where('organization_person_id', $data['reporting_manager_id'])
                            ->orWhere('employee_id', $data['reporting_manager_id']);
                    })
                    ->first();
                if ($managerEmployee) {
                    $data['reporting_manager_id'] = $managerEmployee->organization_person_id;
                } else {
                    $data['reporting_manager_id'] = null;
                }
            }

            // store the image 

            if ($request->hasFile('profile_image_url')) {
                $img = $request->profile_image_url;
                $ext = $img->getClientOriginalExtension();
                $imageName = 'emp_savings' . time() . '.' . $ext;
                $img->move(public_path() . '/emp_img/', $imageName);
                $data['profile_image_url'] = asset('emp_img/' . $imageName);
            }

            $data['organization_department_location_id'] = $department->organization_department_location_id;

            $employees = Employees::create(array_merge($data));
            return response()->json([
                'message' => 'Employees  Added SuccessFully.',
                'employees' => $employees
            ], 201);
        } catch (\Exception $e) {
            // Handle any other errors and return a response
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
                    'messages' => 'Unauthenticated'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'organization_person_id' => $organization_person_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer|exists:employees,organization_person_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $employees = Employees::with([
                'OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id); // ✅ Only same organization
                },
                'OrgPersons.Person',
                'manager' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id); // ✅ Only same organization
                },
                'manager.OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id); // ✅ Only same organization
                },
                'manager.OrgPersons.Person'
            ])->where('organization_id', $org_id)->where('organization_person_id', $organization_person_id)->first();
            
            if (!$employees) {
                return response()->json([
                    'message' => 'Employee not found.'
                ], 404);
            }
            
            // Get person data from Person table (preferred) or fallback to employee table
            $person = $employees->OrgPersons?->Person;
            
            $employee = $employees->toArray();
            
            // Override with Person table data if available
            if ($person) {
                $employee['first_name'] = $person->first_name ?? $employee['first_name'] ?? '';
                $employee['middle_name'] = $person->middle_name ?? $employee['middle_name'] ?? '';
                $employee['last_name'] = $person->last_name ?? $employee['last_name'] ?? '';
                $employee['full_name'] = $person->full_name ?? trim(
                    ($person->first_name ?? '') . ' ' . 
                    ($person->middle_name ?? '') . ' ' . 
                    ($person->last_name ?? '')
                );
                $employee['gender'] = $person->gender ?? $employee['gender'] ?? '';
                $employee['marital_status'] = $person->marital_status ?? $employee['marital_status'] ?? '';
                $employee['profile_image_url'] = $person->profile_image_url ?? $employee['profile_image_url'] ?? '';
                $employee['date_of_birth'] = $person->date_of_birth ?? $employee['date_of_birth'];
            }
            
            // Get person_code from OrganizationPerson
            $employee['person_code'] = $employees->OrgPersons?->person_code ?? '';
            
            // Get reporting manager data from Person table
            // Flow: employee.reporting_manager_id (organization_person_id) -> employees -> OrgPersons -> Person
            $managerEmployee = $employees->manager;
            $managerPerson = $managerEmployee?->OrgPersons?->Person;
            $managerOrgPerson = $managerEmployee?->OrgPersons;
            if ($managerPerson) {
                $employee['reporting_manager_name'] = $managerPerson->full_name ?? trim(
                    ($managerPerson->first_name ?? '') . ' ' . 
                    ($managerPerson->middle_name ?? '') . ' ' . 
                    ($managerPerson->last_name ?? '')
                );
                $employee['reporting_manager_first_name'] = $managerPerson->first_name ?? '';
                $employee['reporting_manager_last_name'] = $managerPerson->last_name ?? '';
                $employee['reporting_manager_person_code'] = $managerOrgPerson?->person_code ?? '';
            } else {
                $employee['reporting_manager_name'] = '';
                $employee['reporting_manager_first_name'] = '';
                $employee['reporting_manager_last_name'] = '';
                $employee['reporting_manager_person_code'] = '';
            }
            
            $employee['date_of_birth'] = $employee['date_of_birth'] ? Carbon::parse($employee['date_of_birth'])->format('Y-m-d') : null;
            $employee['date_of_joining'] = $employees->date_of_joining ? Carbon::parse($employees->date_of_joining)->format('Y-m-d') : null;
            
            return response()->json([
                'message' => 'Organization Employee Found',
                'employee' => $employee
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
                    'messages' => 'Unauthenticated'
                ], 401);
            }

            $request->merge([
                'organization_id' => $org_id,
                'organization_person_id' => $organization_person_id
            ]);

            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer|exists:employees,organization_person_id',

                'employee_code' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('employees', 'employee_code')->ignore($organization_person_id, 'organization_person_id')
                ],
                'first_name' => 'sometimes|string|max:30',
                'middle_name' => 'sometimes|nullable|string|max:30',
                'last_name' => 'sometimes|string|max:30',
                'date_of_birth' => 'sometimes|date|before:today',
                'gender' => 'sometimes|in:Male,Female,Other',
                'marital_status' => 'sometimes|in:Single,Married,Divorced,Widowed',
                'disability_flag' => 'sometimes|boolean',
                'profile_image_url' => 'sometimes|nullable|file',
                'organization_unit_id' => 'nullable|integer|exists:organization_units,organization_unit_id',
                'organization_designation_id' => 'sometimes|integer|exists:organization_designations,organization_designation_id',
                'organization_employment_type_id' => 'sometimes|integer|exists:organization_employment_types,organization_employment_type_id',
                'organization_work_model_id' => 'sometimes|integer|exists:organization_work_models,organization_work_model_id',
                'organization_work_shift_id' => 'sometimes|nullable|integer|exists:organization_work_shifts,organization_work_shift_id',
                'organization_employment_status_id' => 'sometimes|integer|exists:organization_employment_statuses,organization_employment_status_id',
                'date_of_joining' => 'sometimes|nullable|date|before_or_equal:today',
                'organization_user_id' => 'nullable|integer|exists:organization_users,organization_user_id',
                'reporting_manager_id' => [
                    'sometimes',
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
                        // Frontend sends organization_person_id, so we need to find the employee by organization_person_id
                        // and get their employee_id to store in reporting_manager_id field
                        $employee = DB::table('employees')
                            ->where('organization_person_id', $personId)
                            ->where('organization_id', $org_id)
                            ->whereNull('is_deleted') // Exclude deleted employees
                            ->first();
                        if (!$employee) {
                            $fail('The selected reporting manager is invalid or does not belong to this organization.');
                        }
                    },
                ],
            ];

            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $employee = Employees::where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)
                ->first();
            if (!$employee) {
                return response()->json([
                    'error' => 'Employee not found.'
                ], 404);
            }

            // Handle image upload
            $updateData = $request->only([
                'organization_person_id',
                'employee_code',
                'first_name',
                'middle_name',
                'last_name',
                'date_of_birth',
                'gender',
                'marital_status',
                'disability_flag',
                'date_of_joining',
                'organization_location_department_id',
                'organization_business_unit_id',
                'organization_business_division_id',
                'organization_designation_id',
                'organization_employment_type_id',
                'organization_work_model_id',
                'organization_work_shift_id',
                'organization_employment_status_id',
                'reporting_manager_id'
            ]);
            // Normalize empty string to null for reporting_manager_id
            if (isset($updateData['reporting_manager_id']) && $updateData['reporting_manager_id'] === '') {
                $updateData['reporting_manager_id'] = null;
            }
            // Store organization_person_id in reporting_manager_id (frontend sends organization_person_id)
            if (isset($updateData['reporting_manager_id']) && $updateData['reporting_manager_id'] !== null) {
                $managerEmployee = DB::table('employees')
                    ->where('organization_id', $org_id)
                    ->where(function ($q) {
                        $q->whereNull('is_deleted')->orWhere('is_deleted', 0);
                    })
                    ->where(function ($q) use ($updateData) {
                        $q->where('organization_person_id', $updateData['reporting_manager_id'])
                            ->orWhere('employee_id', $updateData['reporting_manager_id']);
                    })
                    ->first();
                if ($managerEmployee) {
                    $updateData['reporting_manager_id'] = $managerEmployee->organization_person_id;
                } else {
                    $updateData['reporting_manager_id'] = null;
                }
            }

            if ($request->hasFile('profile_image_url')) {
                // Delete old image if exists
                if ($employee->profile_image_url) {
                    $oldPath = public_path(str_replace(asset('/'), '', $employee->profile_image_url));
                    if (file_exists($oldPath)) {
                        unlink($oldPath);
                    }
                }

                $img = $request->profile_image_url;
                $ext = $img->getClientOriginalExtension();
                $imageName = 'emp_savings' . time() . '.' . $ext;
                $img->move(public_path() . '/emp_img/', $imageName);
                $updateData['profile_image_url'] = asset('emp_img/' . $imageName);
            }

            $employee->update($updateData);

            return response()->json([
                'message' => 'Employee data updated successfully.',
                'employee' => $employee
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
                'organization_person_id' => 'required|integer|exists:employees,organization_person_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // ✅ Ensure employee belongs to organization
            $employee = Employees::where('organization_person_id', $organization_person_id)
                ->where('organization_id', $org_id)
                ->first();

            if (!$employee) {
                return response()->json(['message' => 'Employee not found in this organization.'], 404);
            }

            // ✅ Define related tables
            $tables = [
                'person_addresses',
                'employee_bank_accounts',
                'person_contacts',
                'person_educations',
                'employee_bank_accounts',
                'person_languages',
                'person_family_members',
                'person_medicals',
                'person_experiences',
                'person_documents',
                'organization_person_attendance_deviation_records',
                'organization_person_leave_balances',
                'organization_person_leave_monthly_summaries',
                'organization_person_leave_category_monthly_summaries',
                'organization_person_leave_type_monthly_summaries',
                'organization_person_attendance_overtime_records',
                'organization_person_attendance_records',
                'organization_person_attendance_timelogs',
                'employee_employment_records',
                'employee_exits',
                'organization_person_leaves',
                'employee_work_shift_assignments',
                // 'employee_payslips',
                'employee_work_shift_rotation_assignments',

                'employee_increments',
            ];

            // ✅ Delete related records
            foreach ($tables as $table) {
                DB::table($table)
                    ->where('organization_id', $org_id)
                    ->where('organization_person_id', $organization_person_id)
                    ->delete();
            }

            // ✅ Delete employee record itself
            $employee->delete();

            DB::commit(); // ✅ Commit all if successful

            return response()->json(['message' => 'Employee deleted successfully'], 200);
        } catch (\Exception $e) {
            DB::rollBack();



            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage(),
            ], 500);
        }
    }

    public function indexv1(Request $request, $org_id)
    {
        try {

            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'Unauthenticated'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }


            $query = Employees::with([
                'designation', 
                'workshift', 
                'employmentsatus', 
                'workmodel', 
                'employemnettype', 
                'workshift', 
                'departmentLocation.department', 
                'OrgPersons' => function($query) use ($org_id) {
                    $query->where('organization_id', $org_id); // ✅ Only same organization
                },
                'OrgPersons.Person'
            ])->where('organization_id', $org_id)
            ->where(function ($q) {
                // Exclude employees with employment_status = "Exited"
                $q->whereNull('organization_employment_status_id')
                  ->orWhereHas('employmentsatus', function ($statusQuery) {
                      $statusQuery->where('employment_status_name', '!=', 'Exited');
                  });
            });



            $per = $request->input('per_page', 10);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('full_name', 'like', "%{$search}%");
                });
            }
            $data = $query->orderBy('created_at', 'desc')->get();
            return response()->json($data);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function getAllEmployees(Request $request, $org_id)
    {

        $employee = Employees::with([
            'designation', 
            'workshift', 
            'Education.degree', 
            'employmentsatus', 
            'workmodel', 
            'employemnettype', 
            'workshift', 
            'contact', 
            'address.ResidentialOwnerType', 
            'experience', 
            'family', 
            'departmentLocation.department', 
            'manager' => function($query) use ($org_id) {
                $query->where('organization_id', $org_id); // ✅ Only same organization
            },
            'manager.OrgPersons' => function($query) use ($org_id) {
                $query->where('organization_id', $org_id); // ✅ Only same organization
            },
            'manager.OrgPersons.Person', 
            'TodayLatestAttendance', 
            'OrgPersons' => function($query) use ($org_id) {
                $query->where('organization_id', $org_id); // ✅ Only same organization
            },
            'OrgPersons.Person'
        ])->where('organization_id', $org_id)
        ->where(function ($query) {
            // Exclude employees with employment_status = "Exited"
            $query->whereNull('organization_employment_status_id')
                  ->orWhereHas('employmentsatus', function ($statusQuery) {
                      $statusQuery->where('employment_status_name', '!=', 'Exited');
                  });
        })
        ->get();
        return response()->json($employee);
    }
}




















