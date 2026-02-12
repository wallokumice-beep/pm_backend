<?php

namespace App\Http\Controllers\OrganizationController;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use App\Models\OrganizationModel\OrganizationPersonIdentificationType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Exception;

class OrganizationPersonIdentificationTypeController extends Controller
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
                'module_id'       => 'organization_person_identification_types',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_person_identification_type_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_person_identification_types');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::info('Metadata engine fallback for organization_person_identification_types', ['response' => $metaData ?? []]);

                $query = DB::table('organization_person_identification_types')
                    ->where('organization_id', $org_id);

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    $tableField = 'organization_person_identification_types.' . $field;
                    if (!in_array($field, ['identification_type_name', 'description', 'min_length', 'max_length', 'organization_id'])) {
                        $tableField = 'organization_person_identification_types.' . $field;
                    }

                    if ($operator === 'contains' || $operator === 'like') {
                        if ($value !== '' && $value !== null) {
                            if (in_array($field, ['min_length', 'max_length'])) {
                                $query->where($tableField, '=', $value);
                            } else {
                                $query->where($tableField, 'like', '%' . $value . '%');
                            }
                        }
                    } elseif ($operator === 'equals' || $operator === '=') {
                        if ($value !== '' && $value !== null) {
                            $query->where($tableField, '=', $value);
                        }
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $sortField = $request->input('sort.field') ?? $request->input('sortBy', 'organization_person_identification_type_id');
                $sortDirection = $request->input('sort.direction') ?? $request->input('sortOrder', 'desc');
                $allowedSort = ['organization_person_identification_type_id', 'identification_type_name', 'min_length', 'max_length', 'description'];
                if (!in_array($sortField, $allowedSort)) {
                    $sortField = 'organization_person_identification_type_id';
                }
                $query->orderBy('organization_person_identification_types.' . $sortField, $sortDirection === 'asc' ? 'asc' : 'desc');

                $total = $query->distinct()->count('organization_person_identification_types.organization_person_identification_type_id');
                $totalPages = (int) $pageSize > 0 ? (int) ceil($total / $pageSize) : 1;
                $offset = ((int) $page - 1) * (int) $pageSize;

                $types = $query->distinct()
                    ->select('organization_person_identification_types.*')
                    ->offset($offset)
                    ->limit((int) $pageSize ?: 10)
                    ->get()
                    ->toArray();

                $metaData = [
                    'success' => true,
                    'data' => $types,
                    'pagination' => [
                        'page' => (int) $page,
                        'pageSize' => (int) $pageSize,
                        'limit' => (int) $pageSize,
                        'total' => $total,
                        'totalPages' => $totalPages,
                        'hasPrev' => (int) $page > 1,
                        'hasNext' => (int) $page < $totalPages
                    ]
                ];
            }

            $types = $metaData['data'] ?? [];
            if (empty($types)) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                    'pagination' => $metaData['pagination'] ?? [
                        'page' => $request->input('page', 1),
                        'pageSize' => $request->input('pageSize', 10),
                        'limit' => $request->input('pageSize', 10),
                        'total' => 0,
                        'totalPages' => 1,
                        'hasPrev' => false,
                        'hasNext' => false
                    ],
                    'filters' => $request->input('filters', [])
                ], 200);
            }

            $formattedTypes = collect($types)->map(function ($type) {
                $typeArray = is_array($type) ? $type : (array) $type;
                return [
                    'organization_person_identification_type_id' => $typeArray['organization_person_identification_type_id'] ?? null,
                    'organization_id' => $typeArray['organization_id'] ?? null,
                    'organization_entity_id' => $typeArray['organization_entity_id'] ?? null,
                    'organization_configuration_template_id' => $typeArray['organization_configuration_template_id'] ?? null,
                    'identification_type_name' => $typeArray['identification_type_name'] ?? '',
                    'min_length' => $typeArray['min_length'] ?? null,
                    'max_length' => $typeArray['max_length'] ?? null,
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
            \Log::error('Error in indexWithFilters for organization_person_identification_types', [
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
            if ($mode == 2) {
                return $this->indexWithFilters($request, $org_id);
            }
            $user = Auth::guard('applicationusers')->user();
    
            // Authorized organizations
            $organizationIds = $user->Client->Organization
                ->pluck('organization_id')
                ->toArray();
    
            if (!in_array((int) $org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
    
            // Validate organization
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
    
            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }
    
            if ($request->input('mode') == 1) {
    
                $types = OrganizationPersonIdentificationType::where(
                    'organization_id',
                    $org_id
                )->get();
    
                if ($types->isEmpty()) {
                    return response()->json([
                        'message' => 'Person Identification Types not found.'
                    ], 404);
                }
    
                $mappedTypes = $types->map(function ($type) {
                    return [
                        'identification_type_name' => $type->identification_type_name,
                        'min_length'               => $type->min_length ?? '',
                        'max_length'               => $type->max_length ?? '',
                        'description'              => $type->description ?? '',
                    ];
                });
    
                return response()->json($mappedTypes);
            }
    
            /**
             * DEFAULT MODE
             * Full data
             */
            $personIdentificationTypes =
                OrganizationPersonIdentificationType::where(
                    'organization_id',
                    $org_id
                )->get();
    
            return response()->json([
                'message' => 'All Person Identification Types',
                'personIdentificationTypes' => $personIdentificationTypes
            ], 200);
    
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
                    'messages' => 'unauthorized'
                ], 401);
            }
            $validated = $request->validate([
                'identification_type_name' => [
                    'required',
                    'string',
                    'max:50',
                    Rule::unique('organization_person_identification_types', 'identification_type_name')
                        ->where('organization_id', $org_id),
                ],
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_configuration_template_id' => 'nullable|integer|exists:organization_configuration_templates,organization_configuration_template_id',
                'min_length' => 'required|integer',
                'max_length' => 'required|integer',
                'description' => 'nullable|string',
            ]);
            $validated['organization_id'] = $org_id;
            $personIdentificationType = OrganizationPersonIdentificationType::create($validated);
            return response()->json([
                'message' => 'Added Successfully',
                'personIdentificationType' => $personIdentificationType
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation error',
                'errors' => $e->errors()
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'An error occurred while creating the person identification type.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_person_identification_type_id' => $id]);
            $request->validate([
                'organization_person_identification_type_id' => 'required|exists:organization_person_identification_types,organization_person_identification_type_id',
            ]);
            $personIdentificationType = OrganizationPersonIdentificationType::where('organization_id', $org_id)
                ->findOrFail($id);
            return response()->json($personIdentificationType, 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'messages' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong: ' . $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $org_id, $id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_person_identification_type_id' => $id]);
            $request->validate([
                'organization_person_identification_type_id' => 'required|exists:organization_person_identification_types,organization_person_identification_type_id',
            ]);
            $personIdentificationType = OrganizationPersonIdentificationType::where('organization_id', $org_id)
                ->findOrFail($id);
            $personIdentificationType->delete();
            return response()->json([
                'message' => 'Organization person identification type deleted successfully.'
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed',
                'messages' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong: ' . $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }
            $request->merge(['organization_person_identification_type_id' => $id]);
            $request->validate([
                'organization_person_identification_type_id' => 'required|exists:organization_person_identification_types,organization_person_identification_type_id',
            ]);
            $validated = $request->validate([
                'identification_type_name' => [
                    'sometimes',
                    'string',
                    'max:50',
                    Rule::unique('organization_person_identification_types', 'identification_type_name')
                        ->where('organization_id', $org_id)
                        ->ignore($id, 'organization_person_identification_type_id'),
                ],
                'organization_entity_id' => 'sometimes|nullable|integer|exists:organization_entities,organization_entity_id',
                'organization_configuration_template_id' => 'sometimes|nullable|integer|exists:organization_configuration_templates,organization_configuration_template_id',
                'min_length' => 'sometimes|integer',
                'max_length' => 'sometimes|integer',
                'description' => 'sometimes|nullable|string',
            ]);
            $personIdentificationType = OrganizationPersonIdentificationType::where('organization_id', $org_id)
                ->findOrFail($id);
            $personIdentificationType->update($validated);
            return response()->json([
                'message' => 'Updated successfully',
                'personIdentificationType' => $personIdentificationType
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Validation error',
                'errors' => $e->errors()
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'message' => 'An error occurred while updating the person identification type.',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
