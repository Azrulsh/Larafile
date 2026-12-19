<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ChangePasswordController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'auth.session']);
    }

    public function showChangePasswordForm(Request $request)
    {
        return view('auth.change_password', ['user' => $request->user()]);
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'bail|required|string|current_password',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        $user = $request->user();
        $user->password = Hash::make($data['new_password']);
        $user->setRememberToken(Str::random(60));
        $user->save();
        $request->session()->regenerate(true);

        return redirect()->route('auth.change_password')->with('success', 'Password changed successfully!');
    }
}
