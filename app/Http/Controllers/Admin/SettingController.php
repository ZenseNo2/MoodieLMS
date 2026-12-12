<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * FR-31: site name, logo and current semester.
 */
class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.edit', [
            'siteName' => setting('site_name'),
            'siteLogo' => setting('site_logo'),
            'currentSemester' => setting('current_semester'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:60'],
            'current_semester' => ['required', 'string', 'max:30'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['sometimes', 'boolean'],
        ]);

        Setting::put('site_name', $data['site_name']);
        Setting::put('current_semester', $data['current_semester']);

        $oldLogo = setting('site_logo');

        if ($request->hasFile('logo')) {
            Setting::put('site_logo', $request->file('logo')->store('branding', 'public'));
            if ($oldLogo) {
                Storage::disk('public')->delete($oldLogo);
            }
        } elseif ($request->boolean('remove_logo') && $oldLogo) {
            Storage::disk('public')->delete($oldLogo);
            Setting::put('site_logo', null);
        }

        activity('settings.updated', null, 'Updated site settings');

        return redirect()->route('admin.settings.edit')->with('status', __('Settings saved.'));
    }
}
