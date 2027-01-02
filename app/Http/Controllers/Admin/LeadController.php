<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Country;
use App\Models\Course;
use App\Models\University;
use App\Models\User;
use App\Notifications\NewLeadSubmitted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class LeadController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $canViewAllLeads = $this->canViewAllLeads();
        $query = Lead::with(['creator', 'country', 'course']);

        if (!$canViewAllLeads) {
            $query->where('created_by', Auth::id());
        }

        // Filter by source
        if ($request->has('source') && $request->source != '') {
            $query->where('source', $request->source);
        }

        // Filter by status
        if ($request->has('status') && $request->status != '') {
            $query->where('status', $request->status);
        }

        // Filter by priority
        if ($request->has('priority') && $request->priority != '') {
            $query->where('priority', $request->priority);
        }

        // Filter by the user who collected the lead.
        if ($request->filled('collected_by')) {
            $query->where('created_by', $request->collected_by);
        }

        // Filter by consultant or creator (used by Daily Operations Dashboard).
        if ($request->filled('consultant_id')) {
            $consultantId = $request->consultant_id;
            $query->where(function ($q) use ($consultantId) {
                $q->where('consultant_id', $consultantId)
                    ->orWhere('created_by', $consultantId);
            });
        }

        // Filter to leads that have a follow-up date set
        if ($request->boolean('has_follow_up')) {
            $query->whereNotNull('next_follow_up_at');
        }

        // Exclude a specific status (used by Daily Operations Dashboard follow-ups card).
        if ($request->filled('exclude_status')) {
            $query->where('status', '!=', $request->input('exclude_status'));
        }

        // Date Range Filter (Created Date, Follow-up Date, Last Contacted Date, Office Visit Date, or Converted Date)
        $dateType = in_array($request->input('date_type'), ['created_at', 'next_follow_up_at', 'last_contacted_at', 'office_visit_date', 'converted_at'])
            ? $request->input('date_type')
            : 'created_at';

        if ($request->filled('from_date') || $request->filled('to_date')) {
            if (in_array($dateType, ['office_visit_date', 'converted_at'], true)) {
                $fromDate = $request->input('from_date');
                $toDate = $request->input('to_date');
                $query->where(function ($q) use ($dateType, $fromDate, $toDate) {
                    $q->where(function ($primary) use ($dateType, $fromDate, $toDate) {
                        $primary->whereNotNull($dateType);
                        if ($fromDate) {
                            $primary->whereDate($dateType, '>=', $fromDate);
                        }
                        if ($toDate) {
                            $primary->whereDate($dateType, '<=', $toDate);
                        }
                    })->orWhere(function ($fallback) use ($dateType, $fromDate, $toDate) {
                        $fallback->whereNull($dateType);
                        if ($fromDate) {
                            $fallback->whereDate('created_at', '>=', $fromDate);
                        }
                        if ($toDate) {
                            $fallback->whereDate('created_at', '<=', $toDate);
                        }
                    });
                });
            } else {
                if ($request->filled('from_date')) {
                    $query->whereDate($dateType, '>=', $request->from_date);
                }
                if ($request->filled('to_date')) {
                    $query->whereDate($dateType, '<=', $request->to_date);
                }
            }
        } elseif ($request->filled('created_from') || $request->filled('created_to')) {
            if ($request->filled('created_from')) {
                $query->whereDate('created_at', '>=', $request->created_from);
            }
            if ($request->filled('created_to')) {
                $query->whereDate('created_at', '<=', $request->created_to);
            }
        } elseif ($request->filled('follow_up_from') || $request->filled('follow_up_to')) {
            if ($request->filled('follow_up_from')) {
                $query->whereDate('next_follow_up_at', '>=', $request->follow_up_from);
            }
            if ($request->filled('follow_up_to')) {
                $query->whereDate('next_follow_up_at', '<=', $request->follow_up_to);
            }
        }

        // Search by name or phone
        if ($request->has('search') && $request->search != '') {
            $query->where(function ($q) use ($request) {
                $q->where('student_name', 'like', '%' . $request->search . '%')
                    ->orWhere('phone', 'like', '%' . $request->search . '%')
                    ->orWhere('whatsapp_username', 'like', '%' . ltrim($request->search, '@') . '%');
            });
        }

        // Dynamic Ordering
        if ($request->filled('from_date') || $request->filled('created_from') || $request->filled('follow_up_from')) {
            $query->orderBy($dateType, 'asc');
        } else {
            $query->latest();
        }

        $leads = $query->paginate(15)
            ->withQueryString();

        $collectors = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['marketing', 'consultant', 'application', 'admin', 'super-admin'])
              ->orWhereIn('name', ['Marketing', 'Consultant', 'Application', 'Admin', 'Super Admin']);
        })->orWhereIn('id', Lead::select('created_by')->distinct())
          ->orderBy('name')
          ->get(['id', 'name']);

        $baseCountQuery = Lead::query();
        if (!$canViewAllLeads) {
            $baseCountQuery->where('created_by', Auth::id());
        }
        $totalCount = (clone $baseCountQuery)->count();
        $highPriorityCount = (clone $baseCountQuery)->where('priority', 'high')->count();
        $todayCount = (clone $baseCountQuery)->whereDate('created_at', Carbon::today())->count();

        return view('admin.marketing.leads.index', compact('leads', 'collectors', 'canViewAllLeads', 'totalCount', 'highPriorityCount', 'todayCount'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $countries = Country::where('status', '1')->get();
        $courses = Course::where('status', '1')->get();
        return view('admin.marketing.leads.create', compact('countries', 'courses'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'student_name' => 'required|string|max:255',
            'phone' => 'nullable|required_without:whatsapp_username|string|max:20',
            'whatsapp_username' => 'nullable|required_without:phone|string|max:100',
            'email' => 'nullable|email|max:255',
            'current_education' => 'nullable|string|max:255',
            'preferred_country' => 'nullable|exists:countries,id',
            'preferred_course' => 'nullable|exists:courses,id',
            'source' => 'nullable|string|max:255',
            'status' => 'nullable|string',
            'office_visit_date' => 'nullable|date',
            'priority' => 'nullable|in:low,medium,high',
            'next_follow_up_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $lead = Lead::create($this->prepareLeadPayload($validated));

        // Notify Operational Team (Consultants, Marketing & Application)
        $consultants = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['consultant', 'marketing', 'application'])
              ->orWhereIn('name', ['Consultant', 'Marketing', 'Application']);
        })->get();

        if ($consultants->count() > 0) {
            Notification::send($consultants, new NewLeadSubmitted($lead));
        }

        return redirect()->route('admin.marketing.leads.index')->with('success', 'Lead collected successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Lead $lead)
    {
        $this->authorizeLeadOwner($lead);

        $lead->load(['creator', 'consultant', 'country', 'course']);
        return view('admin.marketing.leads.show', compact('lead'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Lead $lead)
    {
        $this->authorizeLeadOwner($lead);

        $countries = Country::where('status', '1')->get();
        // pre-fetch universities if country is selected
        $universities = collect();
        if ($lead->preferred_country) {
            $universities = University::where('country_id', $lead->preferred_country)->where('status', '1')->get();
        }

        // pre-fetch courses if university is selected (or we can derive it from course)
        $courses = collect();
        // Ideally we should have university_id on lead, but we don't.
        // We can try to get it from the course if preferred_course is set.
        $selectedUniversityId = null;
        if ($lead->preferred_course) {
            $course = Course::find($lead->preferred_course);
            if ($course) {
                $selectedUniversityId = $course->university_id;
                $courses = Course::where('university_id', $selectedUniversityId)->where('status', '1')->get();
            }
        }

        return view('admin.marketing.leads.edit', compact('lead', 'countries', 'universities', 'courses', 'selectedUniversityId'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Lead $lead)
    {
        $this->authorizeLeadOwner($lead);

        $validated = $request->validate([
            'student_name' => 'required|string|max:255',
            'phone' => 'nullable|required_without:whatsapp_username|string|max:20',
            'whatsapp_username' => 'nullable|required_without:phone|string|max:100',
            'email' => 'nullable|email|max:255',
            'current_education' => 'nullable|string|max:255',
            'preferred_country' => 'nullable|string|exists:countries,id',
            'preferred_course' => 'nullable|string|exists:courses,id',
            'source' => 'nullable|string|max:255',
            'status' => 'nullable|string',
            'office_visit_date' => 'nullable|date',
            'priority' => 'nullable|in:low,medium,high',
            'next_follow_up_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $lead->update($this->prepareLeadPayload($validated, $lead));

        return redirect()->route('admin.marketing.leads.index')->with('success', 'Lead updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Lead $lead)
    {
        $this->authorizeLeadOwner($lead);

        return $this->safeDelete($lead, 'admin.marketing.leads.index', [], 'Lead deleted successfully.');
    }

    private function authorizeLeadOwner(Lead $lead): void
    {
        abort_if(!$this->canViewAllLeads() && (int) $lead->created_by !== Auth::id(), 403, 'You can only access leads that you created.');
    }

    private function canViewAllLeads(): bool
    {
        $user = Auth::user();

        return $user && method_exists($user, 'hasRole')
            && (
                $user->hasRole('admin')
                || $user->hasRole('super-admin')
                || $user->hasRole('superadmin')
            );
    }

    public function getUniversities(Request $request)
    {
        $request->validate(['country_id' => 'required|exists:countries,id']);
        $universities = University::where('country_id', $request->country_id)
            ->where('status', '1')
            ->get(['id', 'name']);
        return response()->json($universities);
    }

    public function getCourses(Request $request)
    {
        $request->validate(['university_id' => 'required|exists:universities,id']);
        $courses = Course::where('university_id', $request->university_id)
            ->where('status', '1')
            ->get(['id', 'name']);
        return response()->json($courses);
    }

    private function buildFollowUpHistory(?Lead $lead, mixed $nextFollowUpAt, ?string $notes): ?array
    {
        $history = collect($lead?->follow_up_history ?? [])
            ->map(fn ($entry) => $this->normalizeFollowUpHistoryEntry($entry))
            ->filter(fn ($entry) => $entry !== null)
            ->values();

        $existingEntry = $this->normalizeFollowUpHistoryEntry([
            'date' => $lead?->next_follow_up_at,
            'notes' => $lead?->notes,
        ]);

        if ($existingEntry !== null && ! $this->followUpEntriesMatch($history->last(), $existingEntry)) {
            $history->push($existingEntry);
        }

        if (filled($nextFollowUpAt)) {
            $nextEntry = $this->normalizeFollowUpHistoryEntry([
                'date' => $nextFollowUpAt,
                'notes' => $notes,
            ]);

            if ($nextEntry !== null && ! $this->followUpEntriesMatch($history->last(), $nextEntry)) {
                $history->push($nextEntry);
            }
        }

        $history = $history
            ->filter(fn ($entry) => $entry !== null)
            ->values()
            ->all();

        return empty($history) ? null : $history;
    }

    private function prepareLeadPayload(array $validated, ?Lead $lead = null): array
    {
        if ($lead === null) {
            $validated['created_by'] = Auth::id();
            $validated['status'] = $validated['status'] ?? 'pending';
            $validated['priority'] = $validated['priority'] ?? 'low';
        } else {
            $validated['status'] = $validated['status'] ?? $lead->status;
            $validated['priority'] = $validated['priority'] ?? $lead->priority ?? 'low';
        }

        if ($validated['status'] === 'contacted' && (!$lead || $lead->status !== 'contacted' || !$lead->last_contacted_at)) {
            $validated['last_contacted_at'] = now();
        }

        if (Schema::hasColumn('leads', 'follow_up_history')) {
            $validated['follow_up_history'] = $this->buildFollowUpHistory(
                $lead,
                $validated['next_follow_up_at'] ?? null,
                $validated['notes'] ?? null,
            );
        }

        return $validated;
    }

    private function normalizeFollowUpHistoryEntry(mixed $entry): ?array
    {
        if (blank($entry)) {
            return null;
        }

        if (! is_array($entry)) {
            return [
                'date' => Carbon::parse($entry)->toDateString(),
                'notes' => null,
            ];
        }

        $date = $entry['date'] ?? $entry['follow_up_date'] ?? $entry['next_follow_up_at'] ?? null;

        if (blank($date)) {
            return null;
        }

        return [
            'date' => Carbon::parse($date)->toDateString(),
            'notes' => $entry['notes'] ?? null,
        ];
    }

    private function followUpEntriesMatch(?array $left, ?array $right): bool
    {
        if ($left === null || $right === null) {
            return false;
        }

        return $left['date'] === $right['date']
            && (string) ($left['notes'] ?? '') === (string) ($right['notes'] ?? '');
    }
}
