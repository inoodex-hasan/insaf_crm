<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MarketingBudgetRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MarketingBudgetRequestController extends Controller
{
    public function index(Request $request)
    {
        $query = MarketingBudgetRequest::with('creator')->latest('id');

        if ($platform = $request->get('platform')) {
            $query->where('platform', $platform);
        }

        if ($month = $request->get('month')) {
            $query->where('month', $month);
        }

        $budgetRequests = $query->paginate(15)->withQueryString();
        $platforms = MarketingBudgetRequest::PLATFORMS;

        return view('admin.marketing.budget-requests.index', compact('budgetRequests', 'platforms'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'platform' => ['required', 'string', 'in:' . implode(',', MarketingBudgetRequest::PLATFORMS)],
            'month' => ['required', 'date_format:Y-m'],
            'total_cost' => ['required', 'numeric', 'min:0'],
            'received_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
        ]);

        $validated['received_amount'] = $validated['received_amount'] ?? 0;
        $validated['status'] = $validated['status'] ?? 'pending';
        $validated['created_by'] = Auth::id();

        MarketingBudgetRequest::create($validated);

        return redirect()
            ->route('admin.marketing.budget-requests.index')
            ->with('success', 'Budget request created successfully.');
    }

    public function update(Request $request, MarketingBudgetRequest $budgetRequest)
    {
        $validated = $request->validate([
            'platform' => ['required', 'string', 'in:' . implode(',', MarketingBudgetRequest::PLATFORMS)],
            'month' => ['required', 'date_format:Y-m'],
            'total_cost' => ['required', 'numeric', 'min:0'],
            'received_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
        ]);

        $budgetRequest->update($validated);

        return redirect()
            ->route('admin.marketing.budget-requests.index')
            ->with('success', 'Budget request updated successfully.');
    }

    public function destroy(MarketingBudgetRequest $budgetRequest)
    {
        $budgetRequest->delete();

        return redirect()
            ->route('admin.marketing.budget-requests.index')
            ->with('success', 'Budget request deleted successfully.');
    }
}
