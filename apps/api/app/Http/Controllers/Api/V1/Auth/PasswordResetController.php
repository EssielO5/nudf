<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasswordResetRequest;
use App\Http\Requests\Auth\PasswordResetTokenRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Log;

class PasswordResetController extends Controller
{
    public function forgot(PasswordResetRequest $request)
    {
        $email = $request->email;

        $response = [
            'message' => 'Si cet email existe dans notre système, un lien de réinitialisation a été envoyé.',
        ];

        $user = \App\Models\User::where('email', $email)->first();

        if ($user) {
            $token = Password::createToken($user);
            $user->notify(new ResetPasswordNotification($token));
        }

        return response()->json($response, 200);
    }

    public function reset(PasswordResetTokenRequest $request)
    {
        $data = $request->only('token', 'email', 'password');
        
        $result = Password::reset($data, function($user) use ($data) {
            $user->forceFill([
                'password' => Hash::make($data['password']),
            ])->save();
            
            $user->tokens()->delete();
            return true;
        });

        // If result is a string, we need to distinguish between success and error translation keys.
        // In Laravel, 'passwords.reset' (or similar) is often the success key.
        if (is_string($result) && $result !== 'passwords.reset') {
            return response()->json([
                'error' => [
                    'code' => 'INVALID_RESET_TOKEN',
                    'message' => 'Le token de réinitialisation est invalide ou a expiré.',
                ],
            ], 422);
        }

        return response()->json([
            'message' => 'Le mot de passe a été réinitialisé avec succès.',
        ], 200);
    }
}
