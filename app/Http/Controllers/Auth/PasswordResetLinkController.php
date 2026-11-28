<?php
// Solicita el enlace para recuperar la contraseña.

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    // Muestra el formulario para solicitar recuperación por correo.
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    // Valida el correo y solicita el envío del enlace de recuperación.
    /** @throws ValidationException */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Solicita a Laravel el envío del enlace y devuelve el resultado al formulario.
        $status = Password::sendResetLink(
            $request->only('email')
        );

        return $status == Password::RESET_LINK_SENT
                    ? back()->with('status', __($status))
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => __($status)]);
    }
}
