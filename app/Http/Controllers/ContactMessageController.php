<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Messages submitted from the website's contact form.
 */
class ContactMessageController extends Controller
{
    public function index(): View
    {
        return view('website.contact-messages.index');
    }

    public function data(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 10), 100));
        $search = trim((string) $request->input('search', ''));
        $read = (string) $request->input('read', '');
        $sort = in_array($request->input('sort'), ['id', 'name', 'subject', 'is_read', 'created_at'], true) ? $request->input('sort') : 'created_at';
        $direction = strtolower((string) $request->input('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $messages = ContactMessage::query()
            ->when(in_array($read, ['0', '1'], true), fn ($query) => $query->where('is_read', $read === '1'))
            ->when($search !== '', fn ($query) => $query->where(function ($nested) use ($search) {
                $nested->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            }))
            ->orderBy($sort, $direction)
            ->paginate($perPage);

        return response()->json($messages);
    }

    public function show(ContactMessage $contactMessage): View
    {
        if (! $contactMessage->is_read) {
            $contactMessage->update(['is_read' => true]);
        }

        return view('website.contact-messages.show', ['contactMessage' => $contactMessage]);
    }

    public function markUnread(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->update(['is_read' => false]);

        return redirect()->route('website.contact-messages.index')->with('success', 'Message marked as unread.');
    }

    public function destroy(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->delete();

        return redirect()->route('website.contact-messages.index')->with('success', 'Message deleted.');
    }
}
