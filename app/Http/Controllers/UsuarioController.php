<?php
// Administra cuentas, roles y estado de acceso.

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UsuarioController extends Controller
{
    // Filtra cuentas por rol y muestra sus cantidades.
    public function index(Request $request)
    {
        // Si el filtro no coincide con un rol válido, se usa el rol Usuario.
        $roles = [
            'administrador' => 'Administradores',
            'gestor' => 'Gestores',
            'usuario' => 'Usuarios',
        ];
        $rolActual = array_key_exists($request->string('rol')->toString(), $roles)
            ? $request->string('rol')->toString()
            : 'usuario';
        // Carga las relaciones usadas en la tabla para evitar consultas repetidas.
        $conteos = User::selectRaw('rol, COUNT(*) as total')->groupBy('rol')->pluck('total', 'rol');
        $usuarios = User::with(['estudiante.carrera', 'docente.carreras'])
            ->where('rol', $rolActual)
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('usuarios.index', compact('usuarios', 'roles', 'rolActual', 'conteos'));
    }

    // Abre el formulario de creación de cuenta.
    public function create()
    {
        return view('usuarios.create');
    }

    // Valida los datos y guarda la contraseña protegida.
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => ['required', 'confirmed', Password::defaults()],
            'rol' => ['required', Rule::in(array_keys(User::ROLES))],
        ]);

        // Laravel aplica el hash también al asignar la contraseña.
        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'rol' => $validated['rol'],
        ]);

        return redirect()->route('usuarios.index', ['rol' => $validated['rol']])->with('success', 'Usuario creado correctamente.');
    }

    // Carga la cuenta que se va a editar.
    public function edit(User $usuario)
    {
        return view('usuarios.edit', compact('usuario'));
    }

    // Actualiza nombre, correo y rol sin cambiar su contraseña.
    public function update(Request $request, User $usuario)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$usuario->id,
            'rol' => ['required', Rule::in(array_keys(User::ROLES))],
        ]);

        $usuario->update($validated);

        return redirect()->route('usuarios.index', ['rol' => $validated['rol']])->with('success', 'Usuario actualizado correctamente.');
    }

    // Evita desactivar la cuenta actual y cambia el estado de las demás.
    public function toggleActivo(User $usuario)
    {
        // Mantiene activa la cuenta que está administrando el sistema.
        if ($usuario->id === auth()->id()) {
            return redirect()->route('usuarios.index', ['rol' => $usuario->rol])->with('error', 'No puedes desactivar tu propio usuario.');
        }

        $usuario->update(['activo' => ! $usuario->activo]);

        return redirect()->route('usuarios.index', ['rol' => $usuario->rol])->with('success', $usuario->activo ? 'Usuario activado.' : 'Usuario desactivado.');
    }
}
