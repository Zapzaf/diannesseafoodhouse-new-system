<?php

namespace App\Http\Controllers;

use App\Models\CateringInquiry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Catering inquiries submitted from the website.
 */
class CateringInquiryController extends Controller
{
    public function index(): View
    {
        return view('website.catering-inquiries.index', ['statuses' => CateringInquiry::STATUSES]);
    }

    public function data(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 10), 100));
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', '');
        $sort = in_array($request->input('sort'), ['id', 'client_name', 'event_date', 'estimated_guests', 'status', 'created_at'], true) ? $request->input('sort') : 'created_at';
        $direction = strtolower((string) $request->input('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $inquiries = CateringInquiry::query()
            ->when(in_array($status, CateringInquiry::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('reference_code', 'like', "%{$search}%")
                    ->orWhere('client_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('venue_location', 'like', "%{$search}%");
            }))
            ->orderBy($sort, $direction)
            ->paginate($perPage);

        return response()->json($inquiries);
    }

    public function show(CateringInquiry $cateringInquiry): View
    {
        return view('website.catering-inquiries.show', [
            'inquiry' => $cateringInquiry->load('package.category'),
            'statuses' => CateringInquiry::STATUSES,
        ]);
    }

    public function update(Request $request, CateringInquiry $cateringInquiry): RedirectResponse
    {
        $cateringInquiry->update($request->validate([
            'status' => ['required', Rule::in(CateringInquiry::STATUSES)],
            'estimated_guests' => ['required', 'integer', 'min:1', 'max:10000'],
            'event_date' => ['required', 'date'],
            'admin_notes' => ['nullable', 'string', 'max:5000'],
        ]));

        return redirect()->route('website.catering-inquiries.show', $cateringInquiry)->with('success', 'Catering inquiry updated.');
    }

    public function destroy(CateringInquiry $cateringInquiry): RedirectResponse
    {
        $cateringInquiry->delete();

        return redirect()->route('website.catering-inquiries.index')->with('success', 'Catering inquiry deleted.');
    }
}
