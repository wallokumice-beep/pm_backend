<?php

namespace App\Http\Controllers\SystemMetaDataControllers;
use App\Http\Controllers\Controller;
use App\Models\SystemMetaDataModels\SystemMetaData;
use App\Models\SystemMetaDataModels\SystemModule;
use App\Models\SystemMetaDataModels\SystemJoinPath;
use App\Models\SystemMetaDataModels\SystemFilterGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class SystemMetaDataController extends Controller
{
    /**
     * Get metadata for a specific module
     * GET /api/metadata/{module}
     *
     * @param  string  $module
     * @return \Illuminate\Http\JsonResponse
     */
    public function filtersMetadata($module)
    {
        try {
            $metadata = $this->getFilterableMetadata($module);
   
            if ($metadata->isEmpty()) {
                return $this->emptyMetadataResponse($module);
            }
   
            // Get module ID for filter groups (with mapping support)
            $moduleNameMapping = [
                'organization_payroll_cycles' => 'payroll_cycle',
                'organization_holiday_calendars' => 'organization_holiday_calendars',
                'intern_document_types' => 'intern_document_types',
                'organization_work_shifts' => 'organization_work_shifts',
                'organization_work_shift_days' => 'organization_work_shift_days',
                'organization_work_model_days' => 'organization_work_model_days',
                'employee_work_shift_assignments' => 'employee_work_shift_assignments',
                'organization_work_shift_rotation_patterns' => 'organization_work_shift_rotation_patterns',
                'employee_work_shift_rotation_assignments' => 'employee_work_shift_rotation_assignments',
            ];
            $actualModuleName = $moduleNameMapping[$module] ?? $module;
            
            $moduleRecord = SystemModule::where('module_name', $actualModuleName)
                ->orWhere('module_name', $module)
                ->orWhere('module_id', $module)
                ->first();
           
            // Get filter groups for this module
            $groups = [];
            if ($moduleRecord) {
                $groups = SystemFilterGroup::where('module_id', $moduleRecord->module_id)
                    ->active()
                    ->with(['childGroups' => function($query) {
                        $query->active()->orderBy('display_order');
                    }])
                    ->rootGroups()
                    ->orderBy('display_order')
                    ->get();
            }
   
            // Get popular filters (fields marked as popular)
            $popularFilters = $metadata->where('is_popular', true)
                ->map(fn($field) => $this->formatMetadataField($field))
                ->values();
   
            // Group metadata by filter groups
            $groupedFields = $this->groupMetadataByGroups($metadata, $groups);
   
            return response()->json([
                'message' => 'Metadata retrieved successfully',
                'module' => $module,
                'popular_filters' => $popularFilters,
                'groups' => $groupedFields,
                'fields' => $metadata->map(fn($field) => $this->formatMetadataField($field)) // Keep flat list for backward compatibility
            ], 200);
   
        } catch (\Exception $e) {
            return $this->handleMetadataException($e, $module);
        }
    }

    // helper function to get filterable metadata
    private function getFilterableMetadata(string $module)
    {
        // Map table names to module names for common cases (same mapping as getModuleMetadata)
        $moduleNameMapping = [
            'organization_payroll_cycles' => 'payroll_cycle',
            'organization_holiday_calendars' => 'organization_holiday_calendars',
            'intern_document_types' => 'intern_document_types',
            'organization_work_shifts' => 'organization_work_shifts',
            'organization_work_shift_days' => 'organization_work_shift_days',
            'organization_work_model_days' => 'organization_work_model_days',
            'employee_work_shift_assignments' => 'employee_work_shift_assignments',
            'organization_work_shift_rotation_patterns' => 'organization_work_shift_rotation_patterns',
            'employee_work_shift_rotation_assignments' => 'employee_work_shift_rotation_assignments',
        ];
        
        // If module name matches a table name, try to map it to the actual module name
        $actualModuleName = $moduleNameMapping[$module] ?? $module;
        
        return SystemMetaData::where('is_filterable', true)
            ->where(function($q) use ($module, $actualModuleName) {
                // Try the mapped module name first
                if ($actualModuleName !== $module) {
                    $q->where('module_name', $actualModuleName);
                }
                
                $q->orWhere('module_name', $module)
                    ->orWhere('module_name', $module . 's')
                    ->orWhere('module_name', rtrim($module, 's'))
                    ->orWhere('module_name', $actualModuleName)
                    ->orWhere('module_name', $actualModuleName . 's')
                    ->orWhere('module_name', rtrim($actualModuleName, 's'))
                    // Also check by table_name as fallback
                    ->orWhere('table_name', $module);
                
                if (is_numeric($module)) {
                    $q->orWhere('module_id', $module);
                }
            })
            ->orderBy('metadata_id')
            ->get();
    }
   
    // remove logs
    // pin doesnt work
    // working of is active understand


    // helper function to format metadata field
    private function formatMetadataField($field): array
    {
        $fieldTypeName = $field->field_type_name ?? $field->field_type;
   
        return array_filter([
            'field_key' => $field->field_key,
            'label' => $field->label,
            'field_type' => $fieldTypeName,
            'table_name' => $field->table_name,
            'column_name' => $field->column_name,
            'allowed_operators' => $this->resolveAllowedOperators($field),
            'default_operator' => $field->default_operator ?? $field->fieldType?->default_operator,
            'ui_type' => $this->getUiType($field), // Pass full field object for dynamic lookup
            'is_filterable' => $field->is_filterable,
            'filter_order' => $field->filter_order,
            'fk_table' => $field->fk_table,
            'fk_key_column' => $field->fk_key_column,
            'fk_label_column' => $field->fk_label_column,
            'join_alias' => $field->join_alias,
            'ui_options_api' => $fieldTypeName === 'foreign_key'
                ? $this->getLookupApiUrl($field) // Pass full field object for dynamic lookup
                : null,
            'enum_options' => $fieldTypeName === 'enum'
                ? $this->getEnumOptions($field->field_key, $field->column_name)
                : null,
        ], fn($value) => $value !== null); // Remove null values
    }
   
    // helper function to resolve allowed operators
    private function resolveAllowedOperators($field): array
    {
        return $field->allowed_operators
            ?? $field->fieldType?->default_allowed_operators
            ?? [];
    }
   
    // helper function to return empty metadata response
    private function emptyMetadataResponse(string $module)
    {
        return response()->json([
            'message' => 'No metadata found for module: ' . $module,
            'fields' => []
        ], 404);
    }
   
    // helper function to handle metadata exception
    private function handleMetadataException(\Exception $e, string $module)
    {
        Log::error('Error fetching metadata', [
            'module' => $module,
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
   
        return response()->json([
            'error' => 'Failed to fetch metadata',
            'details' => $e->getMessage()
        ], 500);
    }

    /**
     * Group metadata by filter groups
     */
    private function groupMetadataByGroups($metadata, $groups)
    {
        $result = [];
       
        foreach ($groups as $group) {
            $groupFields = $metadata->where('filter_group_id', $group->filter_group_id)
                ->map(fn($field) => $this->formatMetadataField($field))
                ->values();
           
            $childGroups = [];
            foreach ($group->childGroups as $childGroup) {
                $childFields = $metadata->where('filter_group_id', $childGroup->filter_group_id)
                    ->map(fn($field) => $this->formatMetadataField($field))
                    ->values();
               
                $childGroups[] = [
                    'filter_group_id' => $childGroup->filter_group_id,
                    'group_name' => $childGroup->group_name,
                    'group_label' => $childGroup->group_label,
                    'icon' => $childGroup->icon,
                    'display_order' => $childGroup->display_order,
                    'is_collapsible' => $childGroup->is_collapsible,
                    'is_expanded_by_default' => $childGroup->is_expanded_by_default,
                    'fields' => $childFields,
                ];
            }
           
            $result[] = [
                'filter_group_id' => $group->filter_group_id,
                'group_name' => $group->group_name,
                'group_label' => $group->group_label,
                'icon' => $group->icon,
                'display_order' => $group->display_order,
                'is_collapsible' => $group->is_collapsible,
                'is_expanded_by_default' => $group->is_expanded_by_default,
                'fields' => $groupFields,
                'child_groups' => $childGroups,
            ];
        }
       
        // Add ungrouped fields (fields without a group)
        $ungroupedFields = $metadata->whereNull('filter_group_id')
            ->map(fn($field) => $this->formatMetadataField($field))
            ->values();
       
        if ($ungroupedFields->isNotEmpty()) {
            $result[] = [
                'filter_group_id' => null,
                'group_name' => 'ungrouped',
                'group_label' => 'All Filters',
                'icon' => null,
                'display_order' => 9999,
                'is_collapsible' => true,
                'is_expanded_by_default' => false,
                'fields' => $ungroupedFields,
                'child_groups' => [],
            ];
        }
       
        return $result;
    }

    /**
     * Get filtered data based on metadata-driven filters
     * POST /api/metadata/{module}/filter
     * or POST /api/datagrid/get-by-context (if you want to use existing route)
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string|null  $module
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFilteredData(Request $request, $module = null)
    {
        try {
            // Validate request
            $validated = $this->validateFilterRequest($request);
            if ($validated instanceof \Illuminate\Http\JsonResponse) {
                return $validated; // Return validation error
            }
   
            // Get module name
            $moduleName = $request->input('module_id') ?? $module;
            if (!$moduleName) {
                return $this->errorResponse('Module name is required', 422);
            }
   
            // Get metadata
            $metadata = $this->getModuleMetadata($moduleName);
            
            // Log all available metadata fields for debugging
            Log::info('Module metadata loaded', [
                'module_name' => $moduleName,
                'metadata_count' => $metadata->count(),
                'available_field_keys' => $metadata->keys()->toArray(),
                'metadata_details' => $metadata->map(function($meta) {
                    return [
                        'field_key' => $meta->field_key ?? null,
                        'label' => $meta->label ?? null,
                        'table_name' => $meta->table_name ?? null,
                        'column_name' => $meta->column_name ?? null,
                        'field_type' => $meta->field_type ?? null,
                        'fk_table' => $meta->fk_table ?? null,
                        'fk_label_column' => $meta->fk_label_column ?? null,
                        'join_path_id' => $meta->join_path_id ?? null,
                        'is_filterable' => $meta->is_filterable ?? false,
                    ];
                })->values()->toArray()
            ]);
            
            // Get base table from system_modules, not from first metadata record
            // Handle employee_employment_records variations
            $moduleRecord = null;
            if ($moduleName === 'employee_record' || $moduleName === 'employee_records') {
                $moduleRecord = SystemModule::where('module_name', 'employee_employment_records')->first();
            }
            
            if (!$moduleRecord) {
                $moduleRecord = SystemModule::where('module_name', $moduleName)
                    ->orWhere('module_name', $moduleName . 's')
                    ->orWhere('module_name', rtrim($moduleName, 's'))
                    ->orWhere(function($q) use ($moduleName) {
                        if ($moduleName === 'employee_employment_records' || $moduleName === 'employee_employment_record') {
                            $q->orWhere('module_name', 'employee_record')
                              ->orWhere('module_name', 'employee_records');
                        }
                    })
                    ->first();
            }
            
            $baseTable = $moduleRecord->base_table_name ?? ($metadata->isNotEmpty() ? $metadata->first()->table_name : $moduleName);
            
            // If metadata is empty, create fallback metadata from table structure
            if ($metadata->isEmpty()) {
                Log::warning('No metadata found, creating fallback metadata', [
                    'module_name' => $moduleName,
                    'base_table' => $baseTable
                ]);
                
                // Check if table exists
                if (!$this->tableExists($baseTable)) {
                    return $this->errorResponse('No metadata found for module: ' . $moduleName . ' and table does not exist: ' . $baseTable, 404);
                }
                
                // Create fallback metadata from table columns
                $metadata = $this->createFallbackMetadata($baseTable, $moduleName);
                
                if ($metadata->isEmpty()) {
                    return $this->errorResponse('No metadata found for module: ' . $moduleName, 404);
                }
            }
            
            // Log module and base table info
            Log::info('Module configuration', [
                'module_name' => $moduleName,
                'module_record_found' => $moduleRecord ? true : false,
                'module_id' => $moduleRecord->module_id ?? null,
                'base_table_name' => $moduleRecord->base_table_name ?? null,
                'resolved_base_table' => $baseTable,
                'first_metadata_table' => $metadata->first()->table_name ?? null
            ]);
            
            $query = DB::table($baseTable);
   
            // Apply organization filter
            $orgFilterResult = $this->applyOrganizationFilter($query, $request, $baseTable);
            if ($orgFilterResult instanceof \Illuminate\Http\JsonResponse) {
                return $orgFilterResult; // Return error if org filter failed
            }
   
            // Validate filters
            $filters = $request->input('filters', []);
            $filterValidation = $this->validateFilters($filters, $metadata);
            if ($filterValidation instanceof \Illuminate\Http\JsonResponse) {
                return $filterValidation;
            }
   
            // Build and apply joins
            $sortField = $request->input('sort.field');
            $joins = $this->buildJoinClauses($filters, $metadata, $sortField, $baseTable);
            
            // For organization_work_shift_days, ensure join to organization_work_shifts for work_shift_name
            if ($baseTable === 'organization_work_shift_days') {
                $workshiftJoinExists = $this->getTableAlias('organization_work_shifts', $joins);
                
                if (!$workshiftJoinExists) {
                    // Generate a unique alias
                    $alias = 'ws';
                    $seenAliases = array_column($joins, 'alias');
                    $counter = 1;
                    while (in_array($alias, $seenAliases)) {
                        $alias = 'ws' . $counter;
                        $counter++;
                    }
                    
                    // Add join to organization_work_shifts to get work_shift_name
                    $joins[] = [
                        'table' => 'organization_work_shifts',
                        'alias' => $alias,
                        'base_column' => "{$baseTable}.organization_work_shift_id",
                        'fk_column' => "{$alias}.organization_work_shift_id",
                        'type' => 'left'
                    ];
                    Log::info('Added work shift join for work shift days', [
                        'base_table' => $baseTable,
                        'join_table' => 'organization_work_shifts',
                        'alias' => $alias
                    ]);
                }
            }
            
            // For employee_work_shift_assignments, ensure join to organization_work_shifts for work_shift_name filtering
            if ($baseTable === 'employee_work_shift_assignments') {
                // Check if any filter is for work_shift/workshift
                $hasWorkShiftFilter = false;
                foreach ($filters as $filter) {
                    $filterField = $filter['field'] ?? '';
                    if (stripos($filterField, 'work_shift') !== false || stripos($filterField, 'workshift') !== false) {
                        $hasWorkShiftFilter = true;
                        break;
                    }
                }
                
                if ($hasWorkShiftFilter) {
                    $workshiftJoinExists = $this->getTableAlias('organization_work_shifts', $joins);
                    
                    if (!$workshiftJoinExists) {
                        // Generate a unique alias
                        $alias = 'ws';
                        $seenAliases = array_column($joins, 'alias');
                        $counter = 1;
                        while (in_array($alias, $seenAliases)) {
                            $alias = 'ws' . $counter;
                            $counter++;
                        }
                        
                        // Add join to organization_work_shifts to enable filtering by work_shift_name
                        $joins[] = [
                            'table' => 'organization_work_shifts',
                            'alias' => $alias,
                            'base_column' => "{$baseTable}.organization_work_shift_id",
                            'fk_column' => "{$alias}.organization_work_shift_id",
                            'type' => 'left'
                        ];
                        Log::info('Added work shift join for employee work shift assignments (filter detected)', [
                            'base_table' => $baseTable,
                            'join_table' => 'organization_work_shifts',
                            'alias' => $alias,
                            'filters' => $filters
                        ]);
                    }
                }
            }
            
            // For organization_work_model_days, ensure join to organization_work_models for work_model_name
            if ($baseTable === 'organization_work_model_days') {
                $workmodelJoinExists = $this->getTableAlias('organization_work_models', $joins);
                
                if (!$workmodelJoinExists) {
                    // Generate a unique alias
                    $alias = 'wm';
                    $seenAliases = array_column($joins, 'alias');
                    $counter = 1;
                    while (in_array($alias, $seenAliases)) {
                        $alias = 'wm' . $counter;
                        $counter++;
                    }
                    
                    // Add join to organization_work_models to get work_model_name
                    $joins[] = [
                        'table' => 'organization_work_models',
                        'alias' => $alias,
                        'base_column' => "{$baseTable}.organization_work_model_id",
                        'fk_column' => "{$alias}.organization_work_model_id",
                        'type' => 'left'
                    ];
                    Log::info('Added work model join for work model days', [
                        'base_table' => $baseTable,
                        'join_table' => 'organization_work_models',
                        'alias' => $alias
                    ]);
                }
            }
            
            Log::info('Joins built for filters', [
                'filter_fields' => array_column($filters, 'field'),
                'joins_count' => count($joins),
                'joins' => array_map(fn($j) => [
                    'table' => $j['table'] ?? null,
                    'alias' => $j['alias'] ?? null,
                    'base_column' => $j['base_column'] ?? null,
                    'fk_column' => $j['fk_column'] ?? null
                ], $joins)
            ]);
            
            $this->applyJoins($query, $joins);
           
            // Build SELECT statements to include joined table label columns
            $this->buildSelectFields($query, $baseTable, $joins, $metadata, $filters, $sortField);
           
            // For employees module, only show records that have employee_id (actual employees)
            // This ensures we don't show organization_persons that aren't employees
            if (strtolower($moduleName) === 'employees' || strtolower($moduleName) === 'employee') {
                $employeesAlias = $this->getTableAlias('employees', $joins);
                if ($employeesAlias) {
                    $query->whereNotNull("{$employeesAlias}.employee_id");
                }
            }
           
            // Apply filters
            $this->applyWhereClauses($query, $filters, $metadata, $joins, $baseTable);
           
            // Apply sorting
            $this->applySorting($query, $request, $metadata, $joins, $baseTable);
           
            // Debug: Log the generated SQL query
            Log::info('Generated SQL Query (FINAL)', [
                'sql' => $query->toSql(),
                'bindings' => $query->getBindings(),
                'filters_applied' => count($filters),
                'filters' => $filters,
                'module' => $moduleName,
                'base_table' => $baseTable,
                'has_where_clause' => strpos($query->toSql(), 'WHERE') !== false || strpos($query->toSql(), 'where') !== false,
                'sql_length' => strlen($query->toSql())
            ]);
           
            // For organization_work_shift_days and organization_work_model_days, return all records without pagination
            // The controller will handle pagination after grouping
            if ($baseTable === 'organization_work_shift_days' || $baseTable === 'organization_work_model_days') {
                $allResults = $query->get();
                
                // Get organization_id from request to filter results (safety check)
                $organizationId = $request->input('organization_id');
                $organizationId = $organizationId ? (int) $organizationId : null;
                
                Log::info('Work shift days query results', [
                    'total_results_before_dedup' => count($allResults),
                    'organization_id' => $organizationId,
                    'sql' => $query->toSql(),
                    'bindings' => $query->getBindings()
                ]);
                
                // Deduplicate by primary key (organization_work_shift_day_id or organization_work_model_day_id)
                $primaryKeyField = $baseTable === 'organization_work_model_days' 
                    ? 'organization_work_model_day_id' 
                    : 'organization_work_shift_day_id';
                
                $uniqueResults = [];
                $seenIds = [];
                $skippedDuplicates = 0;
                $skippedOrgMismatch = 0;
                $skippedNoId = 0;
                
                foreach ($allResults as $result) {
                    $resultArray = is_array($result) ? $result : (array) $result;
                    $dayId = $resultArray[$primaryKeyField] ?? null;
                    $resultOrgId = $resultArray['organization_id'] ?? null;
                    
                    // Skip if already seen
                    if ($dayId && in_array($dayId, $seenIds)) {
                        $skippedDuplicates++;
                        continue;
                    }
                    
                    // Safety check: If organization_id is specified, ensure it matches
                    if ($organizationId && $resultOrgId && (int) $resultOrgId !== $organizationId) {
                        $skippedOrgMismatch++;
                        Log::warning('Day record has incorrect organization_id, filtering out', [
                            'day_id' => $dayId,
                            'base_table' => $baseTable,
                            'expected_organization_id' => $organizationId,
                            'actual_organization_id' => $resultOrgId
                        ]);
                        continue;
                    }
                    
                    if ($dayId) {
                        $uniqueResults[] = $result;
                        $seenIds[] = $dayId;
                    } else {
                        $skippedNoId++;
                        Log::warning('Day record missing primary key', [
                            'base_table' => $baseTable,
                            'primary_key_field' => $primaryKeyField,
                            'result' => $resultArray
                        ]);
                    }
                }
                
                Log::info('Day records deduplication summary', [
                    'base_table' => $baseTable,
                    'total_results_after_dedup' => count($uniqueResults),
                    'skipped_duplicates' => $skippedDuplicates,
                    'skipped_org_mismatch' => $skippedOrgMismatch,
                    'skipped_no_id' => $skippedNoId
                ]);
                
                // Return all results - controller will paginate after grouping
                return response()->json([
                    'success' => true,
                    'message' => 'Data retrieved successfully',
                    'data' => $uniqueResults,
                    'pagination' => [
                        'page' => 1,
                        'limit' => count($uniqueResults),
                        'total' => count($uniqueResults),
                        'totalPages' => 1,
                        'hasPrev' => false,
                        'hasNext' => false,
                        'prev_page' => null,
                        'next_page' => null
                    ]
                ], 200);
            }
            
            // Paginate and return results (for other modules)
            return $this->paginateResults($query, $request);
   
        } catch (\Exception $e) {
            return $this->handleException($e, $request);
        }
    }
   
   
    // helper function to validate filter request
    private function validateFilterRequest(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'module_id' => 'nullable|string',
            'organization_id' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:100',
            'filters' => 'nullable|array|max:20',
            'filters.*.field' => 'required_with:filters|string',
            'filters.*.operator' => 'required_with:filters|string',
            'filters.*.value' => 'nullable', // Made nullable - we'll validate conditionally based on operator
            'sort' => 'nullable|array',
            'sort.field' => 'nullable|string',
            'sort.direction' => 'nullable|in:asc,desc',
        ]);
   
        // Custom validation: Check if value is required based on operator
        $noValueOperators = [
            'is_null', 'is_not_null', 'is_blank', 'is_not_blank',
            'is_empty', 'is_not_empty',
            'today', 'yesterday', 'tomorrow',
            'this_week', 'last_week', 'next_week',
            'this_month', 'last_month', 'next_month',
            'this_quarter', 'last_quarter', 'next_quarter',
            'this_year', 'last_year',
            'this_month_joining', 'this_month_anniversary'
        ];
        $filters = $request->input('filters', []);
       
        foreach ($filters as $index => $filter) {
            $operator = strtolower($filter['operator'] ?? '');
            $value = $filter['value'] ?? null;
           
            // If operator requires a value but value is missing, add error
            if (!in_array($operator, $noValueOperators)) {
                if ($value === null || $value === '') {
                    $validator->errors()->add(
                        "filters.{$index}.value",
                        "The filters.{$index}.value field is required for operator: {$operator}"
                    );
                }
            }
        }
   
        if ($validator->fails()) {
            return response()->json([
                'error' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }
   
        return true;
    }
   
    // helper function to get module metadata
    private function getModuleMetadata(string $moduleName)
    {
        // Map table names to module names for common cases
        $moduleNameMapping = [
            'organization_payroll_cycles' => 'payroll_cycle',
            'organization_holiday_calendars' => 'organization_holiday_calendars',
            'intern_document_types' => 'intern_document_types',
            'organization_work_shifts' => 'organization_work_shifts',
            'organization_work_shift_days' => 'organization_work_shift_days',
            'organization_work_model_days' => 'organization_work_model_days',
            'employee_work_shift_assignments' => 'employee_work_shift_assignments',
            'organization_work_shift_rotation_patterns' => 'organization_work_shift_rotation_patterns',
            'employee_work_shift_rotation_assignments' => 'employee_work_shift_rotation_assignments',
        ];
        
        // If module name matches a table name, try to map it to the actual module name
        $actualModuleName = $moduleNameMapping[$moduleName] ?? $moduleName;
        
        $query = SystemMetaData::query()
            ->where(function ($q) use ($moduleName, $actualModuleName) {
                // Handle employee_employment_records variations - prioritize the actual module name
                if ($moduleName === 'employee_record' || $moduleName === 'employee_records') {
                    $q->where('module_name', 'employee_employment_records');
                }
                
                // Try the mapped module name first
                if ($actualModuleName !== $moduleName) {
                    $q->where('module_name', $actualModuleName);
                }
                
                $q->orWhere('module_name', $moduleName)
                    ->orWhere('module_name', $moduleName . 's')
                    ->orWhere('module_name', rtrim($moduleName, 's'))
                    ->orWhere('module_name', $actualModuleName)
                    ->orWhere('module_name', $actualModuleName . 's')
                    ->orWhere('module_name', rtrim($actualModuleName, 's'));
                
                // Also check reverse mapping
                if ($moduleName === 'employee_employment_records' || $moduleName === 'employee_employment_record') {
                    $q->orWhere('module_name', 'employee_record')
                      ->orWhere('module_name', 'employee_records');
                }
                
                // Also check by table_name if module_name doesn't match
                $q->orWhere('table_name', $moduleName);
            });
   
        // Handle numeric module IDs or lookup by module name
        if (is_numeric($moduleName)) {
            $query->orWhere('module_id', $moduleName);
        } else {
            // Try to find module record, prioritizing employee_employment_records and mapped names
            $moduleRecord = null;
            if ($moduleName === 'employee_record' || $moduleName === 'employee_records') {
                $moduleRecord = SystemModule::where('module_name', 'employee_employment_records')->first();
            }
            
            // Try mapped module name first
            if (!$moduleRecord && $actualModuleName !== $moduleName) {
                $moduleRecord = SystemModule::where('module_name', $actualModuleName)->first();
            }
            
            if (!$moduleRecord) {
                $moduleRecord = SystemModule::where('module_name', $moduleName)
                    ->orWhere('module_id', $moduleName)
                    ->orWhere('module_name', $actualModuleName)
                    ->orWhere(function($q) use ($moduleName) {
                        if ($moduleName === 'employee_employment_records' || $moduleName === 'employee_employment_record') {
                            $q->orWhere('module_name', 'employee_record')
                              ->orWhere('module_name', 'employee_records');
                        }
                    })
                    ->first();
            }
   
            if ($moduleRecord) {
                $query->orWhere('module_id', $moduleRecord->module_id);
            }
        }
   
            $metadata = $query->get()->keyBy('field_key');
            
            // Log what metadata was found
            if ($metadata->isEmpty()) {
                Log::warning('No metadata found for module', [
                    'module_name' => $moduleName,
                    'query_sql' => $query->toSql(),
                    'query_bindings' => $query->getBindings()
                ]);
            } else {
                Log::info('Metadata retrieved from database', [
                    'module_name' => $moduleName,
                    'metadata_count' => $metadata->count(),
                    'field_keys' => $metadata->keys()->toArray(),
                    'sample_metadata' => $metadata->take(5)->map(function($meta) {
                        return [
                            'field_key' => $meta->field_key ?? null,
                            'table_name' => $meta->table_name ?? null,
                            'column_name' => $meta->column_name ?? null,
                            'field_type' => $meta->field_type ?? null,
                            'fk_table' => $meta->fk_table ?? null,
                            'fk_label_column' => $meta->fk_label_column ?? null,
                        ];
                    })->values()->toArray()
                ]);
            }
       
        return $metadata;
    }
   
    // helper function to apply organization filter - FULLY DYNAMIC
    private function applyOrganizationFilter($query, Request $request, string $baseTable)
    {
        $organizationId = $request->input('organization_id');
        if (!$organizationId) {
            return true;
        }
   
        $organizationId = (int) $organizationId;
   
        // Dynamically check if the column exists in the table
        if (!$this->columnExistsInTable($baseTable, 'organization_id')) {
            return response()->json([
                'error' => 'organization_id filtering is not supported for this module',
                'message' => "The table \"{$baseTable}\" does not have an organization_id column.",
            ], 400);
        }
   
        $query->where("{$baseTable}.organization_id", '=', $organizationId);
        return true;
    }
   
    // helper function to validate filters
    private function validateFilters(array $filters, $metadata)
    {
        $invalidFields = [];
        $invalidOperators = [];
        
        // Field key mappings (same as in applyWhereClauses)
        $fieldKeyMappings = [
            'employee_name' => 'employee',
            'increment_type' => 'employee_increment',
        ];
   
        foreach ($filters as $filter) {
            $fieldKey = $filter['field'] ?? null;
            $operator = $filter['operator'] ?? null;
   
            if (!$fieldKey) continue;
            
            // Handle field key variations/mappings
            $actualFieldKey = $fieldKey;
            if (isset($fieldKeyMappings[$fieldKey])) {
                $actualFieldKey = $fieldKeyMappings[$fieldKey];
            }
   
            // Check field exists
            if (!isset($metadata[$actualFieldKey])) {
                $invalidFields[] = $fieldKey;
                continue;
            }
   
            // Check operator is allowed
            if ($operator) {
                $meta = $metadata[$actualFieldKey];
                $allowedOperators = $meta->allowed_operators ?? [];
                // Always allow empty/blank operators even if not in allowed_operators
                $alwaysAllowedOperators = ['is_blank', 'is_not_blank', 'is_empty', 'is_not_empty'];
               
                if (!in_array($operator, $allowedOperators) && !in_array($operator, $alwaysAllowedOperators)) {
                    $invalidOperators[] = [
                        'field' => $fieldKey,
                        'mapped_field' => $actualFieldKey,
                        'operator' => $operator,
                        'allowed_operators' => $allowedOperators
                    ];
                }
            }
        }
   
        if (!empty($invalidFields)) {
            return response()->json([
                'error' => 'Invalid filter fields',
                'message' => 'The following filter fields do not exist: ' . implode(', ', $invalidFields),
                'invalid_fields' => $invalidFields,
            ], 400);
        }
   
        if (!empty($invalidOperators)) {
            return response()->json([
                'error' => 'Invalid filter operators',
                'message' => 'One or more filter operators are not allowed',
                'invalid_operators' => $invalidOperators
            ], 400);
        }
   
        return true;
    }
   
    // helper function to apply joins (ENHANCED with extra conditions support)
    private function applyJoins($query, array $joins): void
    {
        foreach ($joins as $join) {
            // Validate required join fields
            if (!isset($join['table']) || !isset($join['alias']) ||
                !isset($join['base_column']) || !isset($join['fk_column'])) {
                Log::warning('Invalid join definition, skipping', ['join' => $join]);
                continue;
            }
           
            $joinType = $join['type'] ?? 'left';
            $joinMethod = $joinType . 'Join';
           
            if (!empty($join['extra_conditions'])) {
                // Join with extra conditions
                $query->$joinMethod(
                    "{$join['table']} as {$join['alias']}",
                    function ($joinClause) use ($join) {
                        $joinClause->on($join['base_column'], '=', $join['fk_column']);
                       
                        // Add extra WHERE conditions to the join
                        foreach ($join['extra_conditions'] as $condition) {
                            // Validate condition has required fields
                            if (!isset($condition['column']) || !isset($condition['operator']) || !isset($condition['value'])) {
                                Log::warning('Invalid join condition, skipping', ['condition' => $condition]);
                                continue;
                            }
                           
                            $joinClause->where(
                                "{$join['alias']}.{$condition['column']}",
                                $condition['operator'],
                                $condition['value']
                            );
                        }
                    }
                );
            } else {
                // Simple join
                $query->$joinMethod(
                    "{$join['table']} as {$join['alias']}",
                    $join['base_column'],
                    '=',
                    $join['fk_column']
                );
            }
        }
    }
   
    // helper function to apply sorting
    private function applySorting($query, Request $request, $metadata, array $joins, $baseTable = null): void
    {
        if (!$request->has('sort')) {
            return;
        }
   
        $sortField = $request->input('sort.field');
        $sortDirection = $request->input('sort.direction', 'asc');
   
        if (!$sortField || !isset($metadata[$sortField])) {
            return;
        }
   
        $sortMeta = $metadata[$sortField];
   
        if ($sortMeta->field_type === 'foreign_key') {
            $labelAlias = $this->getLabelColumnAlias($sortMeta, $joins) ?? $sortMeta->join_alias;
            $query->orderBy("{$labelAlias}.{$sortMeta->fk_label_column}", $sortDirection);
        } else {
            // For non-FK fields, use table alias if table is joined, otherwise use table name
            // If table is the base table, use base table name directly
            if ($baseTable && $sortMeta->table_name === $baseTable) {
                $query->orderBy("{$baseTable}.{$sortMeta->column_name}", $sortDirection);
            } else {
                // Check if table is joined and has an alias
                $tableAlias = $this->getTableAlias($sortMeta->table_name, $joins);
                $tableName = $tableAlias ? $tableAlias : $sortMeta->table_name;
                $query->orderBy("{$tableName}.{$sortMeta->column_name}", $sortDirection);
            }
        }
    }
   
    // helper function to build SELECT statements for base table and joined table label columns
    private function buildSelectFields($query, string $baseTable, array $joins, $metadata, array $filters = [], $sortField = null)
    {
        // For organization_work_shift_days and organization_work_model_days, explicitly select all columns
        if ($baseTable === 'organization_work_shift_days') {
            // Explicitly select all base table columns to ensure they're not lost in joins
            $query->select([
                "{$baseTable}.organization_work_shift_day_id",
                "{$baseTable}.organization_id",
                "{$baseTable}.organization_entity_id",
                "{$baseTable}.organization_work_shift_id",
                "{$baseTable}.day_of_week",
                "{$baseTable}.is_working_day",
                "{$baseTable}.working_hours",
                "{$baseTable}.remarks",
                "{$baseTable}.created_at",
                "{$baseTable}.updated_at",
            ]);
            
            // Also select work_shift_name from joined table if available
            $workshiftAlias = $this->getTableAlias('organization_work_shifts', $joins);
            if ($workshiftAlias) {
                $query->addSelect("{$workshiftAlias}.work_shift_name as work_shift_name");
            }
        } elseif ($baseTable === 'organization_work_model_days') {
            // Explicitly select all base table columns to ensure they're not lost in joins
            $query->select([
                "{$baseTable}.organization_work_model_day_id",
                "{$baseTable}.organization_id",
                "{$baseTable}.organization_entity_id",
                "{$baseTable}.organization_work_model_id",
                "{$baseTable}.day_of_week",
                "{$baseTable}.is_working_day",
                "{$baseTable}.remarks",
                "{$baseTable}.created_at",
                "{$baseTable}.updated_at",
            ]);
            
            // Also select work_model_name from joined table if available
            $workmodelAlias = $this->getTableAlias('organization_work_models', $joins);
            if ($workmodelAlias) {
                $query->addSelect("{$workmodelAlias}.work_model_name as work_model_name");
            }
        } else {
            // Select all columns from base table (default behavior)
            $query->select("{$baseTable}.*");
        }
       
        // If base table is organization_persons and employees table is joined, select employee_id explicitly
        // This is needed because organization_persons doesn't have employee_id - it's in employees table
        if ($baseTable === 'organization_persons') {
            $employeesAlias = $this->getTableAlias('employees', $joins);
            if ($employeesAlias) {
                $query->addSelect("{$employeesAlias}.employee_id as employee_id");
            }
        }
       
        // Get all foreign_key fields that need their label columns selected
        $fieldsToSelect = [];
       
        // Get all non-FK fields from related tables that need to be selected
        $relatedTableFields = [];
       
        // Add fields from filters
        foreach ($filters as $filter) {
            $fieldKey = $filter['field'] ?? null;
            if ($fieldKey && isset($metadata[$fieldKey])) {
                $meta = $metadata[$fieldKey];
                if ($meta->field_type === 'foreign_key' && $meta->fk_label_column) {
                    $fieldsToSelect[$fieldKey] = $meta;
                }
            }
        }
       
        // Add sort field if it's a foreign_key
        if ($sortField && isset($metadata[$sortField])) {
            $sortMeta = $metadata[$sortField];
            if ($sortMeta->field_type === 'foreign_key' && $sortMeta->fk_label_column) {
                $fieldsToSelect[$sortField] = $sortMeta;
            }
        }
       
        // DYNAMIC: Always include fields marked as display fields in metadata
        // This is now controlled by the is_display_field column instead of hardcoding
        foreach ($metadata as $fieldKey => $meta) {
            if (($meta->is_display_field ?? false) && !isset($fieldsToSelect[$fieldKey])) {
                if ($meta->field_type === 'foreign_key' && $meta->fk_label_column) {
                    $fieldsToSelect[$fieldKey] = $meta;
                }
                // Handle non-FK fields from related tables (e.g., text fields from employee_contacts)
                elseif ($meta->table_name !== $baseTable) {
                    $relatedTableFields[$fieldKey] = $meta;
                }
            }
        }
       
        // Select label columns from joined tables (for FK fields)
        foreach ($fieldsToSelect as $fieldKey => $meta) {
            // Get the correct alias for the label column (handles chain joins)
            $labelAlias = $this->getLabelColumnAlias($meta, $joins);
           
            // Only select if we have a valid alias AND the join table exists in joins array
            // This prevents trying to select from tables that haven't been joined yet
            $joinTableExists = false;
            if ($labelAlias) {
                foreach ($joins as $join) {
                    if (isset($join['alias']) && $join['alias'] === $labelAlias &&
                        isset($join['table']) && $join['table'] === $meta->fk_table) {
                        $joinTableExists = true;
                        break;
                    }
                }
            }
           
            if ($labelAlias && $meta->fk_label_column && $joinTableExists) {
                // Create an alias for the selected column to make it easier to access
                // Format: {field_key}_name (e.g., department_name, designation_name)
                $columnAlias = $meta->fk_label_column;
                // If the field_key is different from the label column name, use field_key
                // e.g., field_key='department' but label_column='department_name'
                if (strpos($columnAlias, $fieldKey) === false) {
                    $columnAlias = $fieldKey . '_name';
                }
               
                // Select the label column with alias
                $query->addSelect("{$labelAlias}.{$meta->fk_label_column} as {$columnAlias}");
            }
        }
       
        // Select columns from related tables (for non-FK fields like text from employee_contacts)
        foreach ($relatedTableFields as $fieldKey => $meta) {
            // Find the alias for this table from the joins
            $tableAlias = $this->getTableAlias($meta->table_name, $joins);
           
            if ($tableAlias) {
                // Select the column with its field_key as alias
                $query->addSelect("{$tableAlias}.{$meta->column_name} as {$fieldKey}");
            }
        }
       
        return $query;
    }
   
    // helper function to get table alias from joins
    private function getTableAlias(string $tableName, array $joins): ?string
    {
        foreach ($joins as $join) {
            if (isset($join['table']) && $join['table'] === $tableName && isset($join['alias'])) {
                return $join['alias'];
            }
        }
        return null;
    }
   
    // helper function to paginate results
    private function paginateResults($query, Request $request)
    {
        // Get all results first to deduplicate, then paginate
        $allResults = $query->get();
       
        // Get organization_id from request to filter results (safety check)
        $organizationId = $request->input('organization_id');
        $organizationId = $organizationId ? (int) $organizationId : null;
       
        // Dynamically determine the primary key field from the first result
        // Check for common primary key patterns
        $primaryKey = null;
        if (!empty($allResults) && count($allResults) > 0) {
            $firstResultItem = $allResults->first();
            if (!$firstResultItem) {
                // If collection is empty, return empty paginated result
                return response()->json([
                    'success' => true,
                    'message' => 'Data retrieved successfully',
                    'data' => [],
                    'pagination' => [
                        'page' => $request->input('page', 1),
                        'limit' => $request->input('limit', 10),
                        'total' => 0,
                        'totalPages' => 0,
                        'hasPrev' => false,
                        'hasNext' => false,
                        'prev_page' => null,
                        'next_page' => null
                    ]
                ], 200);
            }
            $firstResult = is_array($firstResultItem) ? $firstResultItem : (array) $firstResultItem;
            
            // Common primary key patterns (order matters - more specific first)
            $possibleKeys = [
                'organization_work_shift_day_id', // For work shift days (must be before organization_work_shift_id)
                'organization_work_shift_rotation_day_id', // For work shift rotation days
                'employee_work_shift_rotation_assignment_id', // For employee work shift rotation assignments
                'organization_work_shift_rotation_pattern_id', // For work shift rotation patterns
                'employee_work_shift_assignment_id', // For employee work shift assignments
                'organization_person_id',      // For employees/persons tables
                'employee_employment_record_id', // For employee records
                'organization_work_shift_id',   // For work shifts (but not for work shift days)
                'organization_department_id',   // For departments
                'organization_designation_id',  // For designations
            ];
            
            // Find the first matching key in the result
            foreach ($possibleKeys as $key) {
                if (isset($firstResult[$key])) {
                    $primaryKey = $key;
                    break;
                }
            }
            
            // If no standard key found, try to infer from table structure
            if (!$primaryKey) {
                // Get base table from query
                $sql = $query->toSql();
                preg_match('/FROM\s+`?(\w+)`?/i', $sql, $matches);
                $baseTable = $matches[1] ?? null;
                
                if ($baseTable) {
                    // Special handling for work shift days table
                    if ($baseTable === 'organization_work_shift_days') {
                        $inferredKey = 'organization_work_shift_day_id';
                        if (isset($firstResult[$inferredKey])) {
                            $primaryKey = $inferredKey;
                        }
                    } else {
                        // Try common pattern: {table_name}_id
                        $inferredKey = rtrim($baseTable, 's') . '_id';
                        if (isset($firstResult[$inferredKey])) {
                            $primaryKey = $inferredKey;
                        } else {
                            // Try plural version
                            $inferredKey = $baseTable . '_id';
                            if (isset($firstResult[$inferredKey])) {
                                $primaryKey = $inferredKey;
                            }
                        }
                    }
                }
            }
        }
        
        // Fallback: Try to infer from base table name if nothing found
        if (!$primaryKey) {
            // Get base table from query
            $sql = $query->toSql();
            preg_match('/FROM\s+`?(\w+)`?/i', $sql, $matches);
            $baseTable = $matches[1] ?? null;
            
            if ($baseTable && $allResults->isNotEmpty()) {
                // Try common pattern: {table_name}_id
                $inferredKey = $baseTable . '_id';
                $firstResultItem = $allResults->first();
                $firstResult = is_array($firstResultItem) ? $firstResultItem : (array) $firstResultItem;
                if (isset($firstResult[$inferredKey])) {
                    $primaryKey = $inferredKey;
                }
            }
            
            // Final fallback
            if (!$primaryKey) {
                $primaryKey = 'organization_person_id'; // Default fallback
            }
        }
        
        // Deduplicate by primary key to handle one-to-many joins
        // Also ensure organization_id matches (safety check in case of data integrity issues)
        $uniqueResults = [];
        $seenIds = [];
        foreach ($allResults as $result) {
            $resultArray = is_array($result) ? $result : (array) $result;
            $primaryKeyValue = $resultArray[$primaryKey] ?? null;
            $resultOrgId = $resultArray['organization_id'] ?? null;
            
            // Skip if already seen
            if ($primaryKeyValue && in_array($primaryKeyValue, $seenIds)) {
                continue;
            }
            
            // Safety check: If organization_id is specified, ensure it matches
            if ($organizationId && $resultOrgId && (int) $resultOrgId !== $organizationId) {
                Log::warning('Result has incorrect organization_id, filtering out', [
                    'primary_key' => $primaryKey,
                    'primary_key_value' => $primaryKeyValue,
                    'expected_organization_id' => $organizationId,
                    'actual_organization_id' => $resultOrgId
                ]);
                continue;
            }
            
            // If primary key exists, add to results; otherwise add anyway (for tables without clear primary key)
            if ($primaryKeyValue) {
                $uniqueResults[] = $result;
                $seenIds[] = $primaryKeyValue;
            } elseif (!$primaryKeyValue && empty($seenIds)) {
                // For tables without the expected primary key, add all results (no deduplication)
                $uniqueResults[] = $result;
            }
        }
       
        $total = count($uniqueResults);
        $page = (int) $request->input('page', 1);
        $limit = (int) $request->input('limit', 25);
        $offset = ($page - 1) * $limit;
   
        // Paginate the deduplicated results
        $results = array_slice($uniqueResults, $offset, $limit);
       
        $totalPages = (int) ceil($total / $limit);
   
        return response()->json([
            'success' => true,
            'message' => 'Data retrieved successfully',
            'data' => $results,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'totalPages' => $totalPages,
                'hasPrev' => $page > 1,
                'hasNext' => $page < $totalPages,
                'prev_page' => $page > 1 ? $page - 1 : null,
                'next_page' => $page < $totalPages ? $page + 1 : null
            ]
        ], 200);
    }
   
    // helper function to return error response
    private function errorResponse(string $message, int $code = 400)
    {
        return response()->json(['error' => $message], $code);
    }
   
    // helper function to handle exception
    private function handleException(\Exception $e, Request $request)
    {
        Log::error('Error filtering data', [
            'request' => $request->all(),
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ]);
   
        $response = [
            'success' => false,
            'message' => 'Failed to filter data',
            'error' => $e->getMessage(),
            'data' => [],
        ];
       
        // Add debug info if in debug mode
        if (config('app.debug')) {
            $response['debug'] = [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => explode("\n", $e->getTraceAsString())
            ];
        }
       
        return response()->json($response, 500);
    }

    // helper function to build join clauses from filters
    private function buildJoinClauses(array $filters, $metadata, $sortField = null, $baseTable = null)
    {
        $joins = [];
        $seenAliases = [];
        $processedFields = [];
   
        // Get unique filter fields
        $fields = array_filter(array_unique(array_column($filters, 'field')));
   
        // Add sort field if it's a FK and not already included
        if ($sortField
            && !in_array($sortField, $fields)
            && ($metadata[$sortField]->field_type ?? null) === 'foreign_key'
        ) {
            $fields[] = $sortField;
        }
       
        // DYNAMIC: Always include fields marked as display fields in metadata
        foreach ($metadata as $fieldKey => $meta) {
            if (($meta->is_display_field ?? false) && !in_array($fieldKey, $fields)) {
                $fields[] = $fieldKey;
            }
        }
   
        // Add joins for all fields
        foreach ($fields as $fieldKey) {
            $this->addJoinForField($fieldKey, $metadata, $joins, $seenAliases, $processedFields, $baseTable);
        }
   
        return $joins;
    }

    // helper function to add join for a specific field - FULLY DYNAMIC using join paths only
    private function addJoinForField($fieldKey, $metadata, &$joins, &$seenAliases, &$processedFields, $baseTable)
    {
        // Skip if already processed
        if (in_array($fieldKey, $processedFields)) {
            return;
        }
   
        // Validate metadata
        $meta = $metadata[$fieldKey] ?? null;
        if (!$meta instanceof SystemMetaData) {
            return;
        }
       
        $processedFields[] = $fieldKey;
       
        // ALL fields that need joins MUST have a join_path_id or use simple FK join
        // No more inference - everything is database-driven
       
        // If join_path_id is set, use it to get to the table containing the FK column
        // But for FK fields, we ALSO need to join to the FK lookup table
        if ($meta->join_path_id) {
            // Use the defined join path to get to the table containing the FK column
            $joinPath = $this->getJoinPath($meta->join_path_id);
           
            if ($joinPath) {
                $this->addJoinSteps($joinPath->join_steps, $joins, $seenAliases, $baseTable, $meta);
                // Don't return here - continue to check if FK join is needed
            } else {
                Log::warning('Join path not found', [
                    'field_key' => $fieldKey,
                    'join_path_id' => $meta->join_path_id
                ]);
            }
        }
       
        // For FK fields, ALWAYS create a join to the FK lookup table (if not already joined)
        // This is needed even if join_path_id exists (join_path gets us to the FK column's table)
        if ($meta->field_type === 'foreign_key' && $meta->fk_table && $meta->fk_key_column) {
            // Check if the FK table is already joined
            $fkTableAlias = $this->getTableAlias($meta->fk_table, $joins);
            if (!$fkTableAlias) {
                // FK table is not joined yet
                // First, try to find a join path from the FK column's table to the FK lookup table
                $fkJoinPath = SystemJoinPath::where('start_table', $meta->table_name)
                    ->where('end_table', $meta->fk_table)
                    ->where('is_active', true)
                    ->first();
                
                if ($fkJoinPath) {
                    // Use the join path (handles multi-step joins like employees -> dept_locations -> departments)
                    Log::info('Using join path for FK relationship', [
                        'field_key' => $fieldKey,
                        'join_path_id' => $fkJoinPath->join_path_id,
                        'path_name' => $fkJoinPath->path_name,
                        'from_table' => $meta->table_name,
                        'to_table' => $meta->fk_table
                    ]);
                    // Get the alias of the FK column's table (might be 'e' for employees)
                    $sourceTableAlias = $this->getTableAlias($meta->table_name, $joins) ?? $meta->table_name;
                    // Use the source table alias as the base for the join path
                    $this->addJoinSteps($fkJoinPath->join_steps, $joins, $seenAliases, $sourceTableAlias, $meta);
                } else {
                    // No join path found, use simple direct join
                    $this->addSimpleJoin($meta, $joins, $seenAliases, $baseTable);
                }
            }
            return;
        }
       
        // For non-FK fields from related tables, require join_path_id
        // ✅ FIX: Try to auto-detect join path if not configured
        if ($meta->table_name && $meta->table_name !== $baseTable) {
            // Try to find a join path automatically by matching start_table and end_table
            $autoJoinPath = SystemJoinPath::where('start_table', $baseTable)
                ->where('end_table', $meta->table_name)
                ->where('is_active', true)
                ->first();
            
            if ($autoJoinPath) {
                Log::info('Auto-found join path for field', [
                    'field_key' => $fieldKey,
                    'join_path_id' => $autoJoinPath->join_path_id,
                    'path_name' => $autoJoinPath->path_name
                ]);
                $this->addJoinSteps($autoJoinPath->join_steps, $joins, $seenAliases, $baseTable, $meta);
                return;
            }
            
            Log::warning('Field requires join_path_id but none configured', [
                'field_key' => $fieldKey,
                'table_name' => $meta->table_name,
                'base_table' => $baseTable,
                'hint' => 'Add join_path_id to system_filter_metadata for this field'
            ]);
        }
    }

    // helper function to get join path from cache or database
    private function getJoinPath($joinPathId)
    {
        return Cache::remember("join_path_{$joinPathId}", 3600, function () use ($joinPathId) {
            return SystemJoinPath::where('join_path_id', $joinPathId)
                ->where('is_active', true)
                ->first();
        });
    }

    // helper function to add join steps from the join path
    private function addJoinSteps($joinSteps, &$joins, &$seenAliases, $baseTable, $meta)
    {
        $previousAlias = $baseTable;
       
        foreach ($joinSteps as $step) {
            // Handle both array and object format (in case JSON decode returns objects)
            $step = is_array($step) ? $step : (array) $step;
           
            $alias = $step['alias'] ?? null;
            $table = $step['table'] ?? null;
            $baseColumnName = $step['base_column'] ?? null;
            $foreignColumn = $step['foreign_column'] ?? null;
           
            // Validate required fields
            if (!$alias || !$table || !$baseColumnName || !$foreignColumn) {
                Log::warning('Join step missing required fields', [
                    'step' => $step,
                    'missing' => array_filter([
                        'alias' => !$alias,
                        'table' => !$table,
                        'base_column' => !$baseColumnName,
                        'foreign_column' => !$foreignColumn,
                    ])
                ]);
                continue;
            }
           
            // Skip if already added
            if (in_array($alias, $seenAliases)) {
                $previousAlias = $alias;
                continue;
            }
           
            // Fix incorrect column names: employee_id -> organization_person_id
            if ($baseColumnName === 'employee_id') {
                // For first step, use baseTable (might be table name or alias)
                // For subsequent steps, check the actual table name from the step
                $tableToCheck = ($step['step'] ?? 1) === 1 ? $baseTable : ($step['table'] ?? $previousAlias);
                // If it's an alias, try to find the actual table name from joins
                // Otherwise, assume it's a table name and check
                if ($this->columnExistsInTable($tableToCheck, 'organization_person_id') || 
                    ($tableToCheck === 'employees' || $tableToCheck === 'employee_work_shift_rotation_assignments')) {
                    $baseColumnName = 'organization_person_id';
                    Log::warning('Fixed incorrect base_column in join path', [
                        'step' => $step,
                        'incorrect_column' => $step['base_column'] ?? null,
                        'corrected_column' => $baseColumnName,
                        'table_checked' => $tableToCheck
                    ]);
                }
            }
            
            if ($foreignColumn === 'employee_id' && ($table === 'employees' || $this->columnExistsInTable($table, 'organization_person_id'))) {
                $foreignColumn = 'organization_person_id';
                Log::warning('Fixed incorrect foreign_column in join path', [
                    'step' => $step,
                    'incorrect_column' => $step['foreign_column'] ?? null,
                    'corrected_column' => $foreignColumn,
                    'table' => $table
                ]);
            }
           
            // Determine base column
            if (($step['step'] ?? 1) === 1) {
                // First step: join from base table/alias
                // If baseTable is an alias (like 'e'), use it directly
                // Otherwise, it's a table name
                $baseColumn = "{$baseTable}.{$baseColumnName}";
            } else {
                // Subsequent steps: join from previous step
                $baseColumn = "{$previousAlias}.{$baseColumnName}";
            }
           
            // Build join
            $join = [
                'table' => $table,
                'alias' => $alias,
                'base_column' => $baseColumn,
                'fk_column' => "{$alias}.{$foreignColumn}",
                'type' => $step['join_type'] ?? 'left',
            ];
           
            // Add extra conditions if any
            if (!empty($step['extra_conditions'])) {
                // Convert to array if it's an object
                $extraConditions = is_array($step['extra_conditions'])
                    ? $step['extra_conditions']
                    : (array) $step['extra_conditions'];
                $join['extra_conditions'] = array_map(function($condition) {
                    return is_array($condition) ? $condition : (array) $condition;
                }, $extraConditions);
            }
           
            $joins[] = $join;
            $seenAliases[] = $alias;
            $previousAlias = $alias;
        }
    }

    // helper function for fallback simple direct join
    private function addSimpleJoin($meta, &$joins, &$seenAliases, $baseTable = null)
    {
        $alias = $meta->join_alias ?? strtolower(substr($meta->fk_table, 0, 6));
       
        if (in_array($alias, $seenAliases)) {
            return;
        }
       
        // If the FK column is in a table different from base table, find its alias
        $baseColumnTable = $meta->table_name;
        if ($baseTable && $baseColumnTable !== $baseTable) {
            // Find the alias for this table in existing joins
            $tableAlias = $this->getTableAlias($baseColumnTable, $joins);
            if ($tableAlias) {
                // Use the alias if found (e.g., 'e' for employees table)
                $baseColumnTable = $tableAlias;
            } else {
                // If table is not joined yet, use table name directly
                // This will cause an error, but it's better than silently failing
                $baseColumnTable = $meta->table_name;
            }
        } else {
            // If FK column is in base table, use base table name
            $baseColumnTable = $baseTable ?? $meta->table_name;
        }
       
        // Fix incorrect column names: employee_id -> organization_person_id
        $baseColumnName = $meta->column_name;
        if ($baseColumnName === 'employee_id' && $this->columnExistsInTable($baseColumnTable, 'organization_person_id')) {
            $baseColumnName = 'organization_person_id';
            Log::warning('Fixed incorrect column_name in metadata for join', [
                'field_key' => $meta->field_key,
                'table' => $baseColumnTable,
                'incorrect_column' => $meta->column_name,
                'corrected_column' => $baseColumnName
            ]);
        }
       
        // Fix incorrect FK key column: employee_id -> organization_person_id
        $fkKeyColumn = $meta->fk_key_column;
        if ($fkKeyColumn === 'employee_id' && $meta->fk_table === 'employees' && $this->columnExistsInTable('employees', 'organization_person_id')) {
            $fkKeyColumn = 'organization_person_id';
            Log::warning('Fixed incorrect fk_key_column in metadata for join', [
                'field_key' => $meta->field_key,
                'fk_table' => $meta->fk_table,
                'incorrect_fk_key_column' => $meta->fk_key_column,
                'corrected_fk_key_column' => $fkKeyColumn
            ]);
        }
       
        $joins[] = [
            'table' => $meta->fk_table,
            'alias' => $alias,
            'base_column' => "{$baseColumnTable}.{$baseColumnName}",
            'fk_column' => "{$alias}.{$fkKeyColumn}",
            'type' => 'left',
        ];
       
        // Special handling for employee name filtering: if joining to employees table and filtering by name,
        // we need to also join to persons table to get first_name, last_name, full_name
        if ($meta->fk_table === 'employees' && 
            ($meta->fk_label_column === 'first_name' || $meta->fk_label_column === 'last_name' || $meta->fk_label_column === 'full_name' || $meta->field_key === 'employee')) {
            // Check if persons join already exists
            $personsAlias = $this->getTableAlias('persons', $joins);
            $orgPersonsAlias = $this->getTableAlias('organization_persons', $joins);
            
            if (!$personsAlias) {
                // First join organization_persons if not already joined
                if (!$orgPersonsAlias) {
                    $orgPersonsAlias = 'op_' . $alias;
                    $joins[] = [
                        'table' => 'organization_persons',
                        'alias' => $orgPersonsAlias,
                        'base_column' => "{$alias}.organization_person_id",
                        'fk_column' => "{$orgPersonsAlias}.organization_person_id",
                        'type' => 'left',
                    ];
                    $seenAliases[] = $orgPersonsAlias;
                    Log::info('Auto-joined organization_persons for employee name filtering', [
                        'employee_alias' => $alias,
                        'org_persons_alias' => $orgPersonsAlias
                    ]);
                }
                
                // Then join persons table
                $personsAlias = 'p_' . $alias;
                $joins[] = [
                    'table' => 'persons',
                    'alias' => $personsAlias,
                    'base_column' => "{$orgPersonsAlias}.person_id",
                    'fk_column' => "{$personsAlias}.person_id",
                    'type' => 'left',
                ];
                $seenAliases[] = $personsAlias;
                Log::info('Auto-joined persons table for employee name filtering', [
                    'org_persons_alias' => $orgPersonsAlias,
                    'persons_alias' => $personsAlias
                ]);
            }
        }
       
        Log::info('Created simple FK join', [
            'field_key' => $meta->field_key,
            'fk_table' => $meta->fk_table,
            'alias' => $alias,
            'base_column' => "{$baseColumnTable}.{$baseColumnName}",
            'fk_column' => "{$alias}.{$fkKeyColumn}"
        ]);
       
        $seenAliases[] = $alias;
    }
   

    // helper function to check if a column exists in a table
    private function columnExistsInTable($tableName, $columnName)
    {
        if (!$tableName || !$columnName) {
            return false;
        }

        try {
            // Use Laravel's built-in Schema::hasColumn (more reliable and cached)
            return Schema::hasColumn($tableName, $columnName);
        } catch (\Exception $e) {
            Log::warning("Error checking column existence", [
                'table' => $tableName,
                'column' => $columnName,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    // Helper function to check if table exists
    private function tableExists($tableName)
    {
        if (!$tableName) {
            return false;
        }
        
        try {
            // Use raw SQL to check if table exists (avoids Doctrine DBAL dependency)
            $result = DB::select("SHOW TABLES LIKE ?", [$tableName]);
            return !empty($result);
        } catch (\Exception $e) {
            Log::warning("Error checking table existence", [
                'table' => $tableName,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
    
    // Helper function to create fallback metadata from table structure
    private function createFallbackMetadata($tableName, $moduleName)
    {
        try {
            // Use raw SQL to get column information (avoids Doctrine DBAL dependency)
            $columns = DB::select("SHOW COLUMNS FROM `{$tableName}`");
            $metadata = collect();
            
            foreach ($columns as $columnInfo) {
                $column = $columnInfo->Field;
                
                // Skip common Laravel columns
                if (in_array($column, ['created_at', 'updated_at', 'deleted_at'])) {
                    continue;
                }
                
                // Get column type from Type field (e.g., "varchar(255)", "int(11)", "date", etc.)
                $columnType = strtolower($columnInfo->Type ?? '');
                
                // Determine field type based on column type
                $fieldType = 'text';
                $allowedOperators = ['equals', 'not_equals', 'contains', 'not_contains', 'starts_with', 'ends_with'];
                
                if (strpos($columnType, 'date') !== false || strpos($columnType, 'time') !== false) {
                    $fieldType = 'date';
                    $allowedOperators = ['equals', 'not_equals', 'greater_than', 'less_than', 'between', 'not_between', 'contains'];
                } elseif (strpos($columnType, 'int') !== false) {
                    $fieldType = 'integer';
                    $allowedOperators = ['equals', 'not_equals', 'greater_than', 'less_than', 'between', 'not_between'];
                } elseif (strpos($columnType, 'decimal') !== false || strpos($columnType, 'float') !== false || strpos($columnType, 'double') !== false) {
                    $fieldType = 'decimal';
                    $allowedOperators = ['equals', 'not_equals', 'greater_than', 'less_than', 'between', 'not_between'];
                } elseif (strpos($columnType, 'tinyint') !== false && (strpos($columnType, '1') !== false || $columnType === 'tinyint(1)')) {
                    $fieldType = 'boolean';
                    $allowedOperators = ['equals', 'not_equals'];
                }
                
                // Create metadata object
                $metaObj = (object) [
                    'field_key' => $column,
                    'label' => ucwords(str_replace('_', ' ', $column)),
                    'table_name' => $tableName,
                    'column_name' => $column,
                    'field_type' => $fieldType,
                    'allowed_operators' => $allowedOperators,
                    'default_operator' => in_array('equals', $allowedOperators) ? 'equals' : $allowedOperators[0],
                    'fk_table' => null,
                    'fk_key_column' => null,
                    'fk_label_column' => null,
                    'is_filterable' => true,
                    'is_display_field' => false,
                    'filter_order' => 0,
                ];
                
                $metadata->put($column, $metaObj);
            }
            
            Log::info('Fallback metadata created', [
                'module_name' => $moduleName,
                'table_name' => $tableName,
                'metadata_count' => $metadata->count(),
                'fields' => $metadata->keys()->toArray()
            ]);
            
            return $metadata;
        } catch (\Exception $e) {
            Log::error('Error creating fallback metadata', [
                'table' => $tableName,
                'module' => $moduleName,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return collect();
        }
    }

    // helper function to format column name for SQL (wrap in backticks if contains dots)
    private function formatColumnForSql($column)
    {
        // If column contains dots (table.column format), wrap each part in backticks
        if (strpos($column, '.') !== false) {
            $parts = explode('.', $column);
            return '`' . implode('`.`', $parts) . '`';
        }
        // If column contains functions like CONCAT, TRIM, LOWER, etc., return as-is
        if (preg_match('/\b(CONCAT|TRIM|LOWER|UPPER|COALESCE)\s*\(/i', $column)) {
            return $column;
        }
        // Otherwise, wrap in backticks
        return '`' . $column . '`';
    }

    // helper function to get the correct alias for the label column (SIMPLIFIED)
    private function getLabelColumnAlias($meta, $joins)
    {
        // PRIORITY 1: Find the FK table's alias directly in joins (most reliable)
        // This handles cases where addSimpleJoin created the FK join
        foreach ($joins as $join) {
            if (isset($join['table']) && $join['table'] === $meta->fk_table && isset($join['alias'])) {
                // Verify the column exists in that table
                if ($this->columnExistsInTable($meta->fk_table, $meta->fk_label_column)) {
                    return $join['alias'];
                }
            }
        }

        // PRIORITY 2: If join path is used, find the last step's alias
        // But only if it matches the fk_table
        if ($meta->join_path_id) {
            $joinPath = $this->getJoinPath($meta->join_path_id);
            if ($joinPath && !empty($joinPath->join_steps)) {
                // Copy to variable to avoid "Indirect modification" error with end()
                $joinSteps = $joinPath->join_steps;
                $lastStep = end($joinSteps);
                // Handle both array and object format
                $lastStep = is_array($lastStep) ? $lastStep : (array) $lastStep;
                $alias = $lastStep['alias'] ?? $meta->join_alias;
                
                // Verify this alias exists in joins array AND matches fk_table
                if ($alias) {
                    foreach ($joins as $join) {
                        if (isset($join['alias']) && $join['alias'] === $alias &&
                            isset($join['table']) && $join['table'] === $meta->fk_table) {
                            return $alias;
                        }
                    }
                }
            }
        }

        // PRIORITY 3: Find in joins where the table contains the label column
        foreach ($joins as $join) {
            // Safely access join array keys
            if (isset($join['table']) && isset($join['alias']) &&
                $this->columnExistsInTable($join['table'], $meta->fk_label_column)) {
                // Double-check: Ensure the table actually matches the fk_table
                // This prevents returning wrong aliases (e.g., employees alias for department_name)
                if ($join['table'] === $meta->fk_table) {
                    return $join['alias'];
                }
            }
        }

        return null;
    }

    // helper function to apply where clauses to query builder
    private function applyWhereClauses($query, array $filters, $metadata, $joins = [], $baseTable = null)
    {
            Log::info('Applying where clauses', [
            'filter_count' => count($filters),
            'metadata_count' => count($metadata),
            'base_table' => $baseTable,
            'available_metadata_fields' => array_keys((array)$metadata),
            'incoming_filters' => $filters,
            'incoming_filters_detail' => array_map(function($f) {
                return [
                    'field' => $f['field'] ?? null,
                    'operator' => $f['operator'] ?? null,
                    'value' => $f['value'] ?? null,
                    'value_type' => gettype($f['value'] ?? null)
                ];
            }, $filters)
        ]);
       
        foreach ($filters as $index => $filter) {
            $fieldKey = $filter['field'] ?? null;
            $operator = $filter['operator'] ?? null;
            $value = $filter['value'] ?? null;
   
            if (!$fieldKey || !$operator) continue;
   
            // Handle field key variations/mappings
            $actualFieldKey = $fieldKey;
            $fieldKeyMappings = [
                'employee_name' => 'employee',
                'increment_type' => 'employee_increment',
                'work_shift_type' => 'organization_work_shift_type', // Map work_shift_type to the FK field
                'work_shift' => 'workshift', // Map work_shift to workshift field key
                'workshift' => 'workshift', // Ensure workshift is recognized
            ];
            
            // Special handling for work_shift field - check if it's a name filter (not ID)
            $isWorkShiftNameFilter = false;
            if (($fieldKey === 'work_shift' || $fieldKey === 'workshift') && !empty($value)) {
                // Check if value is not numeric (it's a name, not an ID)
                $isNumericValue = false;
                if (is_array($value)) {
                    $isNumericValue = !empty($value) && is_numeric($value[0]);
                } else {
                    $isNumericValue = is_numeric($value);
                }
                
                if (!$isNumericValue) {
                    $isWorkShiftNameFilter = true;
                    // Map to workshift field key which should have FK to organization_work_shifts
                    $actualFieldKey = 'workshift';
                    Log::info('Detected work shift name filter', [
                        'original_field' => $fieldKey,
                        'mapped_to' => $actualFieldKey,
                        'value' => $value
                    ]);
                }
            }
            
            if (isset($fieldKeyMappings[$fieldKey])) {
                $actualFieldKey = $fieldKeyMappings[$fieldKey];
                Log::info('Mapped field key', [
                    'original' => $fieldKey,
                    'mapped_to' => $actualFieldKey
                ]);
            }
            
            $meta = $metadata[$actualFieldKey] ?? null;
            
            // Log field lookup attempt
            Log::info('Looking up metadata field', [
                'original_field' => $fieldKey,
                'mapped_field' => $actualFieldKey,
                'found' => $meta instanceof SystemMetaData,
                'available_fields' => array_keys((array)$metadata),
                'filter_value' => is_array($value) ? $value : [$value]
            ]);
            
            if (!$meta instanceof SystemMetaData) {
                // Try alternative field names
                $alternatives = [
                    'work_shift_type' => [
                        'organization_work_shift_type', 
                        'work_shift_type_id', 
                        'organization_work_shift_type_id',
                        'shift_type',
                        'work_shift_type_name'
                    ],
                    'work_shift' => [
                        'workshift',
                        'organization_work_shift',
                        'organization_work_shift_id',
                        'work_shift_id',
                        'work_shift_name'
                    ],
                    'workshift' => [
                        'organization_work_shift',
                        'organization_work_shift_id',
                        'work_shift_id',
                        'work_shift_name'
                    ],
                    'location' => [
                        'organization_location', 
                        'location_id', 
                        'organization_location_id',
                        'location_name'
                    ],
                ];
                
                $found = false;
                if (isset($alternatives[$fieldKey])) {
                    foreach ($alternatives[$fieldKey] as $altKey) {
                        if (isset($metadata[$altKey])) {
                            $meta = $metadata[$altKey];
                            $actualFieldKey = $altKey;
                            $found = true;
                            Log::info('Found alternative field key', [
                                'original' => $fieldKey,
                                'found_key' => $altKey
                            ]);
                            break;
                        }
                    }
                }
                
                // If still not found, try case-insensitive partial matching
                if (!$found) {
                    $fieldKeyLower = strtolower($fieldKey);
                    foreach ($metadata as $metaKey => $metaItem) {
                        $metaKeyLower = strtolower($metaKey);
                        // Check if field key contains the search term or vice versa
                        if (strpos($metaKeyLower, $fieldKeyLower) !== false || 
                            strpos($fieldKeyLower, $metaKeyLower) !== false ||
                            strpos($metaKeyLower, str_replace('_', '', $fieldKeyLower)) !== false) {
                            // Additional check: make sure it's a foreign_key field if we're searching by label
                            if ($metaItem instanceof SystemMetaData) {
                                $meta = $metaItem;
                                $actualFieldKey = $metaKey;
                                $found = true;
                                Log::info('Found metadata field by partial matching', [
                                    'original' => $fieldKey,
                                    'found_key' => $metaKey,
                                    'field_type' => $meta->field_type ?? null
                                ]);
                                break;
                            }
                        }
                    }
                }
                
                if (!$found) {
                    // FALLBACK: If metadata not found, try to apply filter directly to base table column
                    // This handles cases where metadata is missing but column exists on base table
                    $columnExists = $baseTable ? $this->columnExistsInTable($baseTable, $fieldKey) : false;
                    
                    Log::info('Metadata not found - checking if column exists on base table', [
                        'field' => $fieldKey,
                        'base_table' => $baseTable,
                        'column_exists' => $columnExists,
                        'column_exists_check_result' => $columnExists
                    ]);
                    
                    if ($baseTable && $columnExists) {
                        Log::info('Metadata not found but column exists on base table - applying filter directly', [
                            'field' => $fieldKey,
                            'base_table' => $baseTable,
                            'column' => $fieldKey,
                            'operator' => $operator,
                            'value' => $value
                        ]);
                        
                        // Create a temporary metadata object for base table column
                        $meta = new SystemMetaData();
                        $meta->field_key = $fieldKey;
                        $meta->table_name = $baseTable;
                        $meta->column_name = $fieldKey;
                        
                        // Detect field type based on column name patterns
                        $detectedFieldType = 'text'; // Default
                        $fieldKeyLower = strtolower($fieldKey);
                        if (preg_match('/_(date|time|at)$/i', $fieldKey) || 
                            strpos($fieldKeyLower, 'date') !== false || 
                            strpos($fieldKeyLower, 'time') !== false) {
                            $detectedFieldType = 'date';
                        } elseif (preg_match('/_(id|count|number|amount|quantity)$/i', $fieldKey) ||
                                  strpos($fieldKeyLower, '_id') !== false ||
                                  strpos($fieldKeyLower, 'count') !== false ||
                                  strpos($fieldKeyLower, 'number') !== false) {
                            $detectedFieldType = 'integer';
                        } elseif (strpos($fieldKeyLower, 'is_') === 0 || 
                                  strpos($fieldKeyLower, 'has_') === 0) {
                            $detectedFieldType = 'boolean';
                        }
                        
                        $meta->field_type = $detectedFieldType;
                        $meta->fk_table = null;
                        $meta->fk_label_column = null;
                        
                        // Include operators based on detected field type
                        if ($detectedFieldType === 'date' || $detectedFieldType === 'datetime') {
                            $meta->allowed_operators = [
                                'equals', '=', 'not_equals', '!=', '<>',
                                'contains', 'starts_with', 'ends_with',
                                'before', 'after', 'date_between', 'not_between',
                                'today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month',
                                'this_year', 'last_year', 'is_blank', 'is_not_blank'
                            ];
                        } elseif ($detectedFieldType === 'integer') {
                            $meta->allowed_operators = [
                                'equals', '=', 'not_equals', '!=', '<>',
                                'greater_than', '>', 'less_than', '<',
                                'greater_or_equal', '>=', 'less_or_equal', '<=',
                                'between', 'not_between', 'is_blank', 'is_not_blank'
                            ];
                        } else {
                            // Text fields - include all common text operators
                            $meta->allowed_operators = [
                                'contains', 'equals', '=', 'not_equals', '!=', '<>',
                                'starts_with', 'ends_with', 'does_not_contain',
                                'is_blank', 'is_not_blank', 'is_empty', 'is_not_empty',
                                'greater_than', '>', 'less_than', '<',
                                'greater_or_equal', '>=', 'less_or_equal', '<='
                            ];
                        }
                        
                        $actualFieldKey = $fieldKey;
                        $isFkLabelColumn = false;
                        
                        Log::info('Using fallback metadata for base table column', [
                            'field' => $fieldKey,
                            'base_table' => $baseTable,
                            'column' => $fieldKey
                        ]);
                    } else {
                        Log::warning('Filter field not found in metadata and column does not exist on base table - filter will be skipped', [
                            'field' => $fieldKey,
                            'mapped_field' => $actualFieldKey,
                            'base_table' => $baseTable,
                            'available_fields' => array_keys((array)$metadata),
                            'column_exists' => $baseTable ? $this->columnExistsInTable($baseTable, $fieldKey) : false,
                            'hint' => 'Add metadata for this field in system_filter_metadata table or check field_key naming'
                        ]);
                        continue;
                    }
                }
            }
   
            // Always allow blank operators even if not in allowed_operators
            $alwaysAllowedOperators = ['is_blank', 'is_not_blank'];
           
            // Normalize allowed_operators - handle both array and JSON string
            $allowedOps = $meta->allowed_operators ?? [];
            if (is_string($allowedOps)) {
                $allowedOps = json_decode($allowedOps, true) ?? [];
            }
            if (!is_array($allowedOps)) {
                $allowedOps = [];
            }
            
            Log::info('Checking operator validity', [
                'field' => $fieldKey,
                'operator' => $operator,
                'allowed_operators' => $allowedOps,
                'is_fallback_meta' => !isset($meta->metadata_id),
                'operator_in_allowed' => in_array($operator, $allowedOps),
                'meta_field_type' => $meta->field_type ?? null
            ]);
           
            // For fallback metadata (no metadata_id), always allow common text operators
            if (!isset($meta->metadata_id)) {
                // Fallback metadata - allow all common operators (override any existing allowed_operators)
                $allowedOps = [
                    'contains', 'equals', '=', 'not_equals', '!=', '<>',
                    'starts_with', 'ends_with', 'does_not_contain',
                    'is_blank', 'is_not_blank', 'is_empty', 'is_not_empty',
                    'greater_than', '>', 'less_than', '<',
                    'greater_or_equal', '>=', 'less_or_equal', '<='
                ];
                Log::info('Using fallback allowed operators for fallback metadata', [
                    'field' => $fieldKey,
                    'operator' => $operator,
                    'allowed_operators' => $allowedOps,
                    'original_allowed_ops' => $meta->allowed_operators ?? null
                ]);
            }
           
            if (!in_array($operator, $allowedOps)) {
                // Check if it's an always-allowed operator
                if (!in_array($operator, $alwaysAllowedOperators)) {
                    Log::error('CRITICAL: Invalid operator for field - filter will be skipped', [
                        'field' => $fieldKey,
                        'operator' => $operator,
                        'allowed_operators' => $allowedOps,
                        'is_fallback_meta' => !isset($meta->metadata_id),
                        'meta_field_type' => $meta->field_type ?? null,
                        'meta_exists' => $meta instanceof SystemMetaData
                    ]);
                    continue;
                }
            }
   
            // CRITICAL: Determine if this is an FK label column search BEFORE resolving column
            // If field_type is foreign_key and value is string (not numeric), 
            // it MUST be an FK label column search
            $isFkLabelColumn = false;
            $firstValue = is_array($value) && !empty($value) ? $value[0] : $value;
            $isStringValue = is_string($firstValue) && !is_numeric(trim($firstValue));
            
            // For foreign_key fields, check if value is string (not numeric ID)
            // This indicates we're searching by label, not by ID
            if ($meta->field_type === 'foreign_key' && $meta->fk_label_column) {
                if ($isStringValue) {
                    // String value on FK field = FK label column search
                    $isFkLabelColumn = true;
                } else {
                    // Numeric value = ID search, not label search
                    $isFkLabelColumn = false;
                }
            }
            
            Log::info('FK Label Column Detection', [
                'field_key' => $fieldKey,
                'actual_field_key' => $actualFieldKey,
                'field_type' => $meta->field_type,
                'has_fk_label_column' => !empty($meta->fk_label_column),
                'first_value' => $firstValue,
                'is_string_value' => $isStringValue,
                'is_fk_label_column' => $isFkLabelColumn,
                'meta_field_key' => $meta->field_key ?? null,
                'meta_table_name' => $meta->table_name ?? null,
                'meta_column_name' => $meta->column_name ?? null,
                'is_fallback_meta' => !isset($meta->metadata_id)
            ]);
            
            // Determine column and normalize value
            // Pass isFkLabelColumn flag to ensure correct column resolution
            // If metadata was created as fallback (no metadata_id), use base table directly
            if (!isset($meta->metadata_id) && $meta->table_name === $baseTable && $meta->column_name === $fieldKey) {
                // This is a fallback metadata - use base table column directly
                $column = "{$baseTable}.{$fieldKey}";
                // Don't modify value for fallback - keep original value
                Log::info('Using fallback column resolution for base table field', [
                    'field' => $fieldKey,
                    'column' => $column,
                    'base_table' => $baseTable,
                    'original_value' => $value,
                    'value_type' => gettype($value)
                ]);
            } else {
                [$column, $value] = $this->resolveColumnAndValue($meta, $value, $joins, $baseTable, $isFkLabelColumn);
            }
            
            Log::info('Column and value resolved', [
                'field_key' => $fieldKey,
                'actual_field_key' => $actualFieldKey,
                'resolved_column' => $column,
                'resolved_value' => $value,
                'value_type' => gettype($value),
                'is_fallback' => !isset($meta->metadata_id)
            ]);
            
            // Double-check: If we expected FK label column but didn't get it, try to fix it
            if ($isFkLabelColumn) {
                $fkLabelPattern = $meta->fk_label_column;
                $columnMatchesFkLabel = strpos($column, $fkLabelPattern) !== false;
                
                // Also check if column uses table name instead of alias (e.g., organization_designations.designation_name)
                $usesTableName = strpos($column, $meta->fk_table . '.') === 0;
                
                if (!$columnMatchesFkLabel || $usesTableName) {
                    // Column was not resolved to FK label column correctly - try to fix it
                    Log::warning('FK field has string value but column is not FK label column - attempting to fix', [
                        'field_key' => $meta->field_key,
                        'resolved_column' => $column,
                        'expected_fk_label_column' => $meta->fk_label_column,
                        'fk_table' => $meta->fk_table,
                        'value' => $value,
                        'column_matches' => $columnMatchesFkLabel,
                        'uses_table_name' => $usesTableName,
                        'joins' => array_map(fn($j) => ['table' => $j['table'] ?? null, 'alias' => $j['alias'] ?? null], $joins)
                    ]);
                    
                    // Try to find the correct alias and rebuild the column
                    $alias = $this->getLabelColumnAlias($meta, $joins);
                    if ($alias) {
                        $column = "{$alias}.{$meta->fk_label_column}";
                        Log::info('Fixed FK label column resolution', [
                            'field_key' => $meta->field_key,
                            'old_column' => $column,
                            'new_column' => $column
                        ]);
                    } else {
                        // Try direct lookup in joins
                        foreach ($joins as $join) {
                            if (isset($join['table']) && $join['table'] === $meta->fk_table && isset($join['alias'])) {
                                $column = "{$join['alias']}.{$meta->fk_label_column}";
                                Log::info('Fixed FK label column using direct join lookup', [
                                    'field_key' => $meta->field_key,
                                    'alias' => $join['alias'],
                                    'new_column' => $column
                                ]);
                                break;
                            }
                        }
                        
                        // Last resort: use FK table directly (will fail if not joined, but at least we'll see the error)
                        if (strpos($column, $meta->fk_label_column) === false) {
                            $column = "{$meta->fk_table}.{$meta->fk_label_column}";
                            Log::warning('Using FK table directly for label column (join may be missing)', [
                                'field_key' => $meta->field_key,
                                'column' => $column
                            ]);
                        }
                    }
                }
            }
   
            Log::info('Applying filter condition', [
                'field' => $fieldKey,
                'actual_field_key' => $actualFieldKey,
                'column' => $column,
                'operator' => $operator,
                'value' => $value,
                'value_type' => gettype($value),
                'value_is_array' => is_array($value),
                'field_type' => $meta->field_type,
                'is_fk_label_column' => $isFkLabelColumn,
                'fk_label_column' => $meta->fk_label_column ?? null,
                'fk_table' => $meta->fk_table ?? null,
                'table_name' => $meta->table_name ?? null,
                'column_name' => $meta->column_name ?? null,
                'base_table' => $baseTable ?? null,
                'index' => $index,
                'meta_exists' => $meta instanceof SystemMetaData
            ]);
   
            // Store SQL before applying filter
            $sqlBefore = $query->toSql();
            $bindingsBefore = $query->getBindings();
            
            Log::info('About to apply filter condition', [
                'field' => $fieldKey,
                'actual_field_key' => $actualFieldKey,
                'column' => $column,
                'operator' => $operator,
                'value' => $value,
                'value_type' => gettype($value),
                'sql_before' => $sqlBefore,
                'bindings_before' => $bindingsBefore
            ]);
            
            // All filters use AND (no OR support)
            $this->applyFilterCondition($query, $column, $operator, $value, $meta->field_type, $isFkLabelColumn);
            
            // Log SQL after applying filter
            $sqlAfter = $query->toSql();
            $bindingsAfter = $query->getBindings();
            
            $sqlChanged = $sqlBefore !== $sqlAfter;
            
            Log::info('Filter applied - SQL changed', [
                'field' => $fieldKey,
                'actual_field_key' => $actualFieldKey,
                'column' => $column,
                'operator' => $operator,
                'value' => $value,
                'is_fk_label_column' => $isFkLabelColumn,
                'sql_before' => $sqlBefore,
                'sql_after' => $sqlAfter,
                'bindings_before' => $bindingsBefore,
                'bindings_after' => $bindingsAfter,
                'sql_changed' => $sqlChanged,
                'where_clause_added' => strpos($sqlAfter, 'WHERE') !== false || strpos($sqlAfter, 'where') !== false
            ]);
            
            // CRITICAL: Verify the WHERE clause was actually added
            if (!$sqlChanged) {
                Log::error('FILTER NOT APPLIED - SQL did not change!', [
                    'field' => $fieldKey,
                    'actual_field_key' => $actualFieldKey,
                    'column' => $column,
                    'operator' => $operator,
                    'value' => $value,
                    'field_type' => $meta->field_type ?? null,
                    'is_fk_label_column' => $isFkLabelColumn,
                    'meta_exists' => $meta instanceof SystemMetaData,
                    'joins' => array_map(fn($j) => ['table' => $j['table'] ?? null, 'alias' => $j['alias'] ?? null], $joins),
                    'sql_before' => $sqlBefore,
                    'sql_after' => $sqlAfter
                ]);
            } else {
                Log::info('FILTER APPLIED SUCCESSFULLY', [
                    'field' => $fieldKey,
                    'column' => $column,
                    'operator' => $operator,
                    'value' => $value,
                    'sql_changed' => true,
                    'sql_after' => $sqlAfter,
                    'bindings_after' => $bindingsAfter
                ]);
            }
        }
    }
   
    // helper function to resolve column and value (SIMPLIFIED - no hardcoded cases)
    private function resolveColumnAndValue(SystemMetaData $meta, $value, array $joins, $baseTable = null, $forceFkLabelColumn = false): array
    {
        $isForeignKey = $meta->field_type === 'foreign_key';
        $isArray = is_array($value);
        
        // Handle array values - check first element if array
        $firstValue = $isArray && !empty($value) ? $value[0] : $value;
        $isNumericValue = is_numeric($firstValue);
        $isFullName = is_string($firstValue) && strpos($firstValue, ' ') !== false;
        
        // For foreign keys with text search (labels), use the label column
        // If forceFkLabelColumn is true, we MUST resolve to FK label column
        // DYNAMIC: Check if metadata defines concatenated columns for full name search
        if ($isForeignKey && (!$isNumericValue || $forceFkLabelColumn)) {
            $alias = $this->getLabelColumnAlias($meta, $joins);
            
            // Check if this FK field has concat columns defined AND the search value contains spaces (full name)
            if ($isFullName && !empty($meta->fk_concat_columns) && is_array($meta->fk_concat_columns)) {
                // Build CONCAT expression dynamically from metadata
                $concatParts = [];
                foreach ($meta->fk_concat_columns as $concatCol) {
                    $concatParts[] = "COALESCE({$alias}.{$concatCol}, '')";
                }
                
                if (!empty($concatParts)) {
                    // Join with spaces
                    $concatColumn = "CONCAT(" . implode(", ' ', ", $concatParts) . ")";
                    // Trim the result for comparison
                    $column = "TRIM({$concatColumn})";
                    return [$column, $value];
                }
            }
            
            // Special handling for employee name filtering: if fk_table is employees and fk_label_column is first_name/last_name/full_name,
            // we need to use the persons table instead
            if ($meta->fk_table === 'employees' && 
                ($meta->fk_label_column === 'first_name' || $meta->fk_label_column === 'last_name' || $meta->fk_label_column === 'full_name' || $meta->field_key === 'employee')) {
                // Find persons table alias (should be auto-joined by addSimpleJoin)
                $personsAlias = null;
                foreach ($joins as $join) {
                    if (isset($join['table']) && $join['table'] === 'persons' && isset($join['alias'])) {
                        $personsAlias = $join['alias'];
                        break;
                    }
                }
                
                if ($personsAlias) {
                    // Use full_name if available and search value contains spaces, otherwise use the specified column
                    if ($isFullName && $this->columnExistsInTable('persons', 'full_name')) {
                        $column = "{$personsAlias}.full_name";
                        Log::info('Using persons.full_name for employee name filtering', [
                            'field_key' => $meta->field_key,
                            'persons_alias' => $personsAlias,
                            'search_value' => $firstValue
                        ]);
                        return [$column, $value];
                    } elseif ($this->columnExistsInTable('persons', $meta->fk_label_column)) {
                        $column = "{$personsAlias}.{$meta->fk_label_column}";
                        Log::info('Using persons table for employee name filtering', [
                            'field_key' => $meta->field_key,
                            'persons_alias' => $personsAlias,
                            'column' => $meta->fk_label_column
                        ]);
                        return [$column, $value];
                    } elseif ($this->columnExistsInTable('persons', 'full_name')) {
                        // Fallback to full_name if specified column doesn't exist
                        $column = "{$personsAlias}.full_name";
                        Log::info('Using persons.full_name as fallback for employee name filtering', [
                            'field_key' => $meta->field_key,
                            'persons_alias' => $personsAlias,
                            'requested_column' => $meta->fk_label_column
                        ]);
                        return [$column, $value];
                    }
                }
            }
            
            // Standard FK label column lookup (fallback)
            // Only use alias if it exists and the table matches fk_table
            if ($alias) {
                // Verify the alias table actually matches fk_table
                $aliasTable = null;
                foreach ($joins as $join) {
                    if (isset($join['alias']) && $join['alias'] === $alias) {
                        $aliasTable = $join['table'] ?? null;
                        break;
                    }
                }
                
                // CRITICAL: Only use alias if the table matches fk_table exactly
                // This prevents using wrong aliases (e.g., employees alias for department_name)
                if ($aliasTable && $aliasTable === $meta->fk_table) {
                    // Double-check the column exists in that table
                    if ($this->columnExistsInTable($meta->fk_table, $meta->fk_label_column)) {
                        $column = "{$alias}.{$meta->fk_label_column}";
                        return [$column, $value];
                    }
                }
            }
            
            // If no valid alias found, try one more time to find it directly
            // This handles cases where getLabelColumnAlias didn't find it but the join exists
            $directAlias = null;
            foreach ($joins as $join) {
                if (isset($join['table']) && $join['table'] === $meta->fk_table && isset($join['alias'])) {
                    $directAlias = $join['alias'];
                    break;
                }
            }
            
            if ($directAlias) {
                // Found the alias directly, use it
                $column = "{$directAlias}.{$meta->fk_label_column}";
                return [$column, $value];
            }
            
            // If still no alias found, log error
            Log::error('FK label column alias not found or invalid', [
                'field_key' => $meta->field_key,
                'fk_table' => $meta->fk_table,
                'fk_label_column' => $meta->fk_label_column,
                'returned_alias' => $alias,
                'joins' => array_map(fn($j) => ['table' => $j['table'] ?? null, 'alias' => $j['alias'] ?? null], $joins),
                'hint' => 'Ensure join_path_id is configured or addSimpleJoin creates the join to fk_table'
            ]);
            
            // Fallback: try to use fk_table directly (will fail if not joined, but at least we'll see the error)
            $column = $meta->fk_table ? "{$meta->fk_table}.{$meta->fk_label_column}" : "{$meta->table_name}.{$meta->column_name}";
            return [$column, $value];
        }
        
        // For regular fields or numeric FK values, use the base column
        // ✅ FIX: If the field's table is the base table, always use base table (don't use joins)
        // This prevents issues with self-joins where the same table appears with different aliases
        if ($baseTable && $meta->table_name === $baseTable) {
            // WORKAROUND: Handle incorrect column_name in metadata
            // If column doesn't exist, try common alternatives
            $columnName = $meta->column_name;
            if (!$this->columnExistsInTable($baseTable, $columnName)) {
                // Common fixes for known metadata errors
                if ($columnName === 'employee_id' && $this->columnExistsInTable($baseTable, 'organization_person_id')) {
                    $columnName = 'organization_person_id';
                    Log::warning('Fixed incorrect column_name in metadata', [
                        'field_key' => $meta->field_key,
                        'table' => $baseTable,
                        'incorrect_column' => $meta->column_name,
                        'corrected_to' => $columnName
                    ]);
                }
            }
            $column = "{$baseTable}.{$columnName}";
        } else {
            // For fields from joined tables, find the correct alias
            $tableAlias = $this->getTableAlias($meta->table_name, $joins);
            
            // If no alias found but table is different from base, this means join wasn't created
            // This is a critical error - log it and throw an exception
            if (!$tableAlias && $meta->table_name !== $baseTable) {
                Log::error('Filter field requires join but no join was created', [
                    'field_key' => $meta->field_key,
                    'table_name' => $meta->table_name,
                    'base_table' => $baseTable,
                    'join_path_id' => $meta->join_path_id,
                    'joins_created' => array_map(fn($j) => $j['table'] ?? 'unknown', $joins),
                    'hint' => 'Ensure join_path_id is configured in system_filter_metadata for this field'
                ]);
                // Use the table name directly - this will cause SQL error but at least we'll see it
                // Better than silently failing
                $column = "{$meta->table_name}.{$meta->column_name}";
            } else {
                $column = $tableAlias ? "{$tableAlias}.{$meta->column_name}" : "{$meta->table_name}.{$meta->column_name}";
            }
        }
       
        if ($isNumericValue && $isForeignKey) {
            $value = $isArray ? array_map('intval', $value) : (int) $value;
        }
       
        Log::debug('Resolved column and value', [
            'field_key' => $meta->field_key,
            'table_name' => $meta->table_name,
            'base_table' => $baseTable,
            'is_base_table' => $baseTable && $meta->table_name === $baseTable,
            'column' => $column,
            'value' => $value,
            'field_type' => $meta->field_type,
            'is_array' => $isArray
        ]);
       
        return [$column, $value];
    }

    /**
     * Helper function to apply week filter (day and month only, no year)
     * @param $query - Query builder instance
     * @param $column - Column name
     * @param int $weekOffset - Week offset (0 for this_week, -1 for last_week, 1 for next_week)
     */
    private function applyWeekFilter($query, $column, $weekOffset = 0)
    {
        $baseDate = Carbon::now()->copy();
        if ($weekOffset > 0) {
            $baseDate->addWeeks($weekOffset);
        } elseif ($weekOffset < 0) {
            $baseDate->subWeeks(abs($weekOffset));
        }
       
        $startOfWeek = $baseDate->copy()->startOfWeek();
        $endOfWeek = $baseDate->copy()->endOfWeek();
       
        $startMonth = $startOfWeek->month;
        $startDay = $startOfWeek->day;
        $endMonth = $endOfWeek->month;
        $endDay = $endOfWeek->day;
       
        if ($startMonth === $endMonth) {
            // Week within same month
            $query->whereRaw("MONTH({$column}) = ? AND DAY({$column}) >= ? AND DAY({$column}) <= ?", [
                $startMonth, $startDay, $endDay
            ]);
        } else {
            // Week spans two months
            $query->where(function($q) use ($column, $startMonth, $startDay, $endMonth, $endDay) {
                $q->where(function($q2) use ($column, $startMonth, $startDay) {
                    $q2->whereRaw("MONTH({$column}) = ? AND DAY({$column}) >= ?", [$startMonth, $startDay]);
                })->orWhere(function($q2) use ($column, $endMonth, $endDay) {
                    $q2->whereRaw("MONTH({$column}) = ? AND DAY({$column}) <= ?", [$endMonth, $endDay]);
                });
            });
        }
    }

    // helper function to apply a single filter condition to query
    private function applyFilterCondition($query, $column, $operator, $value, $fieldType, $isFkLabelColumn = false)
    {
        $operator = strtolower($operator);

        switch ($operator) {

            case 'contains':
            case 'like':
                // Handle array values (convert to string if single element)
                $filterValue = $value;
                if (is_array($value) && count($value) === 1) {
                    $filterValue = $value[0];
                } elseif (is_array($value) && count($value) > 1) {
                    // Multiple values - use OR condition
                    $formattedColumn = $this->formatColumnForSql($column);
                    $query->where(function($q) use ($formattedColumn, $value, $fieldType) {
                        foreach ($value as $val) {
                            // For date/datetime fields, convert to DATE() function for comparison
                            if ($fieldType === 'date' || $fieldType === 'datetime') {
                                $q->orWhereRaw("DATE({$formattedColumn}) LIKE ?", ['%' . trim($val) . '%']);
                            } elseif ($fieldType === 'text' || $fieldType === 'string') {
                                $q->orWhereRaw("LOWER({$formattedColumn}) LIKE LOWER(?)", ['%' . trim($val) . '%']);
                            } else {
                                $q->orWhere($column, 'LIKE', '%' . trim($val) . '%');
                            }
                        }
                    });
                    return; // Exit early since we handled it
                }
                
                Log::info('Applying contains filter', [
                    'column' => $column,
                    'original_value' => $value,
                    'filter_value' => $filterValue,
                    'value_type' => gettype($value),
                    'filter_value_type' => gettype($filterValue),
                    'sql_pattern' => '%' . $filterValue . '%',
                    'field_type' => $fieldType,
                    'is_fk_label_column' => $isFkLabelColumn
                ]);
                
                // For date/datetime fields, use DATE() function to convert to string for LIKE comparison
                if ($fieldType === 'date' || $fieldType === 'datetime') {
                    $formattedColumn = $this->formatColumnForSql($column);
                    $query->whereRaw("DATE({$formattedColumn}) LIKE ?", ['%' . trim($filterValue) . '%']);
                }
                // Use case-insensitive LIKE for text fields
                elseif ($fieldType === 'text' || $fieldType === 'string' || ($isFkLabelColumn && is_string($filterValue))) {
                    $formattedColumn = $this->formatColumnForSql($column);
                    $query->whereRaw("LOWER({$formattedColumn}) LIKE LOWER(?)", ['%' . trim($filterValue) . '%']);
                } else {
                    $query->where($column, 'LIKE', '%' . trim($filterValue) . '%');
                }
                break;

            case 'does_not_contain':
                $query->where($column, 'NOT LIKE', '%' . $value . '%');
                break;

            case 'starts_with':
                $query->where($column, 'LIKE', $value . '%');
                break;

            case 'ends_with':
                $query->where($column, 'LIKE', '%' . $value);
                break;

            case 'equals':
            case '=':
                // For date/datetime fields, use whereDate
                if ($fieldType === 'date' || $fieldType === 'datetime') {
                    $query->whereDate($column, '=', $value);
                }
                // For arrays (multi-select on foreign_key/enum)
                elseif (is_array($value) && !empty($value)) {
                    $firstValue = $value[0];
                    // If column contains CONCAT (full name search), use LIKE for array
                    if (strpos($column, 'CONCAT') !== false && is_string($firstValue)) {
                        $query->where(function($q) use ($column, $value) {
                            foreach ($value as $val) {
                                $q->orWhereRaw("{$column} LIKE ?", ['%' . trim($val) . '%']);
                            }
                        });
                    }
                    // For FK label columns with string arrays, use EXACT match (case-insensitive)
                    elseif ($isFkLabelColumn && is_string($firstValue) && !is_numeric(trim($firstValue))) {
                        // Ensure column is properly formatted for SQL (wrap table.column in backticks if needed)
                        $formattedColumn = $this->formatColumnForSql($column);
                        Log::info('Applying FK label column EXACT filter for array (equals operator)', [
                            'field_type' => $fieldType,
                            'is_fk_label_column' => $isFkLabelColumn,
                            'column' => $column,
                            'formatted_column' => $formattedColumn,
                            'value' => $value,
                            'first_value' => $firstValue,
                            'is_string' => is_string($firstValue),
                            'is_numeric' => is_numeric(trim($firstValue))
                        ]);
                        $query->where(function($q) use ($formattedColumn, $value) {
                            foreach ($value as $val) {
                                // Use TRIM and LOWER for exact case-insensitive matching
                                $q->orWhereRaw("LOWER(TRIM({$formattedColumn})) = LOWER(TRIM(?))", [trim($val)]);
                            }
                        });
                    }
                    // CRITICAL FALLBACK: If isFkLabelColumn is false but we have a string array on FK field, 
                    // it might be a detection issue - try to use LIKE anyway
                    elseif ($fieldType === 'foreign_key' && is_string($firstValue) && !is_numeric(trim($firstValue)) && !$isFkLabelColumn) {
                        Log::warning('FK field has string array but isFkLabelColumn is false - using LIKE as fallback', [
                            'column' => $column,
                            'value' => $value,
                            'field_type' => $fieldType
                        ]);
                        $formattedColumn = $this->formatColumnForSql($column);
                        // Check if column contains FK label pattern (e.g., designation_name, department_name)
                        if (preg_match('/_(name|label|title)$/i', $column)) {
                            $query->where(function($q) use ($formattedColumn, $value) {
                                foreach ($value as $val) {
                                    $q->orWhereRaw("LOWER({$formattedColumn}) LIKE LOWER(?)", ['%' . trim($val) . '%']);
                                }
                            });
                        }
                    }
                    // For string arrays (enum/text fields), use case-insensitive comparison
                    // Check if all values are strings and not purely numeric (to distinguish from IDs)
                    else {
                        $allStrings = true;
                        foreach ($value as $val) {
                            // If value is not a string, or is purely numeric (likely an ID), treat as numeric
                            if (!is_string($val) || (is_numeric($val) && strlen(trim($val)) > 0 && ctype_digit(trim($val)))) {
                                $allStrings = false;
                                break;
                            }
                        }
                        
                        // Use case-insensitive comparison for string arrays (enum/text fields)
                        // This ensures "male" matches "Male", "MALE", etc.
                        if ($allStrings) {
                            $query->where(function($q) use ($column, $value) {
                                foreach ($value as $val) {
                                    $q->orWhereRaw("LOWER({$column}) = LOWER(?)", [trim($val)]);
                                }
                            });
                        } else {
                            // Standard whereIn for numeric values or foreign_key IDs
                            $query->whereIn($column, $value);
                        }
                    }
                }
                // For employee name filtering (full_name column), use LIKE for partial matching
                elseif (strpos($column, '.full_name') !== false && is_string($value)) {
                    $formattedColumn = $this->formatColumnForSql($column);
                    Log::info('Applying employee full_name LIKE filter', [
                        'column' => $column,
                        'formatted_column' => $formattedColumn,
                        'value' => $value
                    ]);
                    $query->whereRaw("LOWER(TRIM({$formattedColumn})) LIKE LOWER(?)", ['%' . trim($value) . '%']);
                }
                // For string values on CONCAT columns (full name), use LIKE
                elseif (strpos($column, 'CONCAT') !== false && is_string($value)) {
                    $query->whereRaw("{$column} LIKE ?", ['%' . trim($value) . '%']);
                }
                // For FK label columns with single string values, use EXACT match (case-insensitive) for equals operator
                elseif ($isFkLabelColumn && is_string($value) && !is_numeric(trim($value))) {
                    // Ensure column is properly formatted for SQL (wrap table.column in backticks if needed)
                    $formattedColumn = $this->formatColumnForSql($column);
                    Log::info('Applying FK label column EXACT filter for single value (equals operator)', [
                        'column' => $column,
                        'formatted_column' => $formattedColumn,
                        'value' => $value,
                        'is_fk_label_column' => $isFkLabelColumn
                    ]);
                    $query->whereRaw("LOWER(TRIM({$formattedColumn})) = LOWER(TRIM(?))", [trim($value)]);
                }
                // For string single values (not numeric), use case-insensitive comparison
                // This ensures "male" matches "Male", "MALE", etc.
                elseif (is_string($value) && !is_numeric(trim($value))) {
                    $query->whereRaw("LOWER({$column}) = LOWER(?)", [trim($value)]);
                }
                // Otherwise use regular where (for numeric, date, etc.)
                else {
                    $query->where($column, '=', $value);
                }
                break;

            case 'not_equals':
            case '!=':
            case '<>':
                // For date/datetime fields, use whereDate; otherwise use regular where
                if ($fieldType === 'date' || $fieldType === 'datetime') {
                    $query->whereDate($column, '<>', $value);
                } else {
                    $query->where($column, '<>', $value);
                }
                break;

            case 'greater_than':
            case '>':
                $query->where($column, '>', $value);
                break;

            case 'less_than':
            case '<':
                $query->where($column, '<', $value);
                break;

            case 'greater_or_equal':
            case '>=':
                $query->where($column, '>=', $value);
                break;

            case 'less_or_equal':
            case '<=':
                $query->where($column, '<=', $value);
                break;

            case 'in':
                if (!is_array($value)) $value = [$value];
                $query->whereIn($column, $value);
                break;

            case 'not_in':
                if (!is_array($value)) $value = [$value];
                $query->whereNotIn($column, $value);
                break;

            case 'between':
                if (is_array($value) && count($value) === 2) {
                    // For date/datetime fields, use date range; otherwise use regular range
                    if ($fieldType === 'date' || $fieldType === 'datetime') {
                        $query->whereBetween($column, [
                            Carbon::parse($value[0])->startOfDay(),
                            Carbon::parse($value[1])->endOfDay()
                        ]);
                    } else {
                        $query->whereBetween($column, [$value[0], $value[1]]);
                    }
                }
                break;

            case 'not_between':
                if (is_array($value) && count($value) === 2) {
                    // For date/datetime fields, use date range; otherwise use regular range
                    if ($fieldType === 'date' || $fieldType === 'datetime') {
                        $query->whereNotBetween($column, [
                            Carbon::parse($value[0])->startOfDay(),
                            Carbon::parse($value[1])->endOfDay()
                        ]);
                    } else {
                        $query->whereNotBetween($column, [$value[0], $value[1]]);
                    }
                }
                break;

            case 'is_null':
                $query->whereNull($column);
                break;

            case 'is_not_null':
                $query->whereNotNull($column);
                break;

            case 'is_empty':
                // Check for NULL or empty string
                $query->where(function($q) use ($column) {
                    $q->whereNull($column)
                      ->orWhere($column, '=', '');
                });
                break;

            case 'is_not_empty':
                // Check for NOT NULL and NOT empty string
                $query->where(function($q) use ($column) {
                    $q->whereNotNull($column)
                      ->where($column, '!=', '');
                });
                break;

            case 'on':
            case 'date_equals':
                $query->whereDate($column, '=', $value);
                break;

            case 'before':
            case 'date_before':
                $query->whereDate($column, '<', $value);
                break;

            case 'after':
            case 'date_after':
                $query->whereDate($column, '>', $value);
                break;

            case 'date_between':
                if (is_array($value) && count($value) === 2) {
                    $query->whereBetween($column, [
                        Carbon::parse($value[0])->startOfDay(),
                        Carbon::parse($value[1])->endOfDay()
                    ]);
                }
                break;

            case 'date_not_equals':
                $query->whereDate($column, '<>', $value);
                break;

            case 'date_not_between':
                if (is_array($value) && count($value) === 2) {
                    $query->whereNotBetween($column, [
                        Carbon::parse($value[0])->startOfDay(),
                        Carbon::parse($value[1])->endOfDay()
                    ]);
                }
                break;

            case 'today':
                // For regular date filtering, use full date comparison
                $today = Carbon::today();
                $query->whereDate($column, '=', $today);
                break;

            case 'yesterday':
                $yesterday = Carbon::yesterday();
                $query->whereDate($column, '=', $yesterday);
                break;

            case 'tomorrow':
                $tomorrow = Carbon::tomorrow();
                $query->whereDate($column, '=', $tomorrow);
                break;

            case 'this_week':
                // Compare only day and month (not year, not time) for week range
                $this->applyWeekFilter($query, $column, 0);
                break;

            case 'last_week':
                $this->applyWeekFilter($query, $column, -1);
                break;

            case 'next_week':
                $this->applyWeekFilter($query, $column, 1);
                break;

            case 'this_month':
                // Compare only month (not year, not day, not time)
                $now = Carbon::now();
                $query->whereRaw("MONTH({$column}) = ?", [$now->month]);
                break;

            case 'last_month':
                $lastMonth = Carbon::now()->subMonth();
                $query->whereRaw("MONTH({$column}) = ?", [$lastMonth->month]);
                break;

            case 'next_month':
                $nextMonth = Carbon::now()->addMonth();
                $query->whereRaw("MONTH({$column}) = ?", [$nextMonth->month]);
                break;

            case 'this_quarter':
                $startOfQuarter = Carbon::now()->startOfQuarter();
                $endOfQuarter = Carbon::now()->endOfQuarter();
                $query->whereBetween($column, [$startOfQuarter->startOfDay(), $endOfQuarter->endOfDay()]);
                break;

            case 'last_quarter':
                $startOfLastQuarter = Carbon::now()->subQuarter()->startOfQuarter();
                $endOfLastQuarter = Carbon::now()->subQuarter()->endOfQuarter();
                $query->whereBetween($column, [$startOfLastQuarter->startOfDay(), $endOfLastQuarter->endOfDay()]);
                break;

            case 'next_quarter':
                $startOfNextQuarter = Carbon::now()->addQuarter()->startOfQuarter();
                $endOfNextQuarter = Carbon::now()->addQuarter()->endOfQuarter();
                $query->whereBetween($column, [$startOfNextQuarter->startOfDay(), $endOfNextQuarter->endOfDay()]);
                break;

            case 'this_year':
                // Compare only year (not month, not day, not time)
                $now = Carbon::now();
                $query->whereRaw("YEAR({$column}) = ?", [$now->year]);
                break;

            case 'last_year':
                $lastYear = Carbon::now()->subYear();
                $query->whereRaw("YEAR({$column}) = ?", [$lastYear->year]);
                break;

            case 'this_month_joining':
                // Compare month AND year - for new joinings this month this year
                $now = Carbon::now();
                $query->whereRaw("MONTH({$column}) = ? AND YEAR({$column}) = ?", [
                    $now->month,
                    $now->year
                ]);
                break;

            case 'this_month_anniversary':
                // Compare month but exclude current year - for work anniversaries
                $now = Carbon::now();
                $query->whereRaw("MONTH({$column}) = ? AND YEAR({$column}) < ?", [
                    $now->month,
                    $now->year
                ]);
                break;

            default:
                // Log unexpected operator but don't break the query
                Log::warning("Unknown filter operator: $operator", [
                    'column' => $column,
                    'value' => $value,
                    'type' => $fieldType
                ]);
                break;
        }
    }


    // helper function to map field type to UI type - FULLY DYNAMIC
    private function getUiType($field): string
    {
        // Priority 1: Use ui_component from field type relationship (database-driven)
        if ($field instanceof SystemMetaData && $field->fieldType?->ui_component) {
            return $field->fieldType->ui_component;
        }
       
        // Priority 2: Try to get from SystemFieldType table by type name
        $fieldTypeName = is_string($field)
            ? $field
            : ($field->field_type_name ?? $field->field_type ?? null);
       
        if ($fieldTypeName) {
            $fieldType = Cache::remember("field_type_ui_{$fieldTypeName}", 3600, function () use ($fieldTypeName) {
                return \App\Models\SystemMetaDataModels\SystemFieldType::where('type_name', $fieldTypeName)
                    ->where('is_active', true)
                    ->first();
            });
           
            if ($fieldType && $fieldType->ui_component) {
                return $fieldType->ui_component;
            }
        }
       
        // Priority 3: Default fallback (only if database has no ui_component configured)
        Log::debug('UI type not found in database, using text fallback', [
            'field_type' => $fieldTypeName
        ]);
       
        return 'text';
    }

    /**
     * Generate lookup API URL for foreign key fields - FULLY DYNAMIC
     * Reads from database metadata only - no fallback inference
     *
     * @param  SystemMetaData|string  $field
     * @return string|null
     */
    private function getLookupApiUrl($field): ?string
    {
        // If passed a SystemMetaData object, use its lookup_api_endpoint directly
        if ($field instanceof SystemMetaData) {
            if ($field->lookup_api_endpoint) {
                return $field->lookup_api_endpoint;
            }
            $tableName = $field->fk_table;
        } else {
            $tableName = $field;
        }
       
        if (!$tableName) {
            return null;
        }

        try {
            // Try to get from any metadata that references this FK table
            $metadata = Cache::remember("lookup_api_{$tableName}", 3600, function () use ($tableName) {
                return SystemMetaData::where('fk_table', $tableName)
                    ->whereNotNull('lookup_api_endpoint')
                    ->first();
            });
           
            if ($metadata && $metadata->lookup_api_endpoint) {
                return $metadata->lookup_api_endpoint;
            }
        } catch (\Exception $e) {
            Log::debug('Could not query lookup_api_endpoint', [
                'table' => $tableName,
                'error' => $e->getMessage()
            ]);
        }

        // No fallback - return null if not configured in database
        Log::warning('Lookup API endpoint not configured for FK table', [
            'fk_table' => $tableName,
            'hint' => 'Add lookup_api_endpoint to system_filter_metadata for this FK'
        ]);
       
        return null;
    }

    /**
     * Get enum options for enum fields - FULLY DYNAMIC
     * Reads from database metadata instead of hardcoded mappings
     *
     * @param  string  $fieldKey
     * @param  string  $columnName
     * @return array|null
     */
    // helper function to get enum options
    private function getEnumOptions($fieldKey, $columnName)
    {
        try {
            // Get from metadata (database-driven)
            $metadata = SystemMetaData::where('field_key', $fieldKey)
                ->orWhere('column_name', $columnName)
                ->whereNotNull('enum_options')
                ->first();
           
            if ($metadata && isset($metadata->enum_options) && $metadata->enum_options) {
                // Already in correct format [['value' => 'X', 'label' => 'X'], ...]
                return $metadata->enum_options;
            }
        } catch (\Exception $e) {
            // Column might not exist yet if migration not run
            Log::debug('Could not query enum_options, returning null', [
                'field_key' => $fieldKey,
                'column_name' => $columnName,
                'error' => $e->getMessage()
            ]);
        }

        return null;
    }
}

