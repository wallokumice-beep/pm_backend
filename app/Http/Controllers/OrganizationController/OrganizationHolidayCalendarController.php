<?php

namespace App\Http\Controllers\OrganizationController;

use App\Models\OrganizationModel\OrganizationHoliday;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use App\Models\OrganizationModel\Organization;
use App\Models\OrganizationModel\OrganizationHolidayCalendar;
use App\Http\Controllers\SystemMetaDataControllers\SystemMetaDataController;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class OrganizationHolidayCalendarController extends Controller
{
    protected $metadataController;

    public function __construct()
    {
        $this->metadataController = new SystemMetaDataController();
    }

    public function index(Request $request, $org_id)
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
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }


            if ($request->input('mode') == 1) {
                $holiday = OrganizationHolidayCalendar::where('organization_id', $org_id)->get();

                if ($holiday->isEmpty()) {
                    return response()->json([
                        'message' => 'Holiday not found.'
                    ], 404);
                }
                $mappedHoliday = $holiday->map(function ($dep) {
                    return [
                        'holiday_calendar_name'=>$dep->holiday_calendar_name,
                        'holiday_calendar_year_start_date' => $dep->holiday_calendar_year_start_date ?? '',
                        'holiday_calendar_year_end_date' => $dep->holiday_calendar_year_end_date ?? '',
                        
                    ];
                });
                return response()->json($mappedHoliday);
            }

            // Handle mode=2 for PersonalizeDataGrid - delegate to indexWithFilters
            if ($request->input('mode') == 2) {
                return $this->indexWithFilters($request, $org_id);
            }

            $query = OrganizationHolidayCalendar::where('organization_id', $org_id);
            $per = $request->input('per_page', 999);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('holiday_calendar_name', 'like', "%{$search}%");

                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'Holidaycalenders' => $data,

            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }

    }

    public function indexWithFilters(Request $request, $org_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated. Please log in.'], 401);
            }
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['success' => false, 'messages' => 'Unauthenticated - Invalid organization access'], 401);
            }

            $metadataRequest = new Request([
                'module_id'       => 'organization_holiday_calendars',
                'organization_id' => $org_id,
                'filters'         => $request->input('filters', []),
                'page'            => $request->input('page', 1),
                'limit'           => $request->input('pageSize', 10),
                'sort' => [
                    'field'     => $request->input('sort.field') ?? $request->input('sortBy', 'organization_holiday_calendar_id'),
                    'direction' => $request->input('sort.direction') ?? $request->input('sortOrder', 'desc')
                ]
            ]);

            Log::info('Holiday calendar filters request', [
                'filters' => $request->input('filters', []),
                'org_id' => $org_id
            ]);

            $metadataResponse = $this->metadataController->getFilteredData($metadataRequest, 'organization_holiday_calendars');
            $metaData = json_decode($metadataResponse->getContent(), true);

            Log::info('Holiday calendar metadata response', [
                'success' => $metaData['success'] ?? false,
                'data_count' => count($metaData['data'] ?? []),
                'pagination' => $metaData['pagination'] ?? null
            ]);

            if (!isset($metaData['success']) || $metaData['success'] === false) {
                Log::error('Metadata engine failed for holiday calendars', ['response' => $metaData, 'request' => $metadataRequest->all()]);
                $calendars = OrganizationHolidayCalendar::where('organization_id', $org_id)
                    ->limit($request->input('pageSize', 10))
                    ->get()
                    ->toArray();
                if (empty($calendars)) {
                    return response()->json([
                        'success' => false,
                        'message' => $metaData['message'] ?? 'Failed to fetch holiday calendars data',
                        'error' => $metaData['error'] ?? 'Unknown error',
                        'data' => [],
                        'pagination' => ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => 0, 'totalPages' => 0, 'hasPrev' => false, 'hasNext' => false]
                    ], 200);
                }
                $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($calendars), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
            } else {
                $calendars = $metaData['data'] ?? [];
                if (!isset($metaData['pagination'])) {
                    $metaData['pagination'] = ['page' => $request->input('page', 1), 'limit' => $request->input('pageSize', 10), 'total' => count($calendars), 'totalPages' => 1, 'hasPrev' => false, 'hasNext' => false];
                }
            }

            Log::info('Holiday calendars before formatting', [
                'total_calendars' => count($calendars),
                'org_id' => $org_id
            ]);

            if (empty($calendars)) {
                return response()->json(['success' => true, 'data' => [], 'pagination' => $metaData['pagination'], 'filters' => $request->input('filters', [])], 200);
            }

            $formattedCalendars = collect($calendars)->map(function ($calendar) {
                $calendarArray = is_array($calendar) ? $calendar : (array) $calendar;
                return [
                    'organization_holiday_calendar_id' => $calendarArray['organization_holiday_calendar_id'] ?? null,
                    'organization_id' => $calendarArray['organization_id'] ?? null,
                    'holiday_calendar_name' => $calendarArray['holiday_calendar_name'] ?? '',
                    'holiday_calendar_year_start_date' => $calendarArray['holiday_calendar_year_start_date'] ?? null,
                    'holiday_calendar_year_end_date' => $calendarArray['holiday_calendar_year_end_date'] ?? null,
                ];
            });

            Log::info('Holiday calendars after formatting', [
                'total_formatted' => $formattedCalendars->count(),
                'pagination' => $metaData['pagination']
            ]);

            return response()->json([
                'success' => true,
                'data' => $formattedCalendars,
                'pagination' => $metaData['pagination'],
                'filters' => $request->input('filters', [])
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error in indexWithFilters for holiday calendars', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'org_id' => $org_id
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Server Error',
                'error' => $e->getMessage(),
                'data' => []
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
                'holiday_calendar_name' => [
                    'required',
                    'string',
                    'max:255',
                    Rule::unique('organization_holiday_calendars', 'holiday_calendar_name')
                        ->where('organization_id', $org_id),
                ],
                'holiday_calendar_year_start_date' => ['required', 'date'],
                'holiday_calendar_year_end_date' => ['required', 'date', 'after_or_equal:holiday_calendar_year_start_date'],

            ]);

            // Return validation errors if any
            if ($validator->fails()) {
                return response()->json([
                    'error' => 'Validation failed',
                    'message' => $validator->errors()
                ], 422);
            }
            $data = $request->all();
            $holidaycalendar = OrganizationHolidayCalendar::create(array_merge($data));
            return response()->json([
                'message' => 'Organization Holiday Calender Added SuccessFully.',
                'holidaycalendar' => $holidaycalendar
            ], 201);




        } catch (\Exception $e) {
            // Handle any other errors and return a response
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    public function show(Request $request, $org_id, $calendar_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_holiday_calendar_id' => $calendar_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_holiday_calendar_id' => 'required|integer|exists:organization_holiday_calendars,organization_holiday_calendar_id',

            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $holidaycalendar = OrganizationHolidayCalendar::find($calendar_id);
            return response()->json([
                'message' => 'Organization Holiday Calendar Found',
                'holidaycalendar' => $holidaycalendar
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    // update the orgaization 
    public function update(Request $request, $org_id, $calendar_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_holiday_calendar_id' => $calendar_id]);
            $rules = [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_holiday_calendar_id' => 'required|integer|exists:organization_holiday_calendars,organization_holiday_calendar_id',
                'holiday_calendar_name' => [
                    'sometimes',
                    'string',
                    'max:255',
                    Rule::unique('organization_holiday_calendars', 'holiday_calendar_name')
                        ->ignore($calendar_id, 'organization_holiday_calendar_id')
                        ->where('organization_id', $org_id),
                ],
                'holiday_calendar_year_start_date' => ['sometimes', 'date'],
                'holiday_calendar_year_end_date' => ['sometimes', 'date', 'after_or_equal:holiday_calendar_year_start_date'],
            ];
            $validator = Validator::make($request->all(), $rules);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $holidaycalendar = OrganizationHolidayCalendar::find($calendar_id);
            $holidaycalendar->update($request->only([
                'holiday_calendar_name',
                'holiday_calendar_year_start_date',
                'holiday_calendar_year_end_date',
            ]));
            return response()->json([
                'message' => 'Organization holiday calendar updated successfully.',
                'holidaycalendar' => $holidaycalendar
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }


    // delete the orgaization  
    public function destroy(Request $request, $org_id, $calendar_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();
            if (!in_array($org_id, $organizationIds)) {
                return response()->json([
                    'messages' => 'unauthorized'
                ], 401);

            }
            $request->merge(['organization_id' => $org_id, 'organization_holiday_calendar_id' => $calendar_id]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'organization_holiday_calendar_id' => 'required|integer|exists:organization_holiday_calendars,organization_holiday_calendar_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $holidays = OrganizationHoliday::where('organization_holiday_calendar_id', $calendar_id);
            $holidays->delete();
            $holidaycalendar = OrganizationHolidayCalendar::find($calendar_id);
            $holidaycalendar->delete();
            return response()->json([
                'message' => 'Organization holiday calendar Deleted Successfully'
            ], 200); // or just remove 200 — it's the default

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
