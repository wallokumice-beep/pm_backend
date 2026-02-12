<?php

namespace App\Http\Controllers\OrganizationController;
use App\Models\EmployeesModel\Employees;
use App\Models\GeneralModel\GeneralCities;
use App\Models\OrganizationModel\OrganizationDepartmentLocation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\OrganizationLocation;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;

class OrganizationLocationController extends Controller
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

            // Transform filter field names to match metadata field_keys
            $filters = $request->input('filters', []);
            $transformedFilters = [];
            
            // Map frontend field names (case-insensitive) to metadata field_keys
            $fieldMapping = [
                'city' => 'city',
                'state' => 'state',
                'country' => 'country',
                'location_ownership_type' => 'location_ownership_type',
                'locationownershiptype' => 'location_ownership_type',
                'locationownership' => 'location_ownership_type',
            ];
            
            foreach ($filters as $filter) {
                $field = $filter['field'] ?? null;
                $operator = $filter['operator'] ?? 'contains';
                $value = $filter['value'] ?? null;
                
                if (!$field) {
                    continue; // Skip invalid filters
                }
                
                // Normalize field name (lowercase, remove spaces, handle variations)
                $normalizedField = strtolower(trim(str_replace([' ', '_'], '', $field)));
                
                // Check if normalized field matches any mapping key
                $mappedField = null;
                foreach ($fieldMapping as $key => $metaField) {
                    $normalizedKey = strtolower(trim(str_replace([' ', '_'], '', $key)));
                    if ($normalizedField === $normalizedKey || $normalizedField === strtolower($metaField)) {
                        $mappedField = $metaField;
                        break;
                    }
                }
                
                // If no mapping found, try direct match or use original field
                if (!$mappedField) {
                    // Check if it's already a valid metadata field_key
                    $mappedField = $fieldMapping[strtolower($field)] ?? $field;
                }
                
                $transformedFilters[] = [
                    'field' => $mappedField,
                    'operator' => $operator,
                    'value' => $value,
                ];
            }
            
            \Log::info('Location filters transformation', [
                'original_filters' => $filters,
                'transformed_filters' => $transformedFilters,
                'org_id' => $org_id,
            ]);

            $metadataRequest = new Request([
                'module_id'       => 'locations',
                'organization_id' => $org_id,
                'filters'         => $transformedFilters,
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_location_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'locations');
            $metaData = json_decode($metadataResponse->getContent(), true);
            
            \Log::info('Metadata engine response for locations', [
                'success' => $metaData['success'] ?? false,
                'data_count' => isset($metaData['data']) ? count($metaData['data']) : 0,
                'error' => $metaData['error'] ?? null,
                'message' => $metaData['message'] ?? null,
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                \Log::warning('Metadata engine failed for locations, using fallback query', [
                    'response' => $metaData, 
                    'request' => $metadataRequest->all(),
                    'filters' => $transformedFilters
                ]);
                
                // Fallback: Apply filters manually using DB query builder with joins
                $query = DB::table('organization_locations')
                    ->where('organization_locations.organization_id', $org_id);
                
                $needsCityJoin = false;
                $needsStateJoin = false;
                $needsCountryJoin = false;
                $needsOwnershipJoin = false;
                
                // Check which joins are needed
                foreach ($transformedFilters as $filter) {
                    $field = $filter['field'] ?? null;
                    if ($field === 'city') $needsCityJoin = true;
                    elseif ($field === 'state') $needsStateJoin = true;
                    elseif ($field === 'country') $needsCountryJoin = true;
                    elseif ($field === 'location_ownership_type') $needsOwnershipJoin = true;
                }
                
                // Add joins
                if ($needsCityJoin) {
                    $query->leftJoin('general_cities', 'organization_locations.general_city_id', '=', 'general_cities.general_city_id');
                }
                if ($needsStateJoin) {
                    $query->leftJoin('general_states', 'organization_locations.general_state_id', '=', 'general_states.general_state_id');
                }
                if ($needsCountryJoin) {
                    $query->leftJoin('general_countries', 'organization_locations.general_country_id', '=', 'general_countries.general_country_id');
                }
                if ($needsOwnershipJoin) {
                    $query->leftJoin('organization_location_ownership_types', 'organization_locations.organization_location_ownership_type_id', '=', 'organization_location_ownership_types.organization_location_ownership_type_id');
                }
                
                // Apply filters manually
                foreach ($transformedFilters as $filter) {
                    $field = $filter['field'] ?? null;
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? null;
                    
                    if (!$field || ($operator !== 'is_null' && $operator !== 'is_not_null' && empty($value))) {
                        continue;
                    }
                    
                    // Handle relationship-based filters using joined tables
                    if ($field === 'city') {
                        if ($operator === 'contains') {
                            $query->where('general_cities.city_name', 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $query->whereIn('general_cities.city_name', is_array($value) ? $value : [$value]);
                        }
                    } elseif ($field === 'state') {
                        if ($operator === 'contains') {
                            $query->where('general_states.state_name', 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $query->whereIn('general_states.state_name', is_array($value) ? $value : [$value]);
                        }
                    } elseif ($field === 'country') {
                        if ($operator === 'contains') {
                            $query->where('general_countries.country_name', 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $query->whereIn('general_countries.country_name', is_array($value) ? $value : [$value]);
                        }
                    } elseif ($field === 'location_ownership_type') {
                        if ($operator === 'contains') {
                            $query->where('organization_location_ownership_types.location_ownership_type_name', 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $query->whereIn('organization_location_ownership_types.location_ownership_type_name', is_array($value) ? $value : [$value]);
                        }
                    } else {
                        // Direct column filters
                        if ($operator === 'contains') {
                            $query->where('organization_locations.' . $field, 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $query->whereIn('organization_locations.' . $field, is_array($value) ? $value : [$value]);
                        }
                    }
                }
                
                // Select all columns from organization_locations (use distinct to avoid duplicates from joins)
                $query->select('organization_locations.*')
                    ->distinct();
                
                // Get total count before pagination (need to count distinct IDs)
                $countQuery = DB::table('organization_locations')
                    ->where('organization_locations.organization_id', $org_id);
                
                // Re-apply joins for count
                if ($needsCityJoin) {
                    $countQuery->leftJoin('general_cities', 'organization_locations.general_city_id', '=', 'general_cities.general_city_id');
                }
                if ($needsStateJoin) {
                    $countQuery->leftJoin('general_states', 'organization_locations.general_state_id', '=', 'general_states.general_state_id');
                }
                if ($needsCountryJoin) {
                    $countQuery->leftJoin('general_countries', 'organization_locations.general_country_id', '=', 'general_countries.general_country_id');
                }
                if ($needsOwnershipJoin) {
                    $countQuery->leftJoin('organization_location_ownership_types', 'organization_locations.organization_location_ownership_type_id', '=', 'organization_location_ownership_types.organization_location_ownership_type_id');
                }
                
                // Re-apply filters for count
                foreach ($transformedFilters as $filter) {
                    $field = $filter['field'] ?? null;
                    $operator = $filter['operator'] ?? 'contains';
                    $value = $filter['value'] ?? null;
                    
                    if (!$field || ($operator !== 'is_null' && $operator !== 'is_not_null' && empty($value))) {
                        continue;
                    }
                    
                    if ($field === 'city') {
                        if ($operator === 'contains') {
                            $countQuery->where('general_cities.city_name', 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $countQuery->whereIn('general_cities.city_name', is_array($value) ? $value : [$value]);
                        }
                    } elseif ($field === 'state') {
                        if ($operator === 'contains') {
                            $countQuery->where('general_states.state_name', 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $countQuery->whereIn('general_states.state_name', is_array($value) ? $value : [$value]);
                        }
                    } elseif ($field === 'country') {
                        if ($operator === 'contains') {
                            $countQuery->where('general_countries.country_name', 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $countQuery->whereIn('general_countries.country_name', is_array($value) ? $value : [$value]);
                        }
                    } elseif ($field === 'location_ownership_type') {
                        if ($operator === 'contains') {
                            $countQuery->where('organization_location_ownership_types.location_ownership_type_name', 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $countQuery->whereIn('organization_location_ownership_types.location_ownership_type_name', is_array($value) ? $value : [$value]);
                        }
                    } else {
                        if ($operator === 'contains') {
                            $countQuery->where('organization_locations.' . $field, 'like', '%' . $value . '%');
                        } elseif ($operator === 'equals') {
                            $countQuery->whereIn('organization_locations.' . $field, is_array($value) ? $value : [$value]);
                        }
                    }
                }
                
                $total = $countQuery->distinct()->count('organization_locations.organization_location_id');
                $page = $request->input('page', 1);
                $pageSize = $request->input('pageSize', 10);
                $totalPages = ceil($total / $pageSize);
                
                // Apply pagination
                $locations = $query->skip(($page - 1) * $pageSize)
                    ->take($pageSize)
                    ->get()
                    ->map(function($item) {
                        return (array) $item;
                    })
                    ->toArray();
                
                $metaData['pagination'] = [
                    'page' => $page,
                    'limit' => $pageSize,
                    'total' => $total,
                    'totalPages' => $totalPages,
                    'hasPrev' => $page > 1,
                    'hasNext' => $page < $totalPages
                ];
                
                if (empty($locations)) {
                    return response()->json([
                        'success' => true,
                        'message' => $metaData['message'] ?? 'No locations found',
                        'data' => [],
                        'pagination' => $metaData['pagination'],
                        'filters' => $request->input('filters', [])
                    ], 200);
                }
            } else {
                $locations = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($locations), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            if (empty($locations)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            // Extract IDs to fetch related data
            $cityIds = collect($locations)->pluck('general_city_id')->filter()->unique()->toArray();
            $stateIds = collect($locations)->pluck('general_state_id')->filter()->unique()->toArray();
            $countryIds = collect($locations)->pluck('general_country_id')->filter()->unique()->toArray();
            $ownershipTypeIds = collect($locations)->pluck('organization_location_ownership_type_id')->filter()->unique()->toArray();

            // Fetch cities
            $citiesMap = [];
            if (!empty($cityIds)) {
                $cities = DB::table('general_cities')
                    ->whereIn('general_city_id', $cityIds)
                    ->get()
                    ->keyBy('general_city_id');
                $citiesMap = $cities->map(function ($city) {
                    return $city->city_name ?? '';
                })->toArray();
            }

            // Fetch states
            $statesMap = [];
            if (!empty($stateIds)) {
                $states = DB::table('general_states')
                    ->whereIn('general_state_id', $stateIds)
                    ->get()
                    ->keyBy('general_state_id');
                $statesMap = $states->map(function ($state) {
                    return $state->state_name ?? '';
                })->toArray();
            }

            // Fetch countries
            $countriesMap = [];
            if (!empty($countryIds)) {
                $countries = DB::table('general_countries')
                    ->whereIn('general_country_id', $countryIds)
                    ->get()
                    ->keyBy('general_country_id');
                $countriesMap = $countries->map(function ($country) {
                    return $country->country_name ?? '';
                })->toArray();
            }

            // Fetch ownership types
            $ownershipTypesMap = [];
            if (!empty($ownershipTypeIds)) {
                $ownershipTypes = DB::table('organization_location_ownership_types')
                    ->whereIn('organization_location_ownership_type_id', $ownershipTypeIds)
                    ->get()
                    ->keyBy('organization_location_ownership_type_id');
                $ownershipTypesMap = $ownershipTypes->map(function ($type) {
                    return $type->location_ownership_type_name ?? '';
                })->toArray();
            }

            $formattedLocations = collect($locations)->map(function ($location) use ($citiesMap, $statesMap, $countriesMap, $ownershipTypesMap) {
                $locationArray = is_array($location) ? $location : (array) $location;

                $cityId = $locationArray['general_city_id'] ?? null;
                $stateId = $locationArray['general_state_id'] ?? null;
                $countryId = $locationArray['general_country_id'] ?? null;
                $ownershipTypeId = $locationArray['organization_location_ownership_type_id'] ?? null;

                return [
                    'organization_location_id' => $locationArray['organization_location_id'],
                    'organization_id' => $locationArray['organization_id'] ?? null,
                    'location_name' => $locationArray['location_name'] ?? '',
                    'addressline1' => $locationArray['addressline1'] ?? '',
                    'addressline2' => $locationArray['addressline2'] ?? '',
                    'postal_code' => $locationArray['postal_code'] ?? '',
                    'number_of_floors' => $locationArray['number_of_floors'] ?? null,
                    'area_sq_ft' => $locationArray['area_sq_ft'] ?? null,
                    'location_latitude' => $locationArray['location_latitude'] ?? null,
                    'location_longitude' => $locationArray['location_longitude'] ?? null,
                    'general_city_id' => $cityId,
                    'general_state_id' => $stateId,
                    'general_country_id' => $countryId,
                    'organization_location_ownership_type_id' => $ownershipTypeId,
                    'city' => [
                        'city_name' => ($cityId && isset($citiesMap[$cityId])) ? $citiesMap[$cityId] : null,
                    ],
                    'state' => [
                        'state_name' => ($stateId && isset($statesMap[$stateId])) ? $statesMap[$stateId] : null,
                    ],
                    'country' => [
                        'country_name' => ($countryId && isset($countriesMap[$countryId])) ? $countriesMap[$countryId] : null,
                    ],
                    'location_ownershiptype' => ($ownershipTypeId && isset($ownershipTypesMap[$ownershipTypeId]) && $ownershipTypesMap[$ownershipTypeId]) ? [[
                        'location_ownership_type_name' => $ownershipTypesMap[$ownershipTypeId]
                    ]] : [],
                ];
            });

            return response()->json([
                'success' => true,
                'data' => $formattedLocations,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Error in indexWithFilters for locations', [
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
                $location = OrganizationLocation::with('locationOwnershiptype', 'city','country','state')->where('organization_id', $org_id)->get();

                if ($location->isEmpty()) {
                    return response()->json([
                        'message' => 'Location not found.'
                    ], 404);
                }
                
                $mappedLocation = $location->map(function ($dep) {
                    return [
                        'location_name'=>$dep->location_name,
                        'location_ownership_type' => $dep->location_ownershiptype->location_ownership_type_name ?? '',
                        'addressline1' => $dep->addressline1 ?? '',
                        'addressline2' => $dep->addressline2 ?? '',
                        'postal_code' => $dep->postal_code ?? '',
                        'number_of_floors' => $dep->number_of_floors  ?? '',
                        'country' => $dep->country->country_name ?? '',
                        'state' => $dep->state->state_name ?? '',
                        'city' => $dep->city->city_name ?? '',
                        'area_sq_ft' => $dep->area_sq_ft  ?? '',
                    ];
                });
                return response()->json($mappedLocation);
            }

             $locations = OrganizationLocation::with('locationOwnershiptype','city','country','state')->where('organization_id', $org_id)->get();
            return response()->json([
                'message' => "All Organization Location",
                'locations' => $locations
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
            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_location_ownership_type_id' => 'nullable|integer|exists:organization_location_ownership_types,organization_location_ownership_type_id',
                'general_city_id' => 'nullable|integer|exists:general_cities,general_city_id',
                'general_state_id' => 'required|integer|exists:general_states,general_state_id',
                'addressline1' => 'nullable|string|max:255|different:addressline2',
                'addressline2' => 'nullable|string|max:255|different:addressline1',
                'postal_code' => 'nullable|string|max:20',
                'number_of_floors' => 'nullable|nullable|integer',
                'area_sq_ft' => 'nullable|nullable|numeric',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $city = GeneralCities::find($request->general_city_id);
            $data = $request->all();
            $data['location_latitude'] = $city->city_latitude;
            $data['location_longitude'] = $city->city_longitude;

            $location = OrganizationLocation::create($data);

            return response()->json([
                'message' => 'Added Successfully.',
                'location' => $location
            ], 201);
        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function show(Request $request, $org_id, $location_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_location_id' => $location_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_location_id' => 'required|integer|exists:organization_locations,organization_location_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $location = OrganizationLocation::find($location_id);
            $location->load(['locationOwnershiptype', 'city', 'country', 'state']);
            return response()->json([
                'message' => 'Organization Location Found ',
                'location' => $location
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $org_id, $location_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_location_id' => $location_id]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_location_id' => 'required|integer|exists:organization_locations,organization_location_id',
                'organization_location_ownership_type_id' => 'nullable|integer|exists:organization_location_ownership_types,organization_location_ownership_type_id',
                'location_latitude' => 'sometimes|nullable|numeric',
                'general_city_id' => 'sometimes|integer|exists:general_cities,general_city_id',
                'general_state_id' => 'sometimes|integer|exists:general_states,general_state_id',
                'location_longitude' => 'sometimes|nullable|numeric',
                'addressline1' => 'sometimes|nullable|string|max:255',
                'addressline2' => 'sometimes|nullable|string|max:255',
                'postal_code' => 'sometimes|nullable|string|max:20',
                'number_of_floors' => 'sometimes|nullable|integer',
                'area_sq_ft' => 'sometimes|nullable|numeric',
            ];
            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            if ($request->has('general_city_id')) {
                $city = GeneralCities::find($request->general_city_id);

                if ($city) {
                    $request->merge([
                        'location_latitude' => $city->city_latitude,
                        'location_longitude' => $city->city_longitude,
                    ]);
                }
            }

            $location = OrganizationLocation::find($location_id);
            $location->update($request->only([
                'location_name',
                'location_latitude',
                'location_longitude',
                'addressline1',
                'addressline2',
                'postal_code',
                'number_of_floors',
                'area_sq_ft',
                'general_city_id',
                'general_state_id',
                'organization_location_ownership_type_id'
            ]));
            return response()->json([
                'message' => 'Organization Location updated successfully.',
                'location' => $location
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy($org_id, $location_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);
            }

            $request = new Request();
            $request->merge([
                'organization_id' => $org_id,
                'organization_location_id' => $location_id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_location_id' => 'required|integer|exists:organization_locations,organization_location_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // First get all department location IDs linked to this location
            $deptLocationIds = OrganizationDepartmentLocation::where('organization_location_id', $location_id)
                ->pluck('organization_department_location_id');

            // Check if any employees exist with these department locations
            $employeeCount = Employees::whereIn('organization_location_department_id', $deptLocationIds)->count();

            if ($employeeCount > 0) {
                return response()->json([
                    'error' => 'Cannot delete location because employees are assigned to departments in this location.'
                ], 409); // Conflict status code
            }

            // No employees found, safe to delete department locations
            OrganizationDepartmentLocation::where('organization_location_id', $location_id)->delete();

            // Now delete the location
            $location = OrganizationLocation::find($location_id);
            if ($location) {
                $location->delete();
                return response()->json(['message' => 'Location Deleted Successfully'], 200);
            } else {
                return response()->json(['error' => 'Location not found.'], 404);
            }

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


}
