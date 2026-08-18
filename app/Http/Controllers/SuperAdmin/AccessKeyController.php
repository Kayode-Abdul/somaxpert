<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\AccessKey;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class AccessKeyController extends Controller
{
    public function index(Request $request)
    {
        $query = AccessKey::with(['lab', 'creator']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('key', 'like', "%{$search}%")
                  ->orWhere('plan_name', 'like', "%{$search}%")
                  ->orWhereHas('lab', function ($l) use ($search) {
                      $l->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            if ($request->status === 'activated') {
                $query->where('is_activated', true);
            } elseif ($request->status === 'available') {
                $query->where('is_activated', false);
            }
        }

        if ($request->filled('is_for_sale') && $request->is_for_sale !== 'all') {
            $query->where('is_for_sale', $request->is_for_sale === 'yes');
        }

        $keys = $query->latest()->paginate(20)->withQueryString();

        return Inertia::render('SuperAdmin/AccessKeys/Index', [
            'keys' => $keys,
            'filters' => $request->only(['search', 'status', 'is_for_sale']),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'duration_days' => 'required|integer|min:1',
            'count' => 'integer|min:1|max:50',
            'is_for_sale' => 'boolean',
            'price' => 'nullable|numeric|min:0',
            'plan_name' => 'nullable|string|max:255'
        ]);

        $count = $request->get('count', 1);
        $isForSale = $request->boolean('is_for_sale', false);
        $price = $request->get('price', 0.00);
        $planName = $request->get('plan_name');

        if (empty($planName)) {
            if ($request->duration_days == 30) {
                $planName = 'Monthly';
            } elseif ($request->duration_days == 90) {
                $planName = 'Quarterly';
            } elseif ($request->duration_days == 180) {
                $planName = 'Semi-Annual';
            } elseif ($request->duration_days == 365) {
                $planName = 'Annual';
            } else {
                $planName = $request->duration_days . ' Days';
            }
        }

        for ($i = 0; $i < $count; $i++) {
            AccessKey::create([
                'key' => 'LAB-' . strtoupper(Str::random(4)) . '-' . strtoupper(Str::random(4)) . '-' . strtoupper(Str::random(4)),
                'duration_days' => $request->duration_days,
                'created_by' => auth()->id(),
                'is_activated' => false,
                'is_for_sale' => $isForSale,
                'price' => $price,
                'plan_name' => $planName,
            ]);
        }

        return redirect()->back()->with('success', "$count access keys generated successfully.");
    }

    public function update(Request $request, AccessKey $accessKey)
    {
        if ($accessKey->is_activated) {
            return redirect()->back()->with('error', 'Cannot edit an activated key.');
        }

        $request->validate([
            'duration_days' => 'required|integer|min:1',
            'is_for_sale' => 'boolean',
            'price' => 'nullable|numeric|min:0',
            'plan_name' => 'nullable|string|max:255'
        ]);

        $accessKey->update([
            'duration_days' => $request->duration_days,
            'is_for_sale' => $request->boolean('is_for_sale', false),
            'price' => $request->get('price', 0.00),
            'plan_name' => $request->get('plan_name'),
        ]);

        return redirect()->back()->with('success', 'Access key updated successfully.');
    }

    public function destroy(AccessKey $accessKey)
    {
        if ($accessKey->is_activated) {
            return redirect()->back()->with('error', 'Cannot delete an activated key.');
        }

        $accessKey->delete();
        return redirect()->back()->with('success', 'Access key deleted.');
    }
}
