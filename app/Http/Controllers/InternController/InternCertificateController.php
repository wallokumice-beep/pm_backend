<?php

namespace App\Http\Controllers\InternController;

use App\Models\EmployeesModel\EmployeeDocument;
use App\Models\InterModel\InternCertificate;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class InternCertificateController extends Controller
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
                $certificate = InternCertificate::with('Intern.OrgPersons.Person', 'IssuedBy.OrgPersons.Person')->where('organization_id', $org_id)->get();

                if ($certificate->isEmpty()) {
                    return response()->json([
                        'message' => 'workshift not found.'
                    ], 404);
                }
                $mappedCertificate = $certificate->map(function ($dep) {
                    $person = $dep->Intern?->OrgPersons?->Person;
                    $internFirstName = $person?->first_name ?? '';
                    $internLastName = $person?->last_name ?? '';
                    $internName = trim("$internFirstName $internLastName");
                    
                    $issuedByPerson = $dep->IssuedBy?->OrgPersons?->Person;
                    $issuedByName = $issuedByPerson
                        ? trim(($issuedByPerson->first_name ?? '') . ' ' . ($issuedByPerson->middle_name ?? '') . ' ' . ($issuedByPerson->last_name ?? ''))
                        : '';
                    
                    return [
                        'intern_name' => $internName,

                        'certificate_type' => $dep->certificate_type ?? '',
                        'certificate_title' => $dep->certificate_title ?? '',
                        'certificate_number' => $dep->certificate_number ?? '',
                        'issue_date' => $dep->issue_date ?? '',
                        'remarks' => $dep->remarks ?? '',
                        'IssuedBy' => $issuedByName,

                    ];
                });
                return response()->json($mappedCertificate);
            }




            $query = InternCertificate::with('Intern.OrgPersons.Person', 'IssuedBy.OrgPersons.Person')->where('organization_id', $org_id);
            $per = $request->input('per_page', 100);
            $search = $request->input('search');
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('document_name', 'like', "%{$search}%");
                });
            }
            $query->orderBy('created_at', 'desc');
            $data = ($per === 'all')
                ? $query->get()
                : $query->paginate((int) $per);
            return response()->json([
                'message' => 'OK',
                'intership' => $data,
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
            // Merge organization_id from route parameter
            $request->merge(['organization_id' => $org_id]);
    
            // Validation
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'certificate_title' => 'required|string|max:100',
                'certificate_number' => 'required|string|max:100',
                'remarks' => 'nullable|string|max:255',
                'certificate_type' => 'required|in:Completion,Recommendation,Appreciation,Custom',
                'organization_person_id' => 'required|integer|exists:interns,organization_person_id',
                'certificate_file_url' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
                'organization_entity_id' => 'nullable|integer',
                'issued_by_organization_person_id' => 'required|integer|exists:employees,organization_person_id',
                'issue_date' => 'nullable|date'
            ]);
    
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            // Get validated data - validation already ensures organization_person_id exists and is valid
            $data = $request->only([
                'organization_id',
                'organization_entity_id',
                'certificate_type',
                'certificate_title',
                'certificate_number',
                'issue_date',
                'issued_by_organization_person_id',
                'remarks'
            ]);
    
            $organizationPersonId = $request->input('organization_person_id') 
                ?? $request->get('organization_person_id')
                ?? ($request->all()['organization_person_id'] ?? null);
            
            // Convert to integer
            if ($organizationPersonId) {
                $organizationPersonId = (int) $organizationPersonId;
                $data['organization_person_id'] = $organizationPersonId;
            } else {
                // If still not found, return error
                return response()->json([
                    'errors' => [
                        'organization_person_id' => ['Organization person ID is required but was not found in the request.']
                    ],
                    'debug' => [
                        'request_all' => $request->all(),
                        'request_input' => $request->input('organization_person_id'),
                    ]
                ], 422);
            }
    
            if ($request->hasFile('certificate_file_url') && $request->file('certificate_file_url')->isValid()) {
                $file = $request->file('certificate_file_url');
                $path = $file->store('certificates', 'public');
                $data['certificate_file_url'] = $path;
            }
    
            // Verify data before create
            if (!isset($data['organization_person_id']) || empty($data['organization_person_id'])) {
                return response()->json([
                    'error' => 'organization_person_id is missing from data array before create.',
                    'data_array' => $data
                ], 500);
            }
            // Create the certificate
            $employeeDocument = InternCertificate::create($data);
            // Refresh to get latest data from database
            $employeeDocument->refresh();
            return response()->json([
                'message' => 'Intern Certificate Added Successfully.',
                'intership' => $employeeDocument,
            ], 201);
    
        } catch (\Exception $e) {
            \Log::error('Intern Certificate Store Error:', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
    
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
    public function show(Request $request, $org_id, $certificate_id)
    {
        try {
            $request->merge(['organization_id' => $org_id, 'intern_certificate_id' => $certificate_id]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'intern_certificate_id' => 'required|integer|exists:intern_certificates,intern_certificate_id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $employeeDocument = InternCertificate::find($certificate_id);


            if (!$employeeDocument) {
                return response()->json(['error' => 'Intern not found'], 404);
            }

            return response()->json([
                'message' => 'Intern Certicate Found',
                'intership' => $employeeDocument
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }




    public function update(Request $request, $org_id, $certificate_id)
    {
        try {
            $user = Auth::guard('applicationusers')->user();
            $organizationIds = $user->Client->Organization->pluck('organization_id')->toArray();

            if (!in_array($org_id, $organizationIds)) {
                return response()->json(['messages' => 'unauthorized'], 401);
            }

            $request->merge([
                'organization_id' => $org_id,
                'intern_certificate_id' => $certificate_id
            ]);

            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|exists:organizations,organization_id',
                'intern_certificate_id' => 'required|exists:intern_certificates,intern_certificate_id',
                'organization_entity_id' => 'nullable|integer|exists:organization_entities,organization_entity_id',
                'certificate_type' => 'nullable|in:Completion,Recommendation,Appreciation,Custom',
                'organization_person_id' => 'nullable|integer|exists:interns,organization_person_id',
                'issued_by_organization_person_id' => 'nullable|integer|exists:employees,organization_person_id',
                'certificate_title' => 'nullable|string|max:100',
                'certificate_number' => 'nullable|string|max:50',
                'issue_date' => 'nullable|date',
                'remarks' => 'nullable|string|max:255',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $certificates = InternCertificate::findOrFail($certificate_id);

            // Explicitly get organization_person_id first
            $organizationPersonId = $request->input('organization_person_id');

            // Prepare update data
            $updateData = $request->only([
                'organization_id',
                'organization_entity_id',
                'certificate_type',
                'certificate_title',
                'organization_person_id',
                'certificate_number',
                'issue_date',
                'issued_by_organization_person_id',
                'remarks',
            ]);

            // Explicitly set organization_person_id if provided
            if ($organizationPersonId) {
                $updateData['organization_person_id'] = (int) $organizationPersonId;
            }

            // Handle file upload separately
            if ($request->hasFile('certificate_file_url') && $request->file('certificate_file_url')->isValid()) {
                // Delete old file if exists
                if ($certificates->certificate_file_url) {
                    Storage::disk('public')->delete($certificates->getRawOriginal('certificate_file_url'));
                }

                $file = $request->file('certificate_file_url');
                $path = $file->store('certificates', 'public');
                $updateData['certificate_file_url'] = $path;
            }

            // Update the certificate
            $certificates->update($updateData);

            // Refresh to get updated data with relationships
            $certificates->refresh();

            return response()->json([
                'message' => 'Intern Certificate updated successfully.',
                'data' => $certificates
            ], 200);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['error' => 'Certificate record not found.'], 404);
        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json(['error' => 'Database error: ' . $e->getMessage()], 500);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Something went wrong: ' . $e->getMessage()], 500);
        }
    }



    public function destroy(Request $request, $org_id, $certificate_id)
    {
        try {
            $request->merge([
                'organization_id' => $org_id,
                'intern_certificate_id' => $certificate_id
            ]);
            $validator = Validator::make($request->all(), [
                'organization_id' => 'required|integer|exists:organizations,organization_id',
                'intern_certificate_id' => 'required|integer|exists:intern_certificates,intern_certificate_id',
            ]);
            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
            $employeeDocument = InternCertificate::find($certificate_id);
            $employeeDocument->delete();
            return response()->json([
                'message' => 'Intern Certicate Deleted Successfully'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Something went wrong. Please try again later.',
                'details' => $e->getMessage()
            ], 500);
        }
    }
}
