<?php
namespace App\Http\Controllers\SkillsController;
use App\Http\Controllers\Controller;
use App\Models\SkillModels\SkillElementGroup;
class ElementHierarchyController extends Controller
{
    public function getElementHierarchy($organization_id)
    {
        $groups = SkillElementGroup::with([
            'Elements'
        ])
        ->where('organization_id', $organization_id)
        ->get();
        return response()->json([
            'status' => true,
            'groups' => $groups
        ], 200);
    }
}
