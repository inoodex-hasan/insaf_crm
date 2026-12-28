<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApplicationSettingItem;
use App\Models\Country;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ApplicationSettingItemController extends Controller
{
    public function index(Request $request): View
    {
        $type = $request->query('type', 'all');
        $countryId = $request->query('country_id', 'all');
        $search = trim((string) $request->query('search'));

        $countries = Country::orderBy('name')->get(['id', 'name']);

        $query = ApplicationSettingItem::with('country')
            ->withCount('statuses')
            ->orderBy('type')
            ->ordered();

        if (in_array($type, ['tracking', 'payment', 'status'], true)) {
            $query->where('type', $type);
        }

        if ($countryId === 'global') {
            $query->whereNull('country_id');
        } elseif ($countryId !== 'all' && $countryId !== '' && $countryId !== null) {
            $query->where('country_id', (int) $countryId);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $items = $query->get();

        $counts = [
            'all' => ApplicationSettingItem::count(),
            'status' => ApplicationSettingItem::ofType('status')->count(),
            'tracking' => ApplicationSettingItem::ofType('tracking')->count(),
            'payment' => ApplicationSettingItem::ofType('payment')->count(),
        ];

        return view('admin.application-settings.index', compact(
            'items',
            'countries',
            'type',
            'countryId',
            'search',
            'counts'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'country_id' => ['nullable', 'exists:countries,id'],
            'type' => ['required', 'in:tracking,payment,status'],
            'name' => ['required', 'string', 'max:255'],
            'has_date' => ['nullable', 'boolean'],
            'has_note' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $code = $validated['type'] === 'status'
            ? Str::slug($validated['name'], '_')
            : Str::slug($validated['name'], '_') . '_' . Str::lower(Str::random(4));

        ApplicationSettingItem::create([
            'country_id' => $validated['country_id'] ?: null,
            'type' => $validated['type'],
            'name' => trim($validated['name']),
            'code' => $code,
            'has_date' => $validated['type'] === 'status' ? false : $request->boolean('has_date'),
            'has_note' => $validated['type'] === 'status' ? false : $request->boolean('has_note'),
            'sort_order' => (int) ($validated['sort_order'] ?? ((ApplicationSettingItem::where('type', $validated['type'])->max('sort_order') ?? 0) + 10)),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return redirect()
            ->route('admin.application-settings.index', $request->only('type', 'country_id'))
            ->with('success', 'Status item created successfully.');
    }

    public function update(Request $request, ApplicationSettingItem $item): RedirectResponse
    {
        $validated = $request->validate([
            'country_id' => ['nullable', 'exists:countries,id'],
            'type' => ['required', 'in:tracking,payment,status'],
            'name' => ['required', 'string', 'max:255'],
            'has_date' => ['nullable', 'boolean'],
            'has_note' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $item->update([
            'country_id' => $validated['country_id'] ?: null,
            'type' => $item->is_system ? $item->type : $validated['type'],
            'name' => trim($validated['name']),
            'has_date' => $validated['type'] === 'status' ? false : $request->boolean('has_date'),
            'has_note' => $validated['type'] === 'status' ? false : $request->boolean('has_note'),
            'sort_order' => $request->filled('sort_order') ? (int) $validated['sort_order'] : $item->sort_order,
            'is_active' => $item->is_system ? true : $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.application-settings.index')
            ->with('success', 'Status item updated successfully.');
    }

    public function toggleStatus(ApplicationSettingItem $item): RedirectResponse
    {
        if ($item->is_system && $item->is_active) {
            return redirect()
                ->back()
                ->with('success', 'System status cannot be deactivated.');
        }

        $item->update(['is_active' => !$item->is_active]);

        return redirect()
            ->back()
            ->with('success', $item->is_active ? 'Status item activated.' : 'Status item deactivated.');
    }

    public function destroy(ApplicationSettingItem $item): RedirectResponse
    {
        if ($item->is_system) {
            return redirect()
                ->back()
                ->with('success', 'System status cannot be deleted.');
        }

        if ($item->statuses()->exists()) {
            $item->update(['is_active' => false]);

            return redirect()
                ->back()
                ->with('success', 'Item has existing application records, so it was deactivated instead of deleted.');
        }

        $item->delete();

        return redirect()
            ->back()
            ->with('success', 'Status item deleted successfully.');
    }
}
