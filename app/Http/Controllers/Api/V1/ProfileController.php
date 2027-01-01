<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Support\Auth\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /** Profil sendiri */
    public function show(Request $request): JsonResponse
    {
        return $this->profile($request->user());
    }

    /** Ubah profil sendiri (multipart bila mengunggah avatar) */
    public function update(ProfileUpdateRequest $request, AccountService $accounts): JsonResponse
    {
        $accounts->updateProfile($request->user(), $request->validated(), $request->file('avatar'));

        return $this->profile($request->user());
    }

    private function profile(User $user): JsonResponse
    {
        return response()->json(['data' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'avatar_url' => $user->avatar,
            'email_verified' => $user->hasVerifiedEmail(),
        ]]);
    }
}
