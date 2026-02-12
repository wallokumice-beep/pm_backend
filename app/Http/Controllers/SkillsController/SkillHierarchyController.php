<?php
namespace App\Http\Controllers\SkillsController;

use App\Http\Controllers\Controller;
use App\Models\SkillModels\SkillCategory;

class SkillHierarchyController extends Controller
{
    public function getSkillHierarchy($organization_id)
    {
        $categories = SkillCategory::with([
            'SkillCategory.skills'
        ])
        ->where('organization_id', $organization_id)
        ->get();

        return response()->json([
            'status' => true,
            'categories' => $categories
        ], 200);
    }
}
