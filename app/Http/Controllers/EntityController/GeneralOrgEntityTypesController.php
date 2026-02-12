<?php

namespace App\Http\Controllers\EntityController;
use App\Models\EntityModels\GeneralOrganizationEntityTypes;
use Illuminate\Support\Facades\Validator;
use Illuminate\Database\QueryException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class GeneralOrgEntityTypesController extends Controller
{
    
    public function index(Request $request)
    {
        try { 
            $entitytype = GeneralOrganizationEntityTypes::all();
            return response()->json([
                'message'=>'General Entity Types Types',
                'GenEntityType' => $entitytype
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }

    }

    public function store(Request $request)
    {
        try {
            // Validate inputs
            $validator = Validator::make($request->all(), [
                 'organization_entity_type_name' => 'required|string|max:60',
                 'parent_organization_entity_type_id' => 'required|integer|exists:organizations,organization_id',
                 'description' => 'required|string|max:10',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $data = $request->all();
            $entitytype = GeneralOrganizationEntityTypes::create(array_merge($data));
            return response()->json([
                'message' => 'Added SuccessFully.',
                'GenEntityType' => $entitytype
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
 
    public function show(Request $request, $type_id)
    {
        try {
            $request->merge(['general_organization_entity_type_id' =>$type_id]);
            $validator = Validator::make($request->all(), [
                'general_organization_entity_type_id' => 'required|integer|exists:general_organization_entity_types,general_organization_entity_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $registrationtype = GeneralOrganizationEntityTypes::find($type_id);
            return response()->json([
                'message'=>"General Business Registration Type",
                'GenEntityType' => $registrationtype
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request,$type_id)
    {
        try {
            $request->merge([
                'general_organization_entity_type_id' => $type_id
            ]);
            $rules = [
                'general_organization_entity_type_id' => 'required|integer|exists:general_organization_entity_types,general_organization_entity_type_id',
                'organization_entity_type_name' => 'sometimes|string|max:60',
                'parent_organization_entity_type_id' => 'required|integer|exists:organizations,organization_id',
                'description' => 'sometimes|string|max:255',
            ];

            // Run validation
            $validator = Validator::make($request->all(), $rules);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
        
            // Find the location
            $registrationType = GeneralOrganizationEntityTypes::find($type_id);
            $registrationType->update($request->only([
               'organization_entity_type_name',
                'description',
            ]));

            return response()->json([
                'message' => 'General  Entity Type updated successfully.',
                'GenEntityType' => $registrationType
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function destroy(Request $request, $type_id)
    {
        try {
            // Merge route parameters into request for validation
            $request->merge([
              'general_organization_entity_type_id' => $type_id
            ]);
            $validator = Validator::make($request->all(), [
                'general_organization_entity_type_id' => 'required|integer|exists:general_organization_entity_typess,general_organization_entity_type_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }        
            $businessRegsitrationType = GeneralOrganizationEntityTypes::find($type_id);
            $businessRegsitrationType->delete();
    
            return response()->json([
                'message' => 'General Entity Types Deleted Successfully.'
            ], 200);
    
        } catch (QueryException $e) {
            // Foreign key constraint violation
            if ($e->getCode() === '23000' && str_contains($e->getMessage(), '1451')) {
                return response()->json([
                    'error' => 'Cannot delete this because it is linked to organization records.'
                ], 409); // 409 Conflict
            }
            return response()->json([
                'error' => 'A database error occurred.',
                'details' => $e->getMessage()
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
