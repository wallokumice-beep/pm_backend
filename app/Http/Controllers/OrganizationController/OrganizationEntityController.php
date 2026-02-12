<?php

namespace App\Http\Controllers\OrganizationController;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationEntities;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OrganizationEntityController extends Controller
{


    public function index(Request $request, $org_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'message' => 'unauthorized'
                ], 401);
            }

            $request->merge(['organization_id' => $org_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $entity = OrganizationEntities::with('Location', 'EntityType','Industry')->where('organization_id', $org_id)->get();

            return response()->json([
                'message' => 'All Organization Entities',
                'entity' => $entity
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
                'general_organization_entity_type_id' => 'nullable|integer|exists:general_organization_entity_types,general_organization_entity_type_id',
                'organization_location_id' => 'nullable|integer|exists:organization_locations,organization_location_id',
                'general_industry_id' => 'nullable|integer|exists:general_industries,general_industry_id',
                'entity_name' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:1000',
                    Rule::unique('organization_entities', 'entity_name')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),



                ],
                'entity_code' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:1000',
                    Rule::unique('organization_entities', 'entity_code')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),



                ],
                'parent_entity_id' => 'nullable'
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $entity = OrganizationEntities::create($request->all());



            //   increse the count of that orgqanization entity also 

            Organization::where('organization_id', $org_id)->increment('entities');

            return response()->json([
                'message' => 'Organization Department Added SuccessFully.',
                'entities' => $entity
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
    public function show(Request $request, $org_id, $entity_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_entity_id' => $entity_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'required|integer|exists:organization_entities,organization_entity_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $entity = OrganizationEntities::find($entity_id);
            return response()->json([
                'message' => 'Organization Entity Found',
                'entity' => $entity
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    // update the orgaization 
    public function update(Request $request, $org_id, $entity_id)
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
                'organization_entity_id' => $entity_id,

            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'required|integer|exists:organization_entities,organization_entity_id',
                'general_industry_id' => 'nullable|integer|exists:general_industries,general_industry_id',
                'general_organization_entity_type_id' => 'nullable|integer|exists:general_organization_entity_types,general_organization_entity_type_id',
                'organization_location_id' => 'nullable|integer|exists:organization_locations,organization_location_id',
                'entity_name' => [
                    'nullable',
                    'string',
                    'max:255',
                    Rule::unique('organization_entities', 'entity_name')
                        ->ignore($entity_id, 'organization_entity_id')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],
                'entity_code' => [
                    'nullable',
                    'string',
                    'max:100',
                    Rule::unique('organization_entities', 'entity_code')
                        ->ignore($entity_id, 'organization_entity_id')
                        ->where(function ($query) use ($org_id) {
                            return $query->where('organization_id', $org_id);
                        }),
                ],

            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $entity = OrganizationEntities::find($entity_id);
            $entity->update($request->only([
                'entity_short_name',
                'entity_name',
                'organization_location_id',
                'general_organization_entity_type_id',
                'general_industry_id'
            ]));

            return response()->json([
                'message' => 'Entity  updated successfully.',
                'entity' => $entity
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function destroy(Request $request, $org_id, $entity_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_entity_id' => $entity_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'required|integer|exists:organization_entities,organization_entity_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $entity = OrganizationEntities::find($entity_id);
            $entity->delete();

               Organization::where('organization_id', $org_id)->decrement('entities');
            return response()->json([
                'message' => 'Entity Deleted Successfully'
            ]);
        } catch (\Exception $e) {

            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

}
