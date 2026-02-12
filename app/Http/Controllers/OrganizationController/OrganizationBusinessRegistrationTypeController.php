<?php

namespace App\Http\Controllers\OrganizationController;

use App\Models\OrganizationModel\OrganizationBusinessRegistration;
use App\Models\OrganizationModel\OrganizationBusinessRegsitrationType;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Exception;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\Organization;
use Illuminate\Http\Request;

class OrganizationBusinessRegistrationTypeController extends Controller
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
                'module_id'       => 'business_registration_types',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_business_registration_type_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'business_registration_types');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for business_registration_types', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                $query = DB::table('organization_business_registration_types')
                    ->where('organization_id', $org_id);

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    if ($field === 'business_registration_type_name' || stripos($field, 'name') !== false) {
                        $field = 'organization_business_registration_types.business_registration_type_name';
                    } elseif ($field === 'business_registration_type_code' || stripos($field, 'code') !== false) {
                        $field = 'organization_business_registration_types.business_registration_type_code';
                    } elseif ($field === 'description') {
                        $field = 'organization_business_registration_types.description';
                    } else {
                        $field = 'organization_business_registration_types.' . $field;
                    }

                    if ($operator === 'contains' || $operator === 'like') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value . '%');
                        }
                    } elseif ($operator === 'equals' || $operator === '=') {
                        if (!empty($value)) {
                            $query->where($field, '=', $value);
                        }
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $total = $query->distinct()->count('organization_business_registration_types.organization_business_registration_type_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $types = $query->distinct()
                    ->select('organization_business_registration_types.*')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($types)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch business registration types data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $types = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($types), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($types)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedTypes = collect($types)->map(function ($type) {
                $typeArray = is_array($type) ? $type : (array) $type;

                return [
                    'organization_business_registration_type_id' => $typeArray['organization_business_registration_type_id'],
                    'organization_id' => $typeArray['organization_id'] ?? null,
                    'business_registration_type_name' => $typeArray['business_registration_type_name'] ?? '',
                    'business_registration_type_code' => $typeArray['business_registration_type_code'] ?? '',
                    'description' => $typeArray['description'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedTypes,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for business_registration_types', [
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
                'organization_id' => 'required|integer|exists:organizations,organization_id'
            ]);
            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'messages' => $validator->errors()
                ], 422);
            }

            $query = OrganizationBusinessRegsitrationType::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
              if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('business_registration_type_name', 'like', "%{$search}%")
                        ->orWhere('business_registration_type_code', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }
              $query->orderBy('created_at', 'desc');
              $data = ($per === 'all')
                  ? $query->get()
                  : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'organizationbusinessregistrationtype' => $data,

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
                'organization_id' => 'required|exists:organizations,organization_id',

                'business_registration_type_name' => [
                    'required',
                    'string',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = OrganizationBusinessRegsitrationType::where('organization_id', $org_id)
                            ->where('business_registration_type_name', $value)
                            ->exists();

                        if ($exists) {
                            $fail('registration type name already exists .');
                        }
                    }
                ],

                'business_registration_type_code' => [
                    'required',
                    'string',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = OrganizationBusinessRegsitrationType::where('organization_id', $org_id)
                            ->where('business_registration_type_code', $value)
                            ->exists();

                        if ($exists) {
                            $fail('registration type code already exists.');
                        }
                    }
                ],

                'description' => 'nullable|string|max:255',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $registrationType = OrganizationBusinessRegsitrationType::create([
                'organization_id' => $org_id,
                'business_registration_type_name' => $request->business_registration_type_name,
                'business_registration_type_code' => $request->business_registration_type_code,
                'description' => $request->description,
            ]);

            return response()->json([
                'message' => 'Organization business registration type created successfully.',
                'data' => $registrationType
            ], 201);

        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json([
                'error' => 'Database error: ' . $e->getMessage()
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong: ' . $e->getMessage()
            ], 500);
        }
    }



    public function show(Request $request, $org_id, $business_reg_type_id)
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
                'organization_business_registration_type_id' => $business_reg_type_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|exists:organizations,organization_id',
                'organization_business_registration_type_id' => 'required|exists:organization_business_registration_types,organization_business_registration_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $organizationRegistrationtype = OrganizationBusinessRegsitrationType::findOrFail($business_reg_type_id);
            ;
            return response()->json([
                'message' => 'Organization Business Registration type',
                'organizationBusinessRegistrationtype' => $organizationRegistrationtype
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong: ' . $e->getMessage()
            ], 500);
        }
    }



    public function update(Request $request, $org_id, $business_reg_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'Unauthorized'
                ], 401);
            }

            $request->merge([
                'organization_id' => $org_id,
                'organization_business_registration_type_id' => $business_reg_type_id
            ]);

            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_business_registration_type_id' => 'required|exists:organization_business_registration_types,organization_business_registration_type_id',

               'business_registration_type_name' => [
    'sometimes',
    'nullable',
    'string',
    function ($attribute, $value, $fail) use ($org_id, $business_reg_type_id) {
        $exists = OrganizationBusinessRegsitrationType::where('organization_id', $org_id)
            ->where('business_registration_type_name', $value)
            ->where('organization_business_registration_type_id', '!=', $business_reg_type_id)
            ->exists();
        if ($exists) {
            $fail('Registration type already exists.');
        }
    }
],


                'business_registration_type_code' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:10', // optional limit
                    function ($attribute, $value, $fail) use ($org_id, $business_reg_type_id) {
                        if ($value === null) {
                            return;
                        }
                        $exists = OrganizationBusinessRegsitrationType::where('organization_id', $org_id)
                            ->where('business_registration_type_code', $value)
                            ->where('organization_business_registration_type_id', '!=', $business_reg_type_id)
                            ->exists();
                        if ($exists) {
                            $fail('Registration type code already exists.');
                        }
                    }
                ],

                'description' => 'nullable|string|max:255',
            ];

            $validator = Validator::make($request->all(), $rules);

           

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $registerType = OrganizationBusinessRegsitrationType::findOrFail($business_reg_type_id);

            $registerType->update($request->only([
                'business_registration_type_name',
                'business_registration_type_code',
                'description'
            ]));

            return response()->json([
                'message' => 'Registration type updated successfully.',
                'registertype' => $registerType
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function destroy(Request $request, $org_id, $business_reg_type_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_business_registration_type_id' => $business_reg_type_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_business_registration_type_id' => 'required|exists:organization_business_registration_types,organization_business_registration_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $businessregisterationtype = OrganizationBusinessRegsitrationType::find($business_reg_type_id);
            $businessregisterationtype->delete();
            return response()->json([
                'message' => 'Organization Business Unit Deleted Successfully'
            ], 200); // or just remove 200 — it's the default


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
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }

}












