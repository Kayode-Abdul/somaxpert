<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index()
    {
        $settings = \App\Models\SystemSetting::all();
        
        return \Inertia\Inertia::render('SuperAdmin/Settings/Index', [
            'settings' => $settings
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'free_trial_days' => 'required|integer|min:0',
        ]);

        \App\Models\SystemSetting::updateOrCreate(
            ['key' => 'free_trial_days'],
            ['value' => $request->free_trial_days]
        );

        return redirect()->back()->with('success', 'Settings updated successfully.');
    }
}
