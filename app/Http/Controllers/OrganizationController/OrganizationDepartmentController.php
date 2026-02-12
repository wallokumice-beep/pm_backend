<?php

namespace App\Http\Controllers\OrganizationController;

use App\Models\EmployeesModel\Employees;
use App\Models\OrganizationModel\OrganizationDepartmentLocation;
use App\Models\OrganizationModel\OrganizationDesignation;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\OrganizationDepartment;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class OrganizationDepartmentController extends Controller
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
                return response()->json(['success' => false, 'message' => 'Unauthenticated. Please log in.'], 401);
            }
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json(['success' => false, 'messages' => 'Unauthenticated - Invalid organization access'], 401);
            }

            $metadataRequest = new Request([
                'module_id'       => 'departments',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_department_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'departments');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for departments', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $departments = OrganizationDepartment::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($departments)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch departments data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($departments), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $departments = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($departments), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($departments)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedDepartments = collect($departments)->map(function ($department) {
                $departmentArray = is_array($department) ? $department : (array) $department;

                return [
                    'organization_department_id' => $departmentArray['organization_department_id'],
                    'organization_id' => $departmentArray['organization_id'] ?? null,
                    'department_name' => $departmentArray['department_name'] ?? '',
                    'department_short_name' => $departmentArray['department_short_name'] ?? '',
                    'department_mail_id' => $departmentArray['department_mail_id'] ?? '',
                    'department_employees_count' => $departmentArray['department_employees_count'] ?? 0,
                    'description' => $departmentArray['description'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedDepartments,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for departments', [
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

            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            if ($request->input('mode') == 1) {
                $department = OrganizationDepartment::where('organization_id', $org_id)->get();

                if ($department->isEmpty()) {
                    return response()->json([
                        'message' => 'Employee not found.'
                    ], 404);
                }

                $mappedDepartment = $department->map(function ($dep) {
                    return [
                        'Department_name' => $dep->department_name ?? '',
                        'Short_name' => $dep->department_short_name ?? '',
                        'mail_id' => $dep->department_mail_id ?? '',
                        'Employees_count' => $dep->department_employees_count ?? '',
                        'description' => $dep->description ?? '',
                    ];
                });

                return response()->json($mappedDepartment);
            }

            // ✅ when mode is not 1 → return searchable department list (upper logic)
            $query = OrganizationDepartment::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('department_name', 'like', "%{$search}%")
                        ->orWhere('department_short_name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('department_mail_id', 'like', "%{$search}%");
                });
            }

            $data = $query->orderBy('created_at', 'desc')->get();

            return response()->json([
                'message' => 'OK',
                'Departments' => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage(),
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
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'department_name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_departments', 'department_name')
                        ->where(fn($query) => $query->where('organization_id', $request->organization_id)),
                ],

                'department_short_name' => [
                    'nullable',
                    'string',
                    'max:100',
                    Rule::unique('organization_departments', 'department_short_name')
                        ->where(fn($query) => $query->where('organization_id', $request->organization_id)),
                ],
                'department_mail_id' => [
                    'nullable',
                    'string',
                    'max:100',

                ],
                'department_employees_count' => 'sometimes|nullable|integer|min:0',
                'description' => 'sometimes|nullable|string|max:1000',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $department = OrganizationDepartment::create($request->all());



            // crearte department location 
            OrganizationDepartmentLocation::create(([
                'organization_id' => $org_id,
                'organization_location_id' => $request->organization_location_id,
                'organization_department_id' => $department->organization_department_id

            ]));

            return response()->json([
                'message' => 'Organization Department Added SuccessFully.',
                'department' => $department
            ], 201);

        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    // display specific organization 
    public function show(Request $request, $org_id, $department_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'oragnization_department_id' => $department_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',

                'oragnization_department_id' => 'required|integer|exists:organization_departments,organization_department_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $department = OrganizationDepartment::find($department_id);
            $department->load('departmentlocation');
            return response()->json([
                'message' => 'Organization Department Found',
                'department' => $department
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    // update the orgaization 
    public function update(Request $request, $org_id, $department_id)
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
                'organization_department_id' => $department_id,
            ]);

            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_department_id' => 'required|integer|exists:organization_departments,organization_department_id',
                'department_name' => [
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('organization_departments', 'department_name')
                        ->where('organization_id', $org_id)
                        ->ignore($department_id, 'organization_department_id')
                ],
                'department_short_name' => [
                    'nullable',
                    'string',
                    'max:100',
                    Rule::unique('organization_departments', 'department_short_name')
                        ->where('organization_id', $org_id)
                        ->ignore($department_id, 'organization_department_id')
                ],
                'department_mail_id' => 'sometimes|nullable|string|max:100',
                'department_employees_count' => 'sometimes|nullable|integer|min:0',
                'description' => 'sometimes|nullable|string|max:1000',
                'organization_location_id' => 'sometimes|nullable|integer|exists:organization_locations,organization_location_id'
            ];

            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $department = OrganizationDepartment::find($department_id);

            // ✅ Update department data
            $department->update($request->only([
                'department_name',
                'department_mail_id',
                'department_short_name',
                'department_employees_count',
                'description',
            ]));

            // ✅ Update location mapping (if it exists)
            if ($request->has('organization_location_id')) {
                $existingLocation = OrganizationDepartmentLocation::where('organization_department_id', $department_id)->first();

                if ($existingLocation) {
                    $existingLocation->update([
                        'organization_location_id' => $request->organization_location_id
                    ]);
                }
            }

            return response()->json([
                'message' => 'Department updated successfully.',
                'department' => $department
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    // delete the orgaization  
    public function destroy(Request $request, $org_id, $department_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthorized access.'
                ], 401);
            }

            $request->merge([
                'organization_id' => $org_id,
                'organization_department_id' => $department_id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_department_id' => 'required|integer|exists:organization_departments,organization_department_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $department = OrganizationDepartment::find($department_id);
            if (!$department) {
                return response()->json([
                    'message' => 'Department not found.'
                ], 404);
            }

            DB::beginTransaction();

            // delette it from organization department location 

            // Step 1: Get all designations under this department
            $designationIds = OrganizationDesignation::where('organization_department_id', $department_id)
                ->pluck('organization_designation_id');

            // Step 2: Delete all employees assigned to those designations
            if ($designationIds->isNotEmpty()) {
                Employees::where('organization_designation_id', $designationIds)->delete();

                // Step 3: Delete all designations
                OrganizationDesignation::where('organization_designation_id', $designationIds)->delete();
            }


            OrganizationDepartmentLocation::where('organization_department_id', $department_id)->delete();

            // Step 4: Delete the department itself
            $department->forceDelete();

            DB::commit();

            return response()->json([
                'message' => 'Department, its designations, and related employees deleted successfully.'
            ], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function getAll(Request $request, $org_id)
    {
        try {
            $data = OrganizationDepartment::where('organization_id', $org_id)->get();
            return response()->json($data);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }

    }



}
