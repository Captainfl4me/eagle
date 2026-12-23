<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show()
    {
        return view('profile', [
            'user' => Auth::user(),
            'mcpTokens' => Auth::user()->mcpTokens()->latest()->get(),
            // Bank accounts section (sync progress is polled live by js/sync-status.js).
            'bankAccounts' => BankAccount::where('user_id', Auth::id())->orderBy('name')->get(),
        ]);
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = Auth::user();

        // Check if current password is correct
        if (! Hash::check($request->current_password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => __('messages.current_password_incorrect'),
            ]);
        }

        // Update the password
        $user->update([
            'password' => Hash::make($request->new_password),
        ]);

        // Invalidate all other browser sessions for this user. The
        // AuthenticateSession middleware (see bootstrap/app.php) refuses any
        // session whose recorded password hash no longer matches the user's
        // current password, so sessions opened before the change (possibly
        // stolen ones) are logged out while the current session is refreshed
        // transparently at the end of this request.
        Auth::logoutOtherDevices($request->new_password);

        return redirect()->route('profile')->with('status', __('messages.password_updated'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
