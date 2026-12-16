<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Lab;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class LabController extends Controller
{
    public function index(Request $request)
    {
        $query = Lab::withCount('users');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('is_active', $request->status === 'active');
        }

        $labs = $query->latest()->paginate(10)->withQueryString();

        return Inertia::render('SuperAdmin/Labs/Index', [
            'labs' => $labs,
            'filters' => $request->only(['search', 'status']),
        ]);
    }

    public function create()
    {
        return Inertia::render('SuperAdmin/Labs/Create');
    }

    public function store(Request $request)
    {
        $request->validate([
            // Lab Validation
            'lab_name' => 'required|string|max:255|unique:labs,name',
            'lab_email' => 'nullable|string|email|max:255',
            'lab_address' => 'nullable|string|max:255',
            'lab_phone' => 'nullable|string|max:255',

            // Admin User Validation
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            // Same admin email is allowed across different laboratories.
            'email' => 'required|string|lowercase|email|max:255',
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()],
        ]);

        $slug = Str::slug($request->lab_name);
        // Ensure slug uniqueness
        $count = 1;
        while (Lab::where('slug', $slug)->exists()) {
            $slug = Str::slug($request->lab_name) . '-' . $count++;
        }

        // Create Lab
        $lab = Lab::create([
            'name' => $request->lab_name,
            'slug' => $slug,
            'email' => $request->lab_email,
            'address' => $request->lab_address,
            'phone' => $request->lab_phone,
            'is_active' => true,
            'subscription_status' => 'active',
            'expires_at' => now()->addDays(30),
        ]);

        // Lab creator is always bound to the default Admin role (all permissions).
        $user = \App\Models\User::create([
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'role' => \App\Support\LabPermissions::DEFAULT_ADMIN_ROLE,
            'lab_id' => $lab->id,
            'permissions' => \App\Support\LabPermissions::allIds(),
            'is_active' => true,
        ]);

        // Pivot if applicable/redundancy check
        if (method_exists($user, 'labs')) {
            $user->labs()->attach($lab->id, ['is_active' => true]);
        }

        return redirect()->route('super-admin.labs.index')->with('success', 'Laboratory and Admin created successfully.');
    }

    public function update(Request $request, Lab $lab)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:labs,name,' . $lab->id,
            'email' => 'nullable|string|email|max:255',
            'phone' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'is_active' => 'required|boolean',
            'expires_at' => 'nullable|date',
        ]);

        $lab->update($validated);

        return redirect()->back()->with('success', 'Laboratory updated successfully.');
    }
}
