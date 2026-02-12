<?php

namespace App\Http\Controllers\SkillsController;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\SkillModels\SkillElement;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Exception;
use Illuminate\Http\Request;

class SkillElementController extends Controller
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
                'module_id'       => 'skill_elements',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_skill_element_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'skill_elements');
            $metaData = json_decode($metadataResponse->getContent(), true);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::error('Metadata engine failed for skill_elements', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                
                // Fallback: Manual query with filters
                $query = DB::table('organization_skill_elements')
                    ->where('organization_skill_elements.organization_id', $org_id)
                    ->select('organization_skill_elements.*');

                $filters = $request->input('filters', []);
                foreach ($filters as $filter) {
                    $field = $filter['field'] ?? '';
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? '';

                    if (empty($field)) continue;

                    if ($field === 'skill_element_name' || stripos($field, 'name') !== false) {
                        $field = 'organization_skill_elements.skill_element_name';
                    } elseif ($field === 'skill_element_short_name' || stripos($field, 'short') !== false) {
                        $field = 'organization_skill_elements.skill_element_short_name';
                    } elseif ($field === 'description') {
                        $field = 'organization_skill_elements.description';
                    } else {
                        $field = 'organization_skill_elements.' . $field;
                    }

                    if ($operator === 'contains' || $operator === 'like') {
                        if (!empty($value)) {
                            $query->where($field, 'like', '%' . $value . '%');
                        }
                    } elseif ($operator === 'equals' || $operator === '=') {
                        if (!empty($value)) {
                            if (is_array($value)) {
                                $query->whereIn($field, $value);
                            } else {
                                $query->where($field, '=', $value);
                            }
                        }
                    } elseif ($operator === 'not_equals' || $operator === '!=') {
                        if (!empty($value)) {
                            if (is_array($value)) {
                                $query->whereNotIn($field, $value);
                            } else {
                                $query->where($field, '!=', $value);
                            }
                        }
                    }
                }

                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $total = $query->distinct()->count('organization_skill_elements.organization_skill_element_id');
                $totalPages = ceil($total / $pageSize);
                $offset = ($page - 1) * $pageSize;

                $elements = $query->distinct()
                    ->select('organization_skill_elements.*')
                    ->offset($offset)
                    ->limit($pageSize)
                    ->get()
                    ->toArray();

                if (empty($elements)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch skill elements data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $page, 'limit' => $pageSize, 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $page, 'limit' => $pageSize, 'total' => $total, 'totalPages' => $totalPages, 'hasPrev' => $page > 1, 'hasNext' => $page < $totalPages];
            } else {
                $elements = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($elements), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($elements)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedElements = collect($elements)->map(function ($element) {
                $elementArray = is_array($element) ? $element : (array) $element;

                return [
                    'organization_skill_element_id' => $elementArray['organization_skill_element_id'],
                    'organization_id' => $elementArray['organization_id'] ?? null,
                    'skill_element_name' => $elementArray['skill_element_name'] ?? '',
                    'skill_element_short_name' => $elementArray['skill_element_short_name'] ?? '',
                    'description' => $elementArray['description'] ?? '',
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedElements,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for skill_elements', [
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
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            if ($request->input('mode') == 1) {
                $funrole = SkillElement::with('ElementsGroups')->where('organization_id', $org_id)->get();
                if ($funrole->isEmpty()) {
                    return response()->json([
                        'message' => 'Skill Element  not found.'
                    ], 404);
                }
                $mappedfunrole = $funrole->map(function ($dep) {
                    return [
                        'skill_element_name' => $dep->skill_element_name  ?? '',
                        'skill_element_short_name' => $dep->skill_element_short_name ?? '',
                        'description' => $dep->description ?? '',
                    ];
                });
                return response()->json($mappedfunrole);
            }
            $query = SkillElement::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('skill_element_name', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'skill' => $data,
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

                'skill_element_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = SkillElement::where('organization_id', $org_id)
                            ->where('skill_element_name', $value)
                            ->exists();

                        if ($exists) {
                            $fail('element  name already exists.');
                        }
                    }
                ],


                'skill_element_short_name' => [
                    'required',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = SkillElement::where('organization_id', $org_id)
                            ->where('skill_element_short_name', $value)
                            ->exists();

                        if ($exists) {
                            $fail('skill short name already exists.');
                        }
                    }
                ],



                'description' => 'nullable|string',

            ]);

            if ($validator->fails()) {
                return response()->json([
                    'errors' => $validator->errors()
                ], 422);
            }

            $data = $request->all();
            SkillElement::create($data);
            return response()->json([
                'message' => 'Skill Element  Added Successfully.',

            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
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
            $request->merge(['organization_id' => $org_id, 'organization_skill_element_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_element_id' => 'required|integer|exists:organization_skill_elements,organization_skill_element_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $category = SkillElement::find($id);
            return response()->json([
                'skill' => $category
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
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
            $request->merge([
                'organization_id' => $org_id,
                'organization_skill_element_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_element_id' => 'required|integer|exists:organization_skill_elements,organization_skill_element_id',
                'skill_element_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = SkillElement::where('organization_id', $org_id)
                            ->where('skill_element_name', $value)
                            ->where('organization_skill_element_id', '!=', $id)
                            ->exists();

                        if ($exists) {
                            $fail('skill name already exists.');
                        }
                    }
                ],
                'skill_element_short_name' => [
                    'required',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = SkillElement::where('organization_id', $org_id)
                            ->where('skill_element_short_name', $value)
                            ->where('organization_skill_element_id', '!=', $id)
                            ->exists();

                        if ($exists) {
                            $fail('skill short name already exists.');
                        }
                    }
                ],
                'description' => 'nullable|string',


            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $category = SkillElement::find($id);
            $category->update(attributes: $request->only([
                'skill_element_name',
                'skill_element_short_name',
                'description'
            ]));
            return response()->json([
                'skill' => $category
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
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
            $request->merge(['organization_id' => $org_id, 'organization_skill_element_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_element_id' => 'required|integer|exists:organization_skill_elements,organization_skill_element_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $category = SkillElement::find($id);
            $category->delete();
            return response()->json([
                'message' => 'Skill Element Deleted SuccessFully !'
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
                'exception' => $e->getMessage() // Optional: remove in production
            ], 500);
        }
    }
}
