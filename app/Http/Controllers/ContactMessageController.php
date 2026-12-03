<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactMessageController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'subject' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:4000'],
        ]);

        ContactMessage::create($data);

        return to_route('contact')->with('contact_sent', true);
    }

    public function index(): View
    {
        return view('admin.contact-messages', [
            'messages' => ContactMessage::orderByDesc('id')->paginate(20),
        ]);
    }
}
