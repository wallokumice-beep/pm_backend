<?php

namespace App\Http\Controllers\EMSControllers;

use App\Http\Controllers\Controller;
use App\Models\EMSModels\Lead;
use App\Models\EMSModels\LeadSource;
use App\Models\EMSModels\LeadStage;
use App\Models\EMSModels\Student;
use App\Models\EMSModels\TrainingProgram;
use App\Models\GeneralModel\GeneralCities;
use App\Models\GeneralModel\GeneralCountry;
use App\Models\GeneralModel\GeneralState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class LeadsController extends Controller
{

    public function index(Request $request)
    {

        try {
            $perPage = $request->get('per_page', 10); // Keep as string for "all" comparison
            $page = (int) $request->get('page', 1);
            $search = $request->get('search');
            $organizationId = $request->get('organization_id');

            $query = Lead::with('country', 'state', 'city', 'leadSource', 'leadStage', 'trainingProgram' , 'trainingProgramCategory');

            // Filter by organization_id
            if (!empty($organizationId)) {
                $query->where('organization_id', $organizationId);
            }

            // Search filter
            if (!empty($search)) {
                $query->where(function ($q) use ($search) {
                    $q->where('person_full_name', 'like', '%' . $search . '%')
                        ->orWhere('email', 'like', '%' . $search . '%');
                });
            }

            // Handle pagination or return all
            $lead = ($perPage === 'all')
                ? $query->get()
                : $query->paginate((int) $perPage, ['*'], 'page', $page);

            return response()->json(data: [
                'message' => 'Lead fetched successfully',
                'data' => $lead
            ]);
        } catch (\Exception $e) {
            return $e;
            \Log::error('Error fetching Lead: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to fetch Lead'], 500);
        }

    }


    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'organization_id' => 'required|integer|exists:organizations,organization_id',
            'organization_entity_id' => 'sometimes|nullable|integer|exists:organization_entities,organization_entity_id',
            'lead_source_id' => 'sometimes|nullable|integer|exists:organization_ems_lead_sources,organization_ems_lead_source_id',
            'country_id' => 'sometimes|nullable|integer|exists:general_countries,general_country_id',
            'state_id' => 'sometimes|nullable|integer|exists:general_states,general_state_id',
            'city_id' => 'sometimes|nullable|integer|exists:general_cities,general_city_id',
            'training_program_id' => 'sometimes|nullable|integer|exists:organization_ems_training_programs,organization_ems_training_program_id',
            'training_program_category_id' => 'sometimes|nullable|integer|exists:organization_ems_training_program_categories,organization_ems_training_program_category_id',

            // 'lead_stage_id' => 'sometimes|nullable|integer|exists:organization_ems_lead_stages,organization_ems_lead_stage_id',

            'lead_datetime' => 'required|date_format:Y-m-d H:i:s',
            'person_full_name' => 'required|string|max:150',
            'email' => 'nullable|email|max:100',
            'phone' => 'nullable|string|max:20',
            'alternate_phone' => 'nullable|string|max:20',
            'interested_program_remarks' => 'nullable|string|max:150',
            'remarks' => 'nullable|string',
            // 'is_spam' => 'sometimes|boolean',
            // 'lead_status' => 'boolean',
            'spam_reason' => 'nullable|string|max:255',
        ], [
            'organization_id.required' => 'Organization ID is required.',
            'organization_entity_id.required' => 'Organization entity is required.',
            'lead_datetime.required' => 'Lead datetime is required.',
            'person_full_name.required' => 'Full name of the lead is required.',
        ]);


        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {

            // ✅ Fetch the default "New Lead" stage
            $defaultLeadStage = LeadStage::where('lead_stage_name', 'New Lead')->first();
            $data = $request->all();

            // Optional safety check: if not found, throw an exception
            if (!$defaultLeadStage) {
                $data['lead_stage_id'] = null;
            } else {
                // ✅ Merge lead_stage_id into the request data
                $data['lead_stage_id'] = $defaultLeadStage->organization_ems_lead_stage_id;
            }


            // ✅ Create the lead with the default stage
            $lead = Lead::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Lead created successfully.',
                'data' => $lead,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create lead.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function storeV2(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'organization_id' => 'required|integer|exists:organizations,organization_id',
            'country' => 'sometimes|nullable|string',
            'city' => 'sometimes|nullable|string',
            'training_program_code' => 'sometimes|nullable|string',

            'name' => 'required|string|max:150',
            'email' => 'required|email|max:100',
            'phone' => 'required|string|max:20',

            'remarks' => 'nullable|string'
        ]);


        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            
            $country = GeneralCountry::where('country_name', $request->country)->first();
            $city = GeneralCities::where('city_name', $request->city)->first();
            $state = GeneralState::where('state_name', $request->city)->first();
            $defaultLeadSource = LeadSource::where('lead_source_name', 'Website Enquiry')->first();
            $defaultLeadStage = LeadStage::where('lead_stage_name', 'New Lead')->first();
            $trainingProgram = TrainingProgram::where('training_program_code', $request->training_program_code)->first();

            $data = $request->all();

            // Optional safety check: if not found, throw an exception
            if (!$defaultLeadStage) {
                $data['lead_stage_id'] = null;
            } else {
                // ✅ Merge lead_stage_id into the request data
                $data['lead_stage_id'] = $defaultLeadStage->organization_ems_lead_stage_id;
            }

            // Optional safety check: if not found, throw an exception
            if (!$defaultLeadSource) {
                $data['lead_source_id'] = null;
            } else {
                // ✅ Merge lead_source_id into the request data
                $data['lead_source_id'] = $defaultLeadSource->organization_ems_lead_source_id;
            }

            // Optional safety check: if not found, throw an exception
            if (!$trainingProgram) {
                $data['training_program_id'] = null;
                $data['training_program_category_id'] = null;
            } else {
                if(!isset($request->training_program_code) || $request->training_program_code == ''){
                    
                    $data['training_program_id'] = null;
                    $data['training_program_category_id'] = null;
                } else {
                // ✅ Merge training_program_id into the request data
                $data['training_program_id'] = $trainingProgram->organization_ems_training_program_id;
                $data['training_program_category_id'] = $trainingProgram->organization_ems_training_program_category_id;
                    
                }
            }

            // Optional safety check: if not found, throw an exception
            if (!$country) {
                $data['country_id'] = null;
            } else {
                // ✅ Merge country_id into the request data
                $data['country_id'] = $country->general_country_id;
            }
            // Optional safety check: if not found, throw an exception
            if (!$city) {
                $data['city_id'] = null;
            } else {
                // ✅ Merge city_id into the request data
                $data['city_id'] = $city->general_city_id;
            }
            if (!$state) {
                $data['state_id'] = null;
            } else {
                // ✅ Merge state_id into the request data
                $data['state_id'] = $state->general_state_id;
            }

            $data['lead_datetime'] = now('Asia/Kolkata')->format('Y-m-d H:i:s');

            $data["person_full_name"] = $request->name;
            $data["email"] = $request->email ?? null;
            $data["phone"] = $request->phone ?? null;
            $data["remarks"] = $request->remarks ?? null;

            // ✅ Create the lead with the default stage
            $lead = Lead::create($data);

            return response()->json([
                'success' => true,
                'message' => 'Lead created successfully.',
                'data' => $lead,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create lead.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    public function show($id)
    {
        try {
            $lead = Lead::with('country', 'state', 'city', 'leadSource', 'leadStage', 'trainingProgram')->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $lead,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'lead not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error fetching lead.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    public function update(Request $request, $id)
    {
        try {
            $lead = Lead::find($id);

            if (!$lead) {
                return response()->json([
                    'success' => false,
                    'message' => 'Lead not found.',
                ], 404);
            }

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_entity_id' => 'sometimes|nullable|integer|exists:organization_entities,organization_entity_id',

                'lead_datetime' => 'required|date_format:Y-m-d H:i:s',

                'lead_source_id' => 'sometimes|nullable|integer|exists:organization_ems_lead_sources,organization_ems_lead_source_id',
                'person_full_name' => 'required|string|max:150',

                'email' => [
                    'nullable',
                    'email',
                    'max:100',
                    Rule::unique('organization_ems_leads')->ignore($lead->organization_ems_lead_id, 'organization_ems_lead_id')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'phone' => [
                    'nullable',
                    'string',
                    'max:20',
                    Rule::unique('organization_ems_leads')->ignore($lead->organization_ems_lead_id, 'organization_ems_lead_id')
                        ->where(function ($query) use ($request) {
                            return $query->where('organization_id', $request->organization_id);
                        }),
                ],
                'alternate_phone' => 'nullable|string|max:20',

                'country_id' => 'sometimes|nullable|integer|exists:general_countries,general_country_id',
                'state_id' => 'sometimes|nullable|integer|exists:general_states,general_state_id',
                'city_id' => 'sometimes|nullable|integer|exists:general_cities,general_city_id',

                'training_program_id' => 'sometimes|nullable|integer|exists:organization_ems_training_programs,organization_ems_training_program_id',
                'training_program_category_id' => 'sometimes|nullable|integer|exists:organization_ems_training_program_categories,organization_ems_training_program_category_id',

                'interested_program_remarks' => 'nullable|string|max:150',

                'remarks' => 'nullable|string',
                'lead_stage_id' => 'sometimes|nullable|integer|exists:organization_ems_lead_stages,organization_ems_lead_stage_id',

                'is_spam' => 'boolean',
                // 'lead_status' => 'boolean',
                'spam_reason' => 'nullable|string|max:255',
            ], [
                'organization_id.required' => 'Organization ID is required.',
                'organization_entity_id.required' => 'Organization entity is required.',
                'lead_datetime.required' => 'Lead datetime is required.',
                'person_full_name.required' => 'Full name of the lead is required.',
                'email.unique' => 'This email already exists for the selected organization.',
                'phone.unique' => 'This phone already exists for the selected organization.',
            ]);


            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors(),
                ], 422);
            }

            $lead->update($request->all());

            return response()->json([
                'success' => true,
                'message' => 'Lead updated successfully.',
                'data' => $lead,
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Lead not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update Student Fee.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    public function destroy($id)
    {
        try {
            $lead = Lead::findOrFail($id);
            $lead->delete();

            return response()->json([
                'success' => true,
                'message' => 'Lead deleted successfully.',
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Lead not found.',
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete Lead.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

}
