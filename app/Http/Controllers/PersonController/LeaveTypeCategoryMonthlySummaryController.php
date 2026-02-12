<?php

namespace App\Http\Controllers\PersonController;

use App\Models\PersonModel\OrganizationPersonLeaveCategoryMonthlySummaries;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class LeaveTypeCategoryMonthlySummaryController extends Controller
{
    /**
     * Get leave category monthly summaries for an organization
     */
    public function getLeaveCategoryMonthlySummary(Request $request, $org_id)
    {
        try {
            if (!$org_id) {
                return response()->json(['error' => 'organization_id is required'], 422);
            }

            $request->merge(['organization_id' => $org_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            // Get person_type_id from request (1 for employees, 2+ for interns)
            $personTypeId = $request->input('person_type_id', 1); // Default to employees
            
            // Mode 1: Simplified format with person name and code
            if ($request->input('mode') == 1) {
                $summaries = OrganizationPersonLeaveCategoryMonthlySummaries::with([
                    'organizationPerson.Person',
                    'leaveCategory'
                ])
                    ->where('organization_id', $org_id)
                    ->whereHas('organizationPerson', function($q) use ($personTypeId) {
                        $q->where('person_type_id', $personTypeId);
                    })
                    ->get();

                if ($summaries->isEmpty()) {
                    return response()->json([
                        'message' => 'Leave category summary not found.'
                    ], 404);
                }

                $mappedSummaries = $summaries->map(function ($summary) {
                    $person = $summary->organizationPerson?->Person;
                    $orgPerson = $summary->organizationPerson;
                    
                    $firstName = $person->first_name ?? '';
                    $middleName = $person->middle_name ?? '';
                    $lastName = $person->last_name ?? '';
                    $personName = trim($firstName . ' ' . $middleName . ' ' . $lastName);
                    $personCode = $orgPerson->person_code ?? '';

                    return [
                        'person_name' => $personName,
                        'person_code' => $personCode,
                        'leave_category_name' => $summary->leaveCategory?->leave_category_name ?? '',
                        'year' => $summary->year ?? '',
                        'month' => $summary->month ?? '',
                        'total_leaves' => $summary->total_leaves ?? 0,
                        'approved_leaves' => $summary->approved_leaves ?? 0,
                        'unapproved_leaves' => $summary->unapproved_leaves ?? 0,
                        'rejected_leaves' => $summary->rejected_leaves ?? 0,
                    ];
                });

                return response()->json($mappedSummaries);
            }

            // Get person_type_id from request (1 for employees, 2+ for interns)
            $personTypeId = $request->input('person_type_id', 1); // Default to employees
            
            // Default: Full format with all details
            $summaries = OrganizationPersonLeaveCategoryMonthlySummaries::with([
                'organizationPerson.Person',
                'leaveCategory'
            ])
                ->where('organization_id', $org_id)
                ->whereHas('organizationPerson', function($q) use ($personTypeId) {
                    $q->where('person_type_id', $personTypeId);
                })
                ->get()
                ->map(function ($summary) {
                    $person = $summary->organizationPerson?->Person;
                    $orgPerson = $summary->organizationPerson;                 
                    $firstName = $person->first_name ?? '';
                    $middleName = $person->middle_name ?? '';
                    $lastName = $person->last_name ?? '';
                    $personName = trim($firstName . ' ' . $middleName . ' ' . $lastName);
                    $personCode = $orgPerson->person_code ?? null;
                    return [
                        'organization_person_leave_category_monthly_summary_id' => $summary->organization_person_leave_category_monthly_summary_id,
                        'organization_person_id' => $summary->organization_person_id,
                        'organization_id' => $summary->organization_id,
                        'organization_entity_id' => $summary->organization_entity_id,
                        'person_code' => $personCode,
                        'person_name' => $personName,
                        'organization_leave_category_id' => $summary->organization_leave_category_id,
                        'leave_category_name' => $summary->leaveCategory?->leave_category_name ?? '',
                        'leave_category_code' => $summary->leaveCategory?->leave_category_code ?? '',
                        'year' => $summary->year,
                        'month' => $summary->month,
                        'total_leaves' => $summary->total_leaves ?? 0,
                        'approved_leaves' => $summary->approved_leaves ?? 0,
                        'unapproved_leaves' => $summary->unapproved_leaves ?? 0,
                        'rejected_leaves' => $summary->rejected_leaves ?? 0,
                    ];
                });

            return response()->json([
                'message' => 'OK',
                'leave_category_summaries' => $summaries
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get leave category monthly summary for a specific person
     */
    public function getPersonLeaveCategorySummary(Request $request, $org_id, $person_id)
    {
        try {
            if (!$org_id || !$person_id) {
                return response()->json([
                    'error' => 'organization_id and organization_person_id are required'
                ], 422);
            }

            $request->merge([
                'organization_id' => $org_id,
                'organization_person_id' => $person_id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_person_id' => 'required|integer|exists:organization_persons,organization_person_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $summaries = OrganizationPersonLeaveCategoryMonthlySummaries::with([
                'organizationPerson.Person',
                'leaveCategory'
            ])
                ->where('organization_id', $org_id)
                ->where('organization_person_id', $person_id)
                ->get()
                ->map(function ($summary) {
                    $person = $summary->organizationPerson?->Person;
                    $orgPerson = $summary->organizationPerson;
                    
                    $firstName = $person->first_name ?? '';
                    $middleName = $person->middle_name ?? '';
                    $lastName = $person->last_name ?? '';
                    $personName = trim($firstName . ' ' . $middleName . ' ' . $lastName);
                    $personCode = $orgPerson->person_code ?? null;

                    return [
                        'organization_person_leave_category_monthly_summary_id' => $summary->organization_person_leave_category_monthly_summary_id,
                        'organization_person_id' => $summary->organization_person_id,
                        'person_code' => $personCode,
                        'person_name' => $personName,
                        'organization_leave_category_id' => $summary->organization_leave_category_id,
                        'leave_category_name' => $summary->leaveCategory?->leave_category_name ?? '',
                        'leave_category_code' => $summary->leaveCategory?->leave_category_code ?? '',
                        'year' => $summary->year,
                        'month' => $summary->month,
                        'total_leaves' => $summary->total_leaves ?? 0,
                        'approved_leaves' => $summary->approved_leaves ?? 0,
                        'unapproved_leaves' => $summary->unapproved_leaves ?? 0,
                        'rejected_leaves' => $summary->rejected_leaves ?? 0,
                    ];
                });

            return response()->json([
                'message' => 'OK',
                'leave_category_summaries' => $summaries
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}

