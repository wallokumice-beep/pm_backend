<?php

namespace App\Http\Controllers\SkillsController;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\SkillModels\SkillCategory;
use App\Models\SkillModels\Skills;
use App\Models\SkillModels\SkillSubCategory;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SkillCategoryController extends Controller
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
                $funrole = SkillCategory::where('organization_id', $org_id)->get();

                if ($funrole->isEmpty()) {
                    return response()->json([
                        'message' => 'Skill category not found.'
                    ], 404);
                }
                $mappedfunrole = $funrole->map(function ($dep) {
                    return [
                        'skill_category_name' => $dep->skill_category_name ?? '',
                        'skill_category_short_name' => $dep->skill_category_short_name ?? '',
                        'description' => $dep->description ?? '',
                    ];
                });
                return response()->json($mappedfunrole);
            }

            $query = SkillCategory::where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('skill_category_name', 'like', "%{$search}%");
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

                'skill_category_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = SkillCategory::where('organization_id', $org_id)
                            ->where('skill_category_name', $value)
                            ->exists();

                        if ($exists) {
                            $fail('category name already exists.');
                        }
                    }
                ],


                'skill_category_short_name' => [
                    'required',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id) {
                        $exists = SkillCategory::where('organization_id', $org_id)
                            ->where('skill_category_short_name', $value)
                            ->exists();

                        if ($exists) {
                            $fail('category short name already exists.');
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
            $functional = SkillCategory::create($data);
            return response()->json([
                'message' => 'Skill Category Record Added Successfully.',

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
            $request->merge(['organization_id' => $org_id, 'organization_skill_category_id' => $id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_category_id' => 'required|integer|exists:organization_skill_categories,organization_skill_category_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $category = SkillCategory::find($id);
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
                'organization_skill_category_id' => $id
            ]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_skill_category_id' => 'required|integer|exists:organization_skill_categories,organization_skill_category_id',
                'skill_category_name' => [
                    'required',
                    'string',
                    'max:255',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = SkillCategory::where('organization_id', $org_id)
                            ->where('skill_category_name', $value)
                            ->where('organization_skill_category_id', '!=', $id)
                            ->exists();

                        if ($exists) {
                            $fail('category name already exists.');
                        }
                    }
                ],
                'skill_category_short_name' => [
                    'required',
                    'string',
                    'max:20',
                    function ($attribute, $value, $fail) use ($org_id, $id) {
                        $exists = SkillCategory::where('organization_id', $org_id)
                            ->where('skill_category_short_name', $value)
                            ->where('organization_skill_category_id', '!=', $id)
                            ->exists();

                        if ($exists) {
                            $fail('category short name already exists.');
                        }
                    }
                ],
                'description' => 'nullable|string',


            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $category = SkillCategory::find($id);
            $category->update(attributes: $request->only([
                'skill_category_short_name',
                'skill_category_name',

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

        $request->merge([
            'organization_id' => $org_id,
            'organization_skill_category_id' => $id
        ]);

        $validator = Validator::make($request->all(), [
            'organization_id' => 'required|integer|exists:organizations,organization_id',
            'organization_skill_category_id' => 'required|integer|exists:organization_skill_categories,organization_skill_category_id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Fetch the category
        $category = SkillCategory::findOrFail($id);

        DB::beginTransaction();

   
        $subcategories = SkillSubCategory::where('organization_id', $org_id)
            ->where('organization_skill_category_id', $id)
            ->get();

        foreach ($subcategories as $sub) {

            Skills::where('organization_id', $org_id)
                ->where('organization_skill_subcategory_id', $sub->organization_skill_subcategory_id)
                ->delete();
        }

        SkillSubCategory::where('organization_id', $org_id)
            ->where('organization_skill_category_id', $id)
            ->delete();
        $category->delete();

        DB::commit();

        return response()->json([
            'message' => 'Skill Category deleted successfully!'
        ], 200);

    } catch (Exception $e) {

        DB::rollBack();

        if ($e instanceof \Illuminate\Database\QueryException && $e->errorInfo[1] == 1451) {
            return response()->json([
                'error' => 'Cannot delete category because it is linked with other records.'
            ], 409);
        }

        return response()->json([
            'error' => 'Failed to delete category.',
            'exception' => $e->getMessage()
        ], 500);
    }
}

}
