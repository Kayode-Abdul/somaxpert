<?php

namespace App\Http\Controllers;

use App\Http\Requests\StaffUpdateRequest;
use App\Models\User;
use App\Models\Department;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $this->authorize('staff.manage');
        
        $query = User::query();
        // Global scope from HasLab trait handles the lab_id filtering

        if ($request->has('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('staff_no', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->has('role')) {
            $query->where('role', $request->get('role'));
        }

        $staff = $query->latest()->paginate(10)->withQueryString();

        $departments = Department::where('lab_id', auth()->user()->lab_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $roles = Role::where('lab_id', auth()->user()->lab_id)
            ->orderBy('name')
            ->get(['id', 'name', 'permissions']);

        return Inertia::render('Staff/Index', [
            'staff' => $staff,
            'departments' => $departments,
            'roles' => $roles,
            'filters' => $request->only(['search', 'role']),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        $this->authorize('staff.manage');

        $roles = Role::where('lab_id', auth()->user()->lab_id)
            ->orderBy('name')
            ->get(['id', 'name', 'permissions']);

        return Inertia::render('Staff/Create', [
            'roles' => $roles
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->authorize('staff.manage');

        $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:users',
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()],
            'role' => 'required|string|max:255',
            'department' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:500',
            'position' => 'nullable|string|max:255',
            'employment_type' => 'nullable|string|max:255',
            'permissions' => 'nullable|array',
            'signature' => 'nullable|image|max:2048',
        ]);

        $lab = auth()->user()->lab;
        $signature_path = null;

        if ($request->hasFile('signature')) {
            $signature_path = $request->file('signature')->store("lab/{$lab->slug}/signatures", 'public');
            \App\Services\FileEncryptionService::encryptStoredFile($signature_path, 'public');
        }

        $user = User::withoutEvents(function () use ($request, $lab, $signature_path) {
            do {
                $no = 'STF-' . rand(100000, 999999);
            } while (User::where('staff_no', $no)->exists());

            return User::create([
            'staff_no' => $no,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'role' => $request->role,
            'department' => $request->department,
            'phone' => $request->phone,
            'address' => $request->address,
            'position' => $request->position,
            'employment_type' => $request->employment_type,
            'permissions' => $request->permissions ?? [],
            'signature_path' => $signature_path,
            'lab_id' => $lab->id,
            'is_active' => true
            ]);
        });

        // Attach to lab_user pivot table
        $user->labs()->attach($lab->id, ['is_active' => true]);

        return redirect()->route('staff.index')
            ->with('success', 'Staff member created successfully.');
    }
    public function show(User $staff): Response
    {
        $this->authorize('staff.manage');
        
        return Inertia::render('Staff/Show', [
            'user' => $staff,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $staff): Response
    {
        $this->authorize('staff.manage');
        
        $departments = Department::where('lab_id', auth()->user()->lab_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $roles = Role::where('lab_id', auth()->user()->lab_id)
            ->orderBy('name')
            ->get(['id', 'name', 'permissions']);

        return Inertia::render('Staff/Edit', [
            'user' => $staff,
            'departments' => $departments,
            'roles' => $roles,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(StaffUpdateRequest $request, User $staff)
    {
        $this->authorize('staff.manage');

        $data = $request->validated();

        if ($request->hasFile('signature')) {
            // Delete old signature if exists
            if ($staff->signature_path) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($staff->signature_path);
            }

            $lab = auth()->user()->lab;
            $path = $request->file('signature')->store("lab/{$lab->slug}/signatures", 'public');
            \App\Services\FileEncryptionService::encryptStoredFile($path, 'public');
            $data['signature_path'] = $path;
        }

        $staff->update($data);

        return redirect()->route('staff.index')
            ->with('success', 'Staff profile updated successfully.');
    }

    /**
     * Update only the staff member's signature.
     */
    public function updateSignature(Request $request, User $staff)
    {
        $this->authorize('staff.manage');
        $request->validate([
            'signature' => ['required', 'image', 'max:2048'],
        ]);

        if ($staff->signature_path) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($staff->signature_path);
        }

        $lab = auth()->user()->lab;
        $path = $request->file('signature')->store("lab/{$lab->slug}/signatures", 'public');
        \App\Services\FileEncryptionService::encryptStoredFile($path, 'public');
        $staff->update(['signature_path' => $path]);

        return redirect()->back()
            ->with('success', 'Signature updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $staff)
    {
        $this->authorize('staff.manage');

        \Illuminate\Support\Facades\Log::info("Destroying staff: " . $staff->id);
        $staff->delete();

        return redirect()->route('staff.index')
            ->with('success', 'Staff member deleted successfully.');
    }

    public function checkEmail(Request $request)
    {
        $this->authorize('staff.manage');
        $exists = User::where('email', $request->email)->exists();
        return response()->json(['exists' => $exists]);
    }
}