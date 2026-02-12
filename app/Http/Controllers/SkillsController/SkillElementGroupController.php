<?php
namespace App\Http\Controllers\SkillsController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\SkillModels\SkillElement;
use App\Models\SkillModels\SkillElementGroup;
use Exception;
use Illuminate\Http\Request;

class SkillElementGroupController extends Controller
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
                $funrole = SkillElementGroup::where('organization_id', $org_id)->get();

                if ($funrole->isEmpty()) {
                    return response()->json([
                        'message' => 'Skill Element group not found.'
                    ], 404);
                }
                $mappedfunrole = $funrole->map(function ($dep) {
                    return [
                        'skill_element_group_name' => $dep->skill_element_group_name  ?? '',
                        'skill_element_group_short_name' => $dep->skill_element_group_short_name ?? '',
                        'description' => $dep->description ?? '',
                    ];
                });
                return response()->json($mappedfunrole);
            }
            $query = SkillElementGroup::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('skill_element_group_name', 'like', "%{$search}%");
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

                'skill_element_group_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = SkillElementGroup::where('organization_id', $org_id)
                            ->where('skill_element_group_name', $value)
                            ->exists();

                        if ($exists) {
                            $fail('element group name already exists.');
                        }
                    }
                ],


                'skill_element_group_short_name' => [
                    'required',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = SkillElementGroup::where('organization_id', $org_id)
                            ->where('skill_element_group_short_name', $value)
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
            SkillElementGroup::create($data);
            return response()->json([
                'message' => 'Skill Element group Added Successfully.',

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
            $request->merge(['organization_id' => $org_id, 'organization_skill_element_group_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_element_group_id' => 'required|integer|exists:organization_skill_element_groups,organization_skill_element_group_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $category = SkillElementGroup::find($id);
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
                'organization_skill_element_group_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_element_group_id' => 'required|integer|exists:organization_skill_element_groups,organization_skill_element_group_id',
                'skill_element_group_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = SkillElementGroup::where('organization_id', $org_id)
                            ->where('skill_element_group_name', $value)
                            ->where('organization_skill_element_group_id', '!=', $id)
                            ->exists();

                        if ($exists) {
                            $fail('skill name already exists.');
                        }
                    }
                ],
                'skill_element_group_short_name' => [
                    'required',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = SkillElementGroup::where('organization_id', $org_id)
                            ->where('skill_element_group_short_name', $value)
                            ->where('organization_skill_element_group_id', '!=', $id)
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
            $category = SkillElementGroup::find($id);
            $category->update(attributes: $request->only([
                'skill_element_group_name',
                'skill_element_group_short_name',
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
        // 1. Check user authorization
        $user = Auth::guard('applicationusers')->user();
        $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

        if (!in_array($org_id, $organizationIds)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        // 2. Validate request
        $request->merge([
            'organization_id' => $org_id,
            'organization_skill_element_group_id' => $id
        ]);

        $validator = Validator::make($request->all(), [
            'organization_id' => 'required|integer|exists:organizations,organization_id',
            'organization_skill_element_group_id' =>
                'required|integer|exists:organization_skill_element_groups,organization_skill_element_group_id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // 3. Find the element group
        $group = SkillElementGroup::find($id);

        if (!$group) {
            return response()->json(['message' => 'Skill Element Group not found'], 404);
        }

        // 4. Delete all related Skill Elements before deleting the group
        SkillElement::where('organization_id', $org_id)
            ->where('organization_skill_element_group_id', $id)
            ->delete();

        // 5. Delete the group
        $group->delete();

        return response()->json([
            'message' => 'Skill Element Group and all related elements deleted successfully!'
        ], 200);

    } catch (Exception $e) {

        // FK constraint: child exists (though we delete children so unlikely)
        if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
            return response()->json([
                'error' => 'Cannot delete Skill Element Group because it is linked with other records.'
            ], 409);
        }

        return response()->json([
            'error' => 'Failed to delete Skill Element Group.',
            'exception' => $e->getMessage()
        ], 500);
    }
}

}
