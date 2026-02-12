<?php

namespace App\Http\Controllers\FunctionalController;
use App\Models\FunctionalModels\EmployeeFunctionRole;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Carbon\Carbon;

class EmployeeFunctionRoleController extends Controller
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
                'module_id'       => 'employee_functional_role',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'employee_functional_role_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            // Metadata engine always returns data + pagination
            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'employee_functional_role');

        //    return ["roles data",$metadataResponse];
            $metaData = json_decode($metadataResponse->getContent(), true);

            // ✅ CHECK if response was successful before accessing 'data'
            if (!isset($metaData['success']) || $metaData['success'] === false) {
                // Log the error for debugging
                \Log::error('Metadata engine failed for employee functional roles', [
                    'response' => $metaData,
                    'request' => $metadataRequest->all()
                ]);
                
                // Fallback: Try to get roles directly if metadata engine fails
                $roles = EmployeeFunctionRole::where('organization_id', $org_id)
                    ->whereNull('unassigned_on')
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                
                if (empty($roles)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch employee functional role data',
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
                    'total' => count($roles),
                    'totalPages' => 1,
                    'hasPrev' => false,
                    'hasNext' => false
                ];
            } else {
                // ✅ Now safe to access 'data'
                $roles = $metaData['data'] ?? [];
                
                // Ensure pagination exists
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = [
                        'page' => $request->input('page', 1),
                        'limit' => $request->input('pageSize', 10),
                        'total' => count($roles),
                        'totalPages' => 1,
                        'hasPrev' => false,
                        'hasNext' => false
                    ];
                }
            }
            
            // Log if roles array is empty for debugging
            if (empty($roles)) {
                \Log::warning('No employee functional roles returned from metadata engine', [
                    'metaData' => $metaData,
                    'org_id' => $org_id,
                    'role_count' => EmployeeFunctionRole::where('organization_id', $org_id)->whereNull('unassigned_on')->count()
                ]);
            }

            if (empty($roles)) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'pagination' => $metaData['pagination'] ?? [
                        'page' => 1,
                        'limit' => 10,
                        'total' => 0,
                        'totalPages' => 0,
                        'hasPrev' => false,
                        'hasNext' => false
                    ],
                    'filters' => $request->input('filters', [])
                ], 200);
            }

        
            $formattedEmployees = collect($roles)->map(function ($role) {

                $roleArray = is_array($role) ? $role : (array) $role;
            
                return [
                    'employee_functional_role_id'         => $roleArray['employee_functional_role_id'] ?? '-',
                    'organization_person_id'              => $roleArray['organization_person_id'] ?? '-',
                    'employee_name'                       => $roleArray['full_name'] ?? '-',
                    'functional_role_specialization' => $roleArray['functional_role_specialization_name'] ?? '-',
                    'functional_role'                => $roleArray['functional_role_name'] ?? '-',
                    'assigned_on'                         => $roleArray['assigned_on'] ?? '-',
                    'unassigned_on'                       => $roleArray['unassigned_on'] ?? '-',
                    'employee_code'                       => $roleArray['employee_code'] ?? '-',
                ];
            
            });


            // return $formattedEmployees;
            
            return response()->json([
                'success' => true,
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
            \Log::error('Error in indexWithFilters for employee functional roles', [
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
            // Check if mode=2 is requested (for PersonalizeDataGrid)
            $mode = $request->input('mode');
            if ($mode == 2) {
                // Delegate to indexWithFilters for filtered data
                return $this->indexWithFilters($request, $org_id);
            }

            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }


             if ($request->input('mode') == 1) {
                $funrole = EmployeeFunctionRole::with('functionRole', 'RoleSpecialization', 'employee.OrgPersons.Person')->where('organization_id', $org_id)->get();

            if ($funrole->isEmpty()) {
                return response()->json([
                    'message' => 'Functional Role not found.'
                ], 404);
            }
                $mappedfunrole = $funrole->map(function ($dep) {
                    $person = $dep->employee?->OrgPersons?->Person;
                    $orgPerson = $dep->employee?->OrgPersons;
                    
                    $firstName = $person->first_name ?? $dep->employee->first_name ?? '';
                    $middleName = $person->middle_name ?? $dep->employee->middle_name ?? '';
                    $lastName = $person->last_name ?? $dep->employee->last_name ?? '';
                    $employeeName = trim($firstName . ' ' . $middleName . ' ' . $lastName);
                    $personCode = $orgPerson->person_code ?? $dep->employee->employee_code ?? '';
                    
                    return [
                        'employee_name' => $employeeName,
                        'employee_code' => $personCode,
                        'functional_role' => $dep->functionRole->functional_role_name ?? '',
                        'functional_role_specialization' => $dep->RoleSpecialization->functional_role_specialization_name ?? '',
                        'is_primary' => $dep->is_primary ?? '',
                        'is_active' => $dep->is_active ?? '',
                        'assigned_on' => $dep->assigned_on  ?? '',
                       
                    ];
                });
                return response()->json($mappedfunrole);
            }
            
            $query = EmployeeFunctionRole::with('functionRole', 'RoleSpecialization', 'employee.OrgPersons.Person')->where('organization_id', $org_id);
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
                'functional' => $data,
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
                'organization_person_id' => 'nullable|exists:employees,organization_person_id',
                'organization_functional_role_id' => 'nullable|exists:organization_functional_roles,organization_functional_role_id',
                'organization_functional_role_specialization_id' => 'nullable|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',
                'is_primary' => 'nullable|boolean',
                'is_active' => 'nullable|boolean',
                'assigned_on' => 'nullable|date',
                'unassigned_on' => 'nullable|date',

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->all();
            $functional = EmployeeFunctionRole::create($data);
            return response()->json([
                'message' => 'Employee function role Record Added Successfully.',
                'functional' => $functional
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $role_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'employee_functional_role_id' => $role_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_functional_role_id' => 'required|integer|exists:employee_functional_roles,employee_functional_role_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $functional = EmployeeFunctionRole::with('functionRole', 'RoleSpecialization', 'employee.OrgPersons.Person')->find($role_id);
            return response()->json([
                'functional' => $functional
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $role_id)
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
                'employee_functional_role_id' => $role_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_functional_role_id' => 'required|integer|exists:employee_functional_roles,employee_functional_role_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_person_id' => 'nullable|exists:employees,organization_person_id',
                'organization_functional_role_id' => 'nullable|exists:organization_functional_roles,organization_functional_role_id',
                'organization_functional_role_specialization_id' => 'nullable|exists:organization_functional_role_specializations,organization_functional_role_specialization_id',
                'is_primary' => 'nullable|boolean',
                'is_active' => 'nullable|boolean',
                'assigned_on' => 'nullable|date',
                'unassigned_on' => 'nullable|date',


            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $functional = EmployeeFunctionRole::find($role_id);
            $functional->update(attributes: $request->only([
                'organization_person_id',
                'organization_functional_role_id',
                'organization_functional_role_specialization_id',
                'is_primary',
                'is_active',
                'assigned_on',
                'unassigned_on',
                'organization_id',
                'organization_entity_id'
            ]));
            return response()->json([
                'functional' => $functional
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $role_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id, 'employee_functional_role_id' => $role_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_functional_role_id' => 'required|integer|exists:employee_functional_roles,employee_functional_role_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $functional = EmployeeFunctionRole::find($role_id);
            $functional->delete();
            return response()->json([
                'message' => 'Functional  Deleted SuccessFully !'
            ], 200); 

        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete Business Unit type because it is linked with other records. Please delete dependent records first.'
                ], 409); // 409 Conflict
            }

            // For other exceptions
            return response()->json([
                'error' => 'Failed to delete ownership type.',
                'exception' => $e->getMessage() 
            ], 500);
        }
    }
}
