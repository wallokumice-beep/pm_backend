<?php

namespace App\Http\Controllers\PersonController;
use App\Models\PersonModel\PersonDocument;
use App\Models\PersonModel\PersonDocumentSectionLink;
use App\Models\PersonModel\PersonDocumentTypes;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;

use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PersonDocumentController extends Controller
{
    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
    }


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
                $workshift = PersonDocument::with('OrganizationPerson.Person', 'DocumentType', 'SectionLink.ProfileSection')->where('organization_id', $org_id)->get();

                if ($workshift->isEmpty()) {
                    return response()->json([
                        'message' => 'person document not found.'
                    ], 404);
                }
                $mappedWorkshift = $workshift->map(function ($dep) {
                    $person = $dep->OrganizationPerson->Person ?? null;
                    $employeeName = $person
                        ? trim(($person->first_name ?? '') . ' ' . ($person->middle_name ?? '') . ' ' . ($person->last_name ?? ''))
                        : '';
                    return [
                        'employee_name' => $employeeName,
                        'document_type' => $dep->DocumentType->document_type_name ?? '',
                        'document_name' => $dep->document_name ?? '',
                    ];
                });
                return response()->json($mappedWorkshift);
            }






            $query = PersonDocument::with('OrganizationPerson.Person', 'DocumentType', 'SectionLink.ProfileSection')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('document_name', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'document' => $data,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }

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
                'module_id'       => 'person_documents',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'person_document_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'person_documents');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for person_documents', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters
                $query = PersonDocument::with('OrganizationPerson.Person', 'DocumentType', 'SectionLink.ProfileSection')
                    ->where('person_documents.organization_id', $org_id);

                $filters = $request->input('filters', []);
                \Log::info('Applying filters to person_documents', ['filters' => $filters]);
                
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
                    if ($field === 'document_name' || stripos($field, 'document_name') !== false) {
                        $field = 'person_documents.document_name';
                    } elseif ($field === 'person_document_type_id' || stripos($field, 'document_type') !== false) {
                        $field = 'person_documents.person_document_type_id';
                    } elseif ($field === 'organization_person_id' || stripos($field, 'employee') !== false || stripos($field, 'person') !== false) {
                        $field = 'person_documents.organization_person_id';
                    } else {
                        // Try to find the field in the table
                        if (DB::getSchemaBuilder()->hasColumn('person_documents', $field)) {
                            $field = 'person_documents.' . $field;
                        } else {
                            \Log::warning('Field not found in person_documents table', ['field' => $originalField]);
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
                $total = $query->distinct()->count('person_documents.person_document_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $documents = $query->distinct()
                    ->select('person_documents.*')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($documents)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch person documents data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $documents = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($documents), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
                \Log::info('Metadata engine succeeded for person_documents', ['count' => count($documents)]);
            }

            if (empty($documents)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedDocuments = collect($documents)->map(function ($doc) {
                $docArray = is_array($doc) ? $doc : (array) $doc;

                // Normalize field names - handle variations from metadata engine
                $docId = $docArray['person_document_id'] ?? $docArray['id'] ?? null;
                $docName = $docArray['document_name'] ?? $docArray['name'] ?? '';
                $docTypeId = $docArray['person_document_type_id'] ?? $docArray['document_type_id'] ?? null;
                $orgPersonId = $docArray['organization_person_id'] ?? $docArray['employee_id'] ?? null;
                
                // Get employee name and code from related data
                $employeeName = '';
                $empCode = '';
                $documentTypeName = '';
                
                if (isset($docArray['organization_person']) && isset($docArray['organization_person']['person'])) {
                    $person = $docArray['organization_person']['person'];
                    $employeeName = trim(($person['first_name'] ?? '') . ' ' . ($person['middle_name'] ?? '') . ' ' . ($person['last_name'] ?? ''));
                }
                
                if (isset($docArray['organization_person'])) {
                    $empCode = $docArray['organization_person']['person_code'] ?? '';
                }
                
                if (isset($docArray['document_type'])) {
                    $documentTypeName = $docArray['document_type']['document_type_name'] ?? '';
                } elseif (isset($docArray['document_type_name'])) {
                    $documentTypeName = $docArray['document_type_name'];
                }

                return [
                    'person_document_id' => $docId,
                    'id' => $docId,
                    'document_name' => $docName,
                    'person_document_type_id' => $docTypeId,
                    'organization_person_id' => $orgPersonId,
                    'document_url' => $docArray['document_url'] ?? null,
                    'organization_id' => $docArray['organization_id'] ?? null,
                    'Employee_name' => $employeeName,
                    'emp_code' => $empCode,
                    'document_type_name' => $documentTypeName,
                    'document_type' => $documentTypeName,
                    'created_at' => $docArray['created_at'] ?? null,
                    'updated_at' => $docArray['updated_at'] ?? null,
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedDocuments,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for person_documents', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch person documents data',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function store(Request $request, $org_id)
    {
        try {
            // Merge organization_id from route parameter
            $request->merge(['organization_id' => $org_id]);

            // Validation
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'document_name' => 'required|string|max:100',
                'person_document_type_id' => 'required|integer|exists:person_document_types,person_document_type_id',
                'organization_person_id' => 'required|integer|exists:organization_persons,organization_person_id',
                'document_url' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
                'organization_entity_id' => 'nullable|integer',
                'organization_person_profile_section_id' => 'nullable|array',
                'organization_person_profile_section_id.*' => 'integer'
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $data = $request->only([
                'organization_person_id',
                'organization_id',
                'document_name',
                'person_document_type_id',
                'organization_entity_id',
                'organization_person_profile_section_id',
            ]);
            // Ensure organization_person_id and organization_id are explicitly set
            $data['organization_person_id'] = $request->organization_person_id;
            $data['organization_id'] = $org_id;

            // Handle file upload
            if ($request->hasFile('document_url') && $request->file('document_url')->isValid()) {
                $file = $request->file('document_url');
                $path = $file->store('documents', 'public');
                $data['document_url'] = $path; // Store relative path
            } else {
                $data['document_url'] = $request->input('document_url', null);
            }




            $personDocument = PersonDocument::create($data);


            // add data in profile  section link table 
            // Add the data in profile section link table
            if (!empty($data['organization_person_profile_section_id'])) {
                foreach ($data['organization_person_profile_section_id'] as $section_id) {
                    PersonDocumentSectionLink::create([
                        'person_document_id' => $personDocument->person_document_id,
                        'organization_id' => $org_id,
                        'organization_person_profile_section_id' => $section_id,
                        'organization_entity_id' => $data['organization_entity_id'] ?? null, // optional
                    ]);
                }
            }



            return response()->json([
                'message' => 'Person Document Added Successfully.',
                'personDocument' => $personDocument
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

      public function show(Request $request, $org_id, $document_id)
    {
        try {
            $request->merge(['organization_id' => $org_id, 'person_document_id' => $document_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'person_document_id' => 'required|integer|exists:person_documents,person_document_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $personDocument = PersonDocument::where('person_document_id', $document_id)->first();
            $personDocument->load('SectionLink.ProfileSection');

            if (!$personDocument) {
                return response()->json(['error' => 'PersonDocument not found'], 404);
            }
            // Transform document URL (use raw value so accessor is not applied twice)
            $personDocumentArray = $personDocument->toArray();
            $personDocumentArray['document_url'] = $personDocument->getDocumentUrlAttribute(
                $personDocument->getRawOriginal('document_url')
            );
            return response()->json([
                'message' => 'Person Document Found',
                'personDocument' => $personDocumentArray
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $document_id)
    {
        try {
            // Find existing document
            $personDocument = PersonDocument::where('person_document_id', $document_id)
                ->where('organization_id', $org_id)
                ->first();


            if (!$personDocument) {
                return response()->json(['error' => 'Person Document not found.'], 404);
            }

            $request->merge(['organization_id' => $org_id]);

            // Validation - all fields nullable
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'document_name' => 'nullable|string|max:100',
                'person_document_type_id' => 'nullable|integer|exists:person_document_types,person_document_type_id',
                'organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'document_url' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
                'organization_entity_id' => 'nullable|integer',
                'organization_person_profile_section_id' => 'nullable|array',
                'organization_person_profile_section_id.*' => 'integer'
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();

            // Prepare update data
            $updateData = [
                'document_name' => $data['document_name'] ?? $personDocument->document_name,
                'person_document_type_id' => $data['person_document_type_id'] ?? $personDocument->person_document_type_id,
                'organization_person_id' => $data['organization_person_id'] ?? $personDocument->organization_person_id,
                'organization_entity_id' => $data['organization_entity_id'] ?? $personDocument->organization_entity_id,
                // keep current document_url, will overwrite if new file uploaded
                'document_url' => $personDocument->document_url
            ];

            // Handle file upload
            if ($request->hasFile('document_url') && $request->file('document_url')->isValid()) {
                $file = $request->file('document_url');
                $path = $file->store('documents', 'public');
                $updateData['document_url'] = $path;
            }

            // Update document
            $personDocument->update($updateData);

            // Sync profile section links
            if (isset($data['organization_person_profile_section_id']) && is_array($data['organization_person_profile_section_id'])) {
                // Delete old links
                    PersonDocumentSectionLink::where('person_document_id', $personDocument->person_document_id)->delete();

                // Insert new links
                foreach ($data['organization_person_profile_section_id'] as $section_id) {
                    PersonDocumentSectionLink::create([
                        'person_document_id' => $personDocument->person_document_id,
                        'organization_id' => $org_id,
                        'organization_person_profile_section_id' => $section_id,
                        'organization_entity_id' => $data['organization_entity_id'] ?? null,
                    ]);
                }
            }

            return response()->json([
                'message' => 'Person Document Updated Successfully.',
                'personDocument' => $personDocument->fresh() // return updated data
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function destroy(Request $request, $org_id, $document_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'person_document_id' => $document_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'person_document_id' => 'required|integer|exists:person_documents,person_document_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $personDocumentSectionLink = PersonDocumentSectionLink::where('person_document_id', $document_id)->delete();
            if (!$personDocumentSectionLink) {
                return response()->json(['error' => 'Person Document Section Link not found.'], 404);
            }
            $personDocument = PersonDocument::where('person_document_id', $document_id)->delete();
            if (!$personDocument) {
                return response()->json(['error' => 'Person Document not found.'], 404);
            }
            return response()->json([
                'message' => 'Person Documents Deleted Successfully'
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

}
