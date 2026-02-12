<?php

namespace App\Http\Controllers\SkillsController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\SkillModels\Skills;
use Exception;
use Illuminate\Http\Request;

class OrganizationSkillController extends Controller
{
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
                $funrole = Skills::where('organization_id', $org_id)->get();

                if ($funrole->isEmpty()) {
                    return response()->json([
                        'message' => 'Skills not found.'
                    ], 404);
                }
                $mappedfunrole = $funrole->map(function ($dep) {
                    return [
                        'skill_name' => $dep->skill_name ?? '',
                        'skill_short_name' => $dep->skill_short_name ?? '',
                        'description' => $dep->description ?? '',
                    ];
                });
                return response()->json($mappedfunrole);
            }

            $query = Skills::with('SubCategory')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('skill_name', 'like', "%{$search}%");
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
                'organization_skill_subcategory_id' => 'required|integer|exists:organization_skill_subcategories,organization_skill_subcategory_id',

                'skill_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = Skills::where('organization_id', $org_id)
                            ->where('skill_name', $value)
                            ->exists();

                        if ($exists) {
                            $fail('skill name already exists.');
                        }
                    }
                ],


                'skill_short_name' => [
                    'required',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = Skills::where('organization_id', $org_id)
                            ->where('skill_short_name', $value)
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
            $functional = Skills::create($data);
            return response()->json([
                'message' => 'Skill  Record Added Successfully.',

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
            $request->merge(['organization_id' => $org_id, 'organization_skill_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_id' => 'required|integer|exists:organization_skills,organization_skill_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $category = Skills::find($id);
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
                'organization_skill_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_id' => 'required|integer|exists:organization_skills,organization_skill_id',
                'organization_skill_subcategory_id' => 'required|integer|exists:organization_skill_subcategories,organization_skill_subcategory_id',
                'skill_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = Skills::where('organization_id', $org_id)
                            ->where('skill_name', $value)
                            ->where('organization_skill_id', '!=', $id)
                            ->exists();
                        if ($exists) {
                            $fail('skill name already exists.');
                        }
                    }
                ],
                'skill_short_name' => [
                    'required',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = Skills::where('organization_id', $org_id)
                            ->where('skill_short_name', $value)
                            ->where('organization_skill_id', '!=', $id)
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
            $category = Skills::find($id);
            $category->update(attributes: $request->only([
                'skill_name',
                'skill_short_name',
                'organization_skill_subcategory_id',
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
            $request->merge(['organization_id' => $org_id, 'organization_skill_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_id' => 'required|integer|exists:organization_skills,organization_skill_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $category = Skills::find($id);
            $category->delete();
            return response()->json([
                'message' => 'Skill  Deleted SuccessFully !'
            ], 200);
        } catch (Exception $e) {
            if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
                // Foreign key constraint violation
                return response()->json([
                    'error' => 'Cannot delete Skill because it is linked with other records. Please delete dependent records first.'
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
