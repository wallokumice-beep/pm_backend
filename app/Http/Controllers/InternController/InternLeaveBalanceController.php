<?php

namespace App\Http\Controllers\InternController;
use App\Models\PersonModel\OrganizationPersonLeaveBalances;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InternLeaveBalanceController extends Controller
{


    public function internsWhoTookLeave(Request $request, $org_id)
    {


        if ($request->input('mode') == 1) {
            $balances = OrganizationPersonLeaveBalances::with(['organizationPerson.Person','leaveType:organization_leave_type_id,leave_type_name'])
                ->where('organization_id', $org_id)
                ->where('leave_taken_days', '>', 0)
                ->whereHas('organizationPerson', function($q) {
                    $q->where('person_type_id', 2); // Filter for interns only
                })
                ->get();


            if ($balances->isEmpty()) {
                return response()->json([
                    'message' => 'balances not found.'
                ], 404);
            }
            $mappedbalances = $balances->map(function ($dep) {
                $person = $dep->organizationPerson?->Person;
                $personName = trim(
    ($person?->first_name ?? '') . ' ' .
    ($person?->middle_name ?? '') . ' ' .
    ($person?->last_name ?? '')
);
                return [
                 'intern_name' => $personName,
                   'leave_type' => $dep->leaveType?->leave_type_name ?? '',
                    'leave_period_start_date' => $dep->leave_period_start_date ?? '',
                    'leave_period_end_date' => $dep->leave_period_end_date ?? '',
                    'entitled_days' => $dep->entitled_days ?? '',
                    'carry_forward_days' => $dep->carry_forward_days ?? '',
                    'leave_taken_days' => $dep->leave_taken_days ?? '',
                    'encashed_days' => $dep->encashed_days ?? '',
                    'adjusted_days' => $dep->adjusted_days ?? '',
                    'balance_days' => $dep->balance_days ?? '',
                ];
            });
            return response()->json($mappedbalances);
        }




        $balances = OrganizationPersonLeaveBalances::with([
            'organizationPerson.Person',
            'leaveType:organization_leave_type_id,leave_type_name'
        ])
            ->where('organization_id', $org_id)
            ->where('leave_taken_days', '>', 0)
            ->whereHas('organizationPerson', function($q) {
                $q->where('person_type_id', 2); // Filter for interns only
            })
            ->get();

        return response()->json([
            'success' => true,
            'data' => $balances
        ]);
    }


}

