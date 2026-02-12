<?php

namespace App\Http\Controllers\InternController;
use App\Models\PersonModel\OrganizationPersonLeaveMonthlySummaries;
use App\Models\PersonModel\OrganizationPersonLeaves;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InternLeaveSummaryController extends Controller
{

    public function getMonthlySummary(Request $request, $org_id)
    {
        if (!$org_id) {
            return response()->json(['error' => 'organization_id is required'], 422);
        }

         if ($request->input('mode') == 1) {
                $summary = OrganizationPersonLeaveMonthlySummaries::with(['organizationPerson.Person'])
                ->where('organization_id', $org_id)
                ->whereHas('organizationPerson', function($q) {
                    $q->where('person_type_id', 2); // Filter for interns only
                })
                ->get();

                if ($summary->isEmpty()) {
                    return response()->json([
                        'message' => 'summary not found.'
                    ], 404);
                }
                $mappedsummary = $summary->map(function ($dep) {


                    $person = $dep->organizationPerson?->Person;
                    $orgPerson = $dep->organizationPerson;
                    
                    $firstName = $person->first_name ?? '';
                    $middleName = $person->middle_name ?? '';
                    $lastName = $person->last_name ?? '';
                    $intern_name = trim($firstName . ' ' . $middleName . ' ' . $lastName);
                    $internCode = $orgPerson->person_code ?? '';



                    return [
                        'intern_name'=>$intern_name,
                        'intern_code' => $internCode,
                        'year' => $dep->year ?? '',
                        'month' => $dep->month ?? '',
                        'total_leave_days' => $dep->total_leave_days ?? '',
                        'approved_leave_days' => $dep->approved_leave_days ?? '',
                        'unapproved_leave_days' => $dep->unapproved_leave_days  ?? '',
                        'casual_leaves' => $dep->casual_leaves  ?? '',
                        'medical_leaves' => $dep->medical_leaves  ?? '',
                        'earned_leaves' => $dep->earned_leaves  ?? '',
                        'compensatory_off_leaves' => $dep->compensatory_off_leaves  ?? '',
                        'leave_without_pay' => $dep->leave_without_pay  ?? '',
                        'leave_with_pay' => $dep->leave_with_pay  ?? '',
                       
                    ];
                });
                return response()->json($mappedsummary);
            }



        // Fetch summaries with intern name
        $summaries = OrganizationPersonLeaveMonthlySummaries::with(['organizationPerson.Person'])
            ->where('organization_id', $org_id)
            ->whereHas('organizationPerson', function($q) {
                $q->where('person_type_id', 2); // Filter for interns only
            })
            ->get()
            ->map(function ($summary) {
                $person = $summary->organizationPerson?->Person;
                $orgPerson = $summary->organizationPerson;
                
                $firstName = $person->first_name ?? '';
                $middleName = $person->middle_name ?? '';
                $lastName = $person->last_name ?? '';
                $internName = trim($firstName . ' ' . $middleName . ' ' . $lastName);
                $internCode = $orgPerson->person_code ?? null;
                
                return [

                     'organization_person_leave_monthly_summary_id' => $summary->organization_person_leave_monthly_summary_id,
                    'organization_person_id' => $summary->organization_person_id,
                    'intern_code' => $internCode,
                    'intern_name' => $internName,
                    'year' => $summary->year,
                    'month' => $summary->month,
                    'total_leave_days' => $summary->total_leave_days,
                    'approved_leave_days' => $summary->approved_leave_days,
                    'unapproved_leave_days' => $summary->unapproved_leave_days,
                     'casual_leaves' => $summary->casual_leaves,
                    'medical_leaves' => $summary->medical_leaves,
                    'earned_leaves' => $summary->earned_leaves,
                    'compensatory_off_leaves' => $summary->compensatory_off_leaves,
                    'leave_without_pay' => $summary->leave_without_pay,
                    'leave_with_pay' => $summary->leave_with_pay,
                ];
            });

       return response()->json([
                'summary' => $summaries
               
            ], 200);
    }

}

