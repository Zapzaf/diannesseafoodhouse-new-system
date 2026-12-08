<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Contact details shown on the public website (stored in app_settings as website.*).
 */
class WebsiteContactController extends Controller
{
    /**
     * Setting key suffix => [label, default shown on the website when not set].
     */
    public const FIELDS = [
        'phone' => ['Phone number', '+63 917 530 0949'],
        'support_email' => ['Support email', 'support@diannesseafoodhouse.com'],
        'sales_email' => ['Sales / catering email', 'sales@diannesseafoodhouse.com'],
        'carcar_address' => ['Carcar branch address', 'General Luna Street, Carcar City, 6019 Cebu, Philippines'],
        'carcar_hours' => ['Carcar branch hours', '10:00 AM – 8:00 PM Daily'],
        'mandaue_address' => ['Mandaue branch address', 'C.M. Cabahug, Cambaro, Mandaue, 6014 Cebu, Philippines'],
        'mandaue_hours' => ['Mandaue branch hours', '10:00 AM – 8:00 PM Daily'],
    ];

    public function edit(): View
    {
        $values = collect(self::FIELDS)->mapWithKeys(
            fn (array $field, string $key) => [$key => AppSetting::get('website.'.$key, $field[1])]
        );

        return view('website.contact-details', ['fields' => self::FIELDS, 'values' => $values]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:40'],
            'support_email' => ['required', 'email', 'max:150'],
            'sales_email' => ['required', 'email', 'max:150'],
            'carcar_address' => ['required', 'string', 'max:255'],
            'carcar_hours' => ['required', 'string', 'max:120'],
            'mandaue_address' => ['required', 'string', 'max:255'],
            'mandaue_hours' => ['required', 'string', 'max:120'],
        ]);

        foreach (array_keys(self::FIELDS) as $key) {
            AppSetting::set('website.'.$key, $data[$key] ?? null);
        }

        return redirect()->route('website.contact-details.edit')->with('success', 'Website contact details saved.');
    }
}
