<?php

namespace App\Http\Controllers;

use App\Services\CloudinaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    /**
     * Display the profile edit form.
     */
    public function edit()
    {
        $user = auth()->user();
        return view('profile.edit', compact('user'));
    }

    /**
     * Update personal profile information.
     */
    public function updateInfo(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'phone' => 'required|string|max:20',
            'address' => 'nullable|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'profile_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        unset($validated['profile_photo']);

        if ($request->hasFile('profile_photo')) {
            $file = $request->file('profile_photo');
            $oldPhoto = $user->profile_photo;
            $cloudinaryService = app(CloudinaryService::class);

            if ($cloudinaryService->isEnabled()) {
                $cloudinaryUrl = $cloudinaryService->upload($file, 'profile-photos');
                if (!$cloudinaryUrl || (!str_starts_with($cloudinaryUrl, 'http://') && !str_starts_with($cloudinaryUrl, 'https://'))) {
                    return redirect()->back()
                        ->withInput($request->except('profile_photo'))
                        ->with('error', 'Unable to upload profile picture right now. Your previous profile picture has been preserved.');
                }

                $validated['profile_photo'] = $cloudinaryUrl;

                // Delete previous photo only after replacement upload succeeds
                if ($oldPhoto && $oldPhoto !== $cloudinaryUrl) {
                    if (str_starts_with($oldPhoto, 'http://') || str_starts_with($oldPhoto, 'https://')) {
                        $cloudinaryService->deleteByUrl($oldPhoto);
                    } elseif (Storage::disk('public')->exists($oldPhoto)) {
                        Storage::disk('public')->delete($oldPhoto);
                    }
                }
            } else {
                $path = $file->store('profiles', 'public');
                $validated['profile_photo'] = $path;

                if ($oldPhoto && $oldPhoto !== $path && Storage::disk('public')->exists($oldPhoto)) {
                    Storage::disk('public')->delete($oldPhoto);
                }
            }
        }

        $user->update($validated);

        return redirect()->back()->with('success', 'Profile updated successfully.');
    }

    /**
     * Update account password.
     */
    public function updatePassword(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::min(6)],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return redirect()->back()->with('success', 'Password updated successfully.');
    }
}
