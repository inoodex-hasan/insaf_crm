<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use App\Http\Controllers\Controller;
use App\Models\{Country, Course, CourseIntake, Lead, Student, University, User};
use Barryvdh\DomPDF\Facade\Pdf;

class StudentController extends Controller
{

    public function index(Request $request)
    {
        $query = Student::query()->with(['marketingAssignee', 'consultantAssignee', 'applicationAssignee', 'creator']);

        if ($search = $request->get('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('whatsapp_username', 'like', '%' . ltrim($search, '@') . '%')
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($stage = $request->get('stage')) {
            $query->where('current_stage', $stage);
        }

        if ($status = $request->get('status')) {
            $query->where('current_status', $status);
        }

        if ($collectedBy = $request->get('collected_by', $request->get('created_by'))) {
            $query->where('created_by', $collectedBy);
        }

        $user = auth()->user();
        if ($user && !$user->isAdminOrSuperAdmin() && !$user->hasAnyRole(['administration', 'administrator', 'admin', 'super-admin', 'superadmin'])) {
            $query->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhere('assigned_marketing_id', $user->id)
                    ->orWhere('assigned_consultant_id', $user->id)
                    ->orWhere('assigned_application_id', $user->id);
            });
        }

        if ($request->boolean('active_only')) {
            $query->whereDoesntHave('applications', function ($q) {
                $q->whereIn('status', ['successfully_completed', 'withdrawn']);
            });

            if ($filterUserId = $request->get('user_id')) {
                $query->where(function ($q) use ($filterUserId) {
                    $q->where('assigned_consultant_id', $filterUserId)
                        ->orWhere('assigned_marketing_id', $filterUserId)
                        ->orWhere('assigned_application_id', $filterUserId)
                        ->orWhere('created_by', $filterUserId);
                });
            }
        }

        $students = $query->latest()->paginate(15)->withQueryString();

        $collectors = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['marketing', 'consultant', 'application', 'admin', 'super-admin'])
              ->orWhereIn('name', ['Marketing', 'Consultant', 'Application', 'Admin', 'Super Admin']);
        })->orWhereIn('id', Student::select('created_by')->distinct())
          ->orderBy('name')
          ->get(['id', 'name']);

        $summaryQuery = Student::query();
        if ($user && !$user->isAdminOrSuperAdmin() && !$user->hasAnyRole(['administration', 'administrator', 'admin', 'super-admin', 'superadmin'])) {
            $summaryQuery->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhere('assigned_marketing_id', $user->id)
                    ->orWhere('assigned_consultant_id', $user->id)
                    ->orWhere('assigned_application_id', $user->id);
            });
        }

        $totalCount = (clone $summaryQuery)->count();
        $enrolledCount = (clone $summaryQuery)->where(function ($q) {
            $q->where('current_stage', 'enrolled')->orWhere('current_status', 'enrolled');
        })->count();

        return view('admin.students.index', compact('students', 'collectors', 'totalCount', 'enrolledCount'));
    }

    public function create(Request $request)
    {
        $users = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['marketing', 'consultant', 'application'])
              ->orWhereIn('name', ['Marketing', 'Consultant', 'Application']);
        })->orderBy('name')->get(['id', 'name']);
        $countries = Country::orderBy('name')->get(['id', 'name']);
        $universities = University::where('status', '1')->orderBy('name')->get(['id', 'name', 'country_id']);

        // Auto-assign marketing from lead's created_by if lead_id is provided
        $assignedMarketingId = null;
        $lead = null;
        if ($request->has('lead_id')) {
            $lead = Lead::find($request->lead_id);
            if ($lead && $lead->created_by) {
                $assignedMarketingId = $lead->created_by;
            }
        }

        return view('admin.students.create', compact('users', 'countries', 'universities', 'assignedMarketingId', 'lead'));
    }

    public function store(Request $request)
    {
        $this->normalizeCourseIntakeMonth($request);

        $validated = $this->validateStudent($request);
        $validated['created_by'] = auth()->id();

        if ($request->filled('lead_id')) {
            $lead = Lead::find($request->lead_id);
            if ($lead) {
                if (empty($validated['assigned_marketing_id'])) {
                    $validated['assigned_marketing_id'] = $lead->created_by;
                }
                $lead->update(['status' => 'converted']);
            }
        }
        if (empty($validated['assigned_consultant_id'])) {
            $validated['assigned_consultant_id'] = auth()->id();
        }

        if ($request->hasFile('documents')) {
            $documents = [];
            foreach ($request->file('documents') as $file) {
                $path = $file->store('documents/students', 'public');
                $documents[] = [
                    'name' => $this->sanitizeFilename($file->getClientOriginalName()),
                    'path' => $path,
                ];
            }
            $validated['documents'] = $documents;
        }

        if ($request->hasFile('translation_documents')) {
            $tDocuments = [];
            foreach ($request->file('translation_documents') as $file) {
                $path = $file->store('documents/students/translations', 'public');
                $tDocuments[] = [
                    'name' => $this->sanitizeFilename($file->getClientOriginalName()),
                    'path' => $path,
                ];
            }
            $validated['translation_documents'] = $tDocuments;
        }

        if (!empty($validated['password'])) {
            $validated['plain_password'] = $validated['password'];
            $validated['password'] = Hash::make($validated['password']);
        }

        Student::create($validated);

        return redirect()
            ->route('admin.students.index')
            ->with('success', 'Student created successfully.');
    }

    public function show(Student $student)
    {
        $student->load(['marketingAssignee', 'consultantAssignee', 'applicationAssignee', 'creator', 'country', 'university', 'course', 'intake', 'applications.university', 'applications.course', 'applications.intake', 'applications.itemStatuses', 'payments.application', 'payments.account', 'payments.collector', 'invoices', 'activities.user']);

        $resolvedCountryId = $student->country_id ?? $student->applications->first()?->resolved_country_id;
        $applicationStatusLabels = \App\Models\ApplicationSettingItem::ofType('status')
            ->pluck('name', 'code')
            ->toArray();
        $trackingItems = \App\Models\ApplicationSettingItem::active()
            ->ofType('tracking')
            ->forCountry($resolvedCountryId)
            ->ordered()
            ->get();
        $paymentItems = \App\Models\ApplicationSettingItem::active()
            ->ofType('payment')
            ->forCountry($resolvedCountryId)
            ->ordered()
            ->get();

        $agreementTemplates = \App\Models\AgreementTemplate::where('is_active', true)
            ->where(function ($q) use ($student) {
                if ($student->country_id) {
                    $q->where('country_id', $student->country_id)
                      ->orWhereNull('country_id');
                } else {
                    $q->whereNull('country_id');
                }
            })
            ->orderBy('sort_order')
            ->get();

        return view('admin.students.show', compact('student', 'agreementTemplates', 'applicationStatusLabels', 'trackingItems', 'paymentItems'));
    }

    public function downloadPdf(Student $student)
    {
        $this->authorize('*consultant');

        $student->load(['country', 'university', 'course', 'intake', 'marketingAssignee', 'consultantAssignee']);

        try {
            $pdf = Pdf::loadView('admin.students.pdf.student-detail', compact('student'));
            $pdf->setPaper('a4', 'portrait');
            
            return $pdf->stream('student-' . $student->id . '-' . $student->first_name . '.pdf');
        } catch (\Exception $e) {
            \Log::error('PDF generation failed for student ' . $student->id . ': ' . $e->getMessage());
            return redirect()->route('admin.students.show', $student->id)
                ->with('error', 'Failed to generate PDF: ' . $e->getMessage());
        }
    }

    public function edit(Student $student)
    {
        $users = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['marketing', 'consultant', 'application'])
              ->orWhereIn('name', ['Marketing', 'Consultant', 'Application']);
        })->orderBy('name')->get(['id', 'name']);
        $countries = Country::orderBy('name')->get(['id', 'name']);
        $universities = University::where('status', '1')->orderBy('name')->get(['id', 'name', 'country_id']);
        $courses = $student->university_id ? Course::where('university_id', $student->university_id)->get(['id', 'name']) : [];
        $intakes = $student->course_id ? CourseIntake::where('course_id', $student->course_id)->get(['id', 'intake_name']) : [];

        return view('admin.students.edit', compact('student', 'users', 'countries', 'universities', 'courses', 'intakes'));
    }

    public function update(Request $request, Student $student)
    {
        $this->normalizeCourseIntakeMonth($request);

        $validated = $this->validateStudent($request);

        $documents = $student->documents ?? [];

        // Handle deletions
        if ($request->has('delete_documents')) {
            foreach ($request->delete_documents as $index) {
                if (isset($documents[$index])) {
                    Storage::disk('public')->delete($documents[$index]['path']);
                    unset($documents[$index]);
                }
            }
            $documents = array_values($documents); // Re-index array
        }

        // Handle new uploads
        if ($request->hasFile('documents')) {
            foreach ($request->file('documents') as $file) {
                $path = $file->store('documents/students', 'public');
                $documents[] = [
                    'name' => $this->sanitizeFilename($file->getClientOriginalName()),
                    'path' => $path,
                ];
            }
        }

        $validated['documents'] = $documents;

        $tDocuments = $student->translation_documents ?? [];
        // Handle translation deletions
        if ($request->has('delete_translation_documents')) {
            foreach ($request->delete_translation_documents as $index) {
                if (isset($tDocuments[$index])) {
                    Storage::disk('public')->delete($tDocuments[$index]['path']);
                    unset($tDocuments[$index]);
                }
            }
            $tDocuments = array_values($tDocuments);
        }
        // Handle new translation uploads
        if ($request->hasFile('translation_documents')) {
            foreach ($request->file('translation_documents') as $file) {
                $path = $file->store('documents/students/translations', 'public');
                $tDocuments[] = [
                    'name' => $this->sanitizeFilename($file->getClientOriginalName()),
                    'path' => $path,
                ];
            }
        }
        $validated['translation_documents'] = $tDocuments;

        if (!empty($validated['password'])) {
            $validated['plain_password'] = $validated['password'];
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
            unset($validated['plain_password']);
        }

        $student->update($validated);

        return redirect()
            ->route('admin.students.index')
            ->with('success', 'Student updated successfully.');
    }

    public function destroy(Student $student)
    {
        return $this->safeDelete($student, 'admin.students.index', [], 'Student deleted successfully.');
    }

    private function validateStudent(Request $request): array
    {
        return $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'father_name' => ['nullable', 'string', 'max:255'],
            'passport_number' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'required_without:whatsapp_username', 'string', 'max:50'],
            'whatsapp_username' => ['nullable', 'required_without:phone', 'string', 'max:100'],
            'dob' => ['nullable', 'date'],
            'country_id' => ['nullable', 'exists:countries,id'],
            // 'current_stage' => [
            //     'required',
            //     Rule::in(['lead', 'counseling', 'payment', 'application', 'offer', 'visa', 'enrolled']),
            // ],
            // 'current_status' => [
            //     'required',
            //     Rule::in(['pending', 'applied', 'rejected', 'withdrawn', 'visa_processing', 'enrolled']),
            // ],
            'assigned_marketing_id' => ['nullable', 'exists:users,id'],
            // 'assigned_consultant_id' => ['nullable', 'exists:users,id'],
            // 'assigned_application_id' => ['nullable', 'exists:users,id'],
            'mother_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'ssc_result' => ['nullable', 'string', 'max:255'],
            'hsc_result' => ['nullable', 'string', 'max:255'],
            'ielts_score' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'package_amount' => ['nullable', 'numeric', 'min:0'],
            'university_id' => ['nullable', 'exists:universities,id'],
            'course_id' => ['nullable', 'exists:courses,id'],
            'course_intake_id' => ['nullable', 'exists:course_intakes,id'],
            'password' => ['nullable', 'string', 'min:8'],
            'sponsor_phone' => ['nullable', 'string', 'max:50'],
            'passport_validity' => ['nullable', 'date'],
            'documents' => ['nullable', 'array'],
            'documents.*' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'], // 10MB limit
            'translation_documents' => ['nullable', 'array'],
            'translation_documents.*' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:10240'], // 10MB limit
        ]);
    }

    private function normalizeCourseIntakeMonth(Request $request): void
    {
        $month = $request->input('course_intake_id');

        if (!$request->filled('course_id') || !in_array($month, $this->intakeMonths(), true)) {
            return;
        }

        $intake = CourseIntake::firstOrCreate(
            [
                'course_id' => $request->input('course_id'),
                'intake_name' => $month,
            ],
            [
                'status' => true,
            ]
        );

        $request->merge(['course_intake_id' => $intake->id]);
    }

    private function intakeMonths(): array
    {
        return [
            'January',
            'February',
            'March',
            'April',
            'May',
            'June',
            'July',
            'August',
            'September',
            'October',
            'November',
            'December',
        ];
    }

    public function getUniversities($country_id)
    {
        return University::where('country_id', $country_id)
            ->where('status', 1)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function getCourses($university_id)
    {
        return Course::where('university_id', $university_id)
            ->where('status', 1)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function getIntakes($course_id)
    {
        return CourseIntake::where('course_id', $course_id)
            ->where('status', 1)
            ->orderBy('intake_name')
            ->get(['id', 'intake_name']);
    }

    /**
     * Sanitize filename to prevent XSS attacks via malicious filenames
     *
     * @param string $filename
     * @return string
     */
    private function sanitizeFilename(string $filename): string
    {
        // Remove any HTML/JS tags
        $filename = strip_tags($filename);

        // Remove special characters that could be used for XSS
        $filename = preg_replace('/[<>:"|?*\\x00-\\x1f]/', '', $filename);

        // Replace potentially dangerous characters with underscores
        $filename = preg_replace('/[\'"&<>()\[\]{};`]/', '_', $filename);

        // Limit length
        if (strlen($filename) > 255) {
            $extension = pathinfo($filename, PATHINFO_EXTENSION);
            $basename = pathinfo($filename, PATHINFO_FILENAME);
            $filename = substr($basename, 0, 250 - strlen($extension)) . '.' . $extension;
        }

        return $filename;
    }
}
