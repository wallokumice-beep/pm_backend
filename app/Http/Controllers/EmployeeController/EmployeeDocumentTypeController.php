<?php

namespace App\Http\Controllers\EmployeeController;
use App\Models\EmployeesModel\EmployeeContact;
use App\Models\EmployeesModel\EmployeeDocument;
use App\Models\EmployeesModel\EmployeeDocumentTypes;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeDocumentTypeController extends Controller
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
                'module_id'       => 'employee_document_types',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'employee_document_type_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'employee_document_types');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for employee_document_types', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters
                $query = DB::table('employee_document_types')
                    ->select('employee_document_types.*')
                    ->where('employee_document_types.organization_id', $org_id);

                $filters = $request->input('filters', []);
                \Log::info('Applying filters to employee_document_types', ['filters' => $filters]);
                
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = strtolower($filter['operator'] ?? 'contains');
                    $value = $filter['value'] ?? '';

                    if (empty($field)) {
                        \Log::warning('Empty field in filter', ['filter' => $filter]);
                        continue;
                    }

                    // Map field names - handle various field name variations
                    $originalField = $field;
                    if ($field === 'document_type_name' || $field === 'name' || stripos($field, 'document_type_name') !== false || stripos($field, 'Document Type Name') !== false) {
                        $field = 'employee_document_types.document_type_name';
                    } elseif ($field === 'document_type_short_name' || $field === 'short_name' || stripos($field, 'document_type_short_name') !== false || stripos($field, 'Document Type Short Name') !== false) {
                        $field = 'employee_document_types.document_type_short_name';
                    } elseif ($field === 'description' || stripos($field, 'Description') !== false) {
                        $field = 'employee_document_types.description';
                    } elseif ($field === 'is_active' || stripos($field, 'active') !== false || stripos($field, 'Is Active') !== false) {
                        $field = 'employee_document_types.is_active';
                    } else {
                        // Try to find the field in the table
                        if (DB::getSchemaBuilder()->hasColumn('employee_document_types', $field)) {
                            $field = 'employee_document_types.' . $field;
                        } else {
                            \Log::warning('Field not found in employee_document_types table', ['field' => $originalField]);
                            continue;
                        }
                    }

                    \Log::info('Applying filter', ['original_field' => $originalField, 'mapped_field' => $field, 'operator' => $operator, 'value' => $value]);

                    // Handle operators that don't require values
                    $requiresValue = !in_array($operator, ['is_null', 'is_not_null', 'is_empty', 'is_not_empty']);

                    if ($operator === 'contains' || $operator === 'like') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value . '%');
                        }
                    } elseif ($operator === 'does_not_contain' || $operator === 'not_like') {
                        if (!empty($value)) {
                            $query->where($field, 'not like', '%' . $value . '%');
                        }
                    } elseif ($operator === 'starts_with') {
                        if (!empty($value)) {
                            $query->where($field, 'like', $value . '%');
                        }
                    } elseif ($operator === 'ends_with') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value);
                        }
                    } elseif ($operator === 'equals' || $operator === '=') {
                        if (!empty($value)) {
                            if (is_array($value)) {
                                $query->whereIn($field, $value);
                            } else {
                                $query->where($field, '=', $value);
                            }
                        }
                    } elseif ($operator === 'not_equals' || $operator === '!=' || $operator === 'not_equal') {
                        if (!empty($value)) {
                            if (is_array($value)) {
                                $query->whereNotIn($field, $value);
                            } else {
                                $query->where($field, '!=', $value);
                            }
                        }
                    } elseif ($operator === 'is_null' || $operator === 'is_empty') {
                        $query->whereNull($field);
                    } elseif ($operator === 'is_not_null' || $operator === 'is_not_empty') {
                        $query->whereNotNull($field);
                    } elseif ($operator === 'greater_than' || $operator === '>') {
                        if (!empty($value)) {
                            $query->where($field, '>', $value);
                        }
                    } elseif ($operator === 'less_than' || $operator === '<') {
                        if (!empty($value)) {
                            $query->where($field, '<', $value);
                        }
                    } elseif ($operator === 'greater_than_or_equal' || $operator === '>=') {
                        if (!empty($value)) {
                            $query->where($field, '>=', $value);
                        }
                    } elseif ($operator === 'less_than_or_equal' || $operator === '<=') {
                        if (!empty($value)) {
                            $query->where($field, '<=', $value);
                        }
                    } elseif ($operator === 'between') {
                        if (is_array($value) && count($value) >= 2) {
                            $query->whereBetween($field, [$value[0], $value[1]]);
                        }
                    } elseif ($operator === 'not_between') {
                        if (is_array($value) && count($value) >= 2) {
                            $query->whereNotBetween($field, [$value[0], $value[1]]);
                        }
                    } else {
                        \Log::warning('Unknown operator', ['operator' => $operator, 'field' => $field]);
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $total = $query->distinct()->count('employee_document_types.employee_document_type_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $documentTypes = $query->distinct()
                    ->select('employee_document_types.*')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($documentTypes)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch document types data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $documentTypes = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($documentTypes), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
                \Log::info('Metadata engine succeeded for employee_document_types', ['count' => count($documentTypes)]);
            }

            if (empty($documentTypes)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedTypes = collect($documentTypes)->map(function ($type) {
                $typeArray = is_array($type) ? $type : (array) $type;

                // Normalize field names - handle variations from metadata engine
                $docTypeId = $typeArray['employee_document_type_id'] ?? $typeArray['id'] ?? null;
                $docTypeName = $typeArray['document_type_name'] ?? $typeArray['name'] ?? '';
                $docTypeShortName = $typeArray['document_type_short_name'] ?? $typeArray['short_name'] ?? '';
                $description = $typeArray['description'] ?? '';
                $isActive = $typeArray['is_active'] ?? $typeArray['isActive'] ?? 0;

                return [
                    'employee_document_type_id' => $docTypeId,
                    'id' => $docTypeId,
                    'document_type_name' => $docTypeName,
                    'document_type_short_name' => $docTypeShortName,
                    'description' => $description,
                    'is_active' => $isActive,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedTypes,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for employee_document_types', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch document types data',
                'error' => $e->getMessage()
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
                $workshift = EmployeeDocumentTypes::where('organization_id', $org_id)->get();

                if ($workshift->isEmpty()) {
                    return response()->json([
                        'message' => 'workshift not found.'
                    ], 404);
                }
                $mappedWorkshift = $workshift->map(function ($dep) {
                    return [
                        'document_type_name' => $dep->document_type_name,
                        'document_type_short_name' => $dep->document_type_short_name ?? '',
                        'description' => $dep->description ?? '',

                    ];
                });
                return response()->json($mappedWorkshift);
            }





            $query = EmployeeDocumentTypes::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('document_type_name', 'like', "%{$search}%")
                      ->orWhere('document_type_short_name', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'documentType' => $data,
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
                'document_type_name' => [
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('employee_document_types', 'document_type_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],

                'document_type_short_name' => [
                    'nullable',
                    'string',
                    'max:100',
                    Rule::unique('employee_document_types', 'document_type_short_name')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],

                'description' => 'nullable|string|max:1000',
                'is_active' => 'nullable|boolean',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $employeeDocument = EmployeeDocumentTypes::create(array_merge($data));
            return response()->json([
                'message' => 'Employees Document Types Added SuccessFully.',
                'employeeDocument' => $employeeDocument
            ], 201);
        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $document_type_id)
    {
        try {
            $request->merge(['organization_id' => $org_id, 'employee_document_type_id' => $document_type_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_document_type_id' => 'required|integer|exists:employee_document_types,employee_document_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $employeeDocument = EmployeeDocumentTypes::find($document_type_id);
            return response()->json([
                'message' => 'Employee Document Type Found',
                'employeeDocumentTypes' => $employeeDocument
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $document_type_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'employee_document_type_id ' => $document_type_id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'employee_document_type_id' => 'required|integer|exists:employee_document_types,employee_document_type_id',
                'document_type_name' => [
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('employee_document_types', 'document_type_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        })
                        ->ignore($document_type_id, 'employee_document_type_id'),
                ],

                'document_type_short_name' => [
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('employee_document_types', 'document_type_short_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        })
                        ->ignore($document_type_id, 'employee_document_type_id'),
                ],

                'description' => 'nullable|string',
                'is_active' => 'nullable|boolean',
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $employeeDocumentType = EmployeeDocumentTypes::find($document_type_id);
            $employeeDocumentType->update($request->only([
                'document_type_name',
                'document_type_short_name',
                'description',
                'is_active',
            ]));

            return response()->json([
                'message' => 'Employee Document Type Updated Successfully.',
                'employeeDocumentType' => $employeeDocumentType
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

public function destroy(Request $request, $org_id, $document_type_id)
{
    try {
        // Validate org and document type existence
        $request->merge([
            'organization_id' => $org_id,
            'employee_document_type_id' => $document_type_id,
        ]);

        $validator = Validator::make($request->all(), [
            'organization_id' => 'required|integer|exists:organizations,organization_id',
            'employee_document_type_id' => 'required|integer|exists:employee_document_types,employee_document_type_id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $employeeDocumentType = EmployeeDocumentTypes::find($document_type_id);

        if (!$employeeDocumentType) {
            return response()->json([
                'message' => 'Document type not found.'
            ], 404);
        }

        // ✅ Check if this type is assigned to any employee document
        $isAssigned = EmployeeDocument::where('organization_id', $org_id)
            ->where('employee_document_type_id', $document_type_id)
            ->exists();

        if ($isAssigned) {
            return response()->json([
                'message' => 'This document type is already assigned and cannot be deleted until reassigned.'
            ], 400);
        }

        // ✅ Safe to delete
        $employeeDocumentType->delete();

        return response()->json([
            'message' => 'Employee Document type deleted successfully.'
        ], 200);

    } catch (\Exception $e) {
        return response()->json([
            'error' => 'Something went wrong. Please try again later.',
            'details' => $e->getMessage()
        ], 500);
    }
}

}
