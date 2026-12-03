<?php
// Registra y administra docentes tutores.

namespace App\Http\Controllers;

use App\Models\Carrera;
use App\Models\Docente;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DocenteController extends Controller
{
    // Lista y permite buscar tutores por sus datos.
    public function index(Request $request)
    {
        $query = Docente::with(['carreras', 'cuenta'])
            ->orderByRaw('COALESCE(docentes.nombre, (SELECT name FROM users WHERE users.id = docentes.user_id))');
        if ($request->filled('buscar')) {
            $termino = $request->string('buscar')->toString();
            $query->where(fn ($q) => $q->where('nombre', 'like', "%{$termino}%")
                ->orWhere('codigo', 'like', "%{$termino}%")
                ->orWhere('email', 'like', "%{$termino}%")
                ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->where('name', 'like', "%{$termino}%")
                    ->orWhere('email', 'like', "%{$termino}%")));
        }

        $docentes = $query->paginate(15)->withQueryString();

        return view('docentes.index', compact('docentes'));
    }

    // Prepara cuentas y carreras que pueden vincularse al tutor.
    public function create()
    {
        $cuentas = User::where('rol', 'gestor')->where('activo', true)->whereDoesntHave('docente')->orderBy('name')->get();
        $carreras = Carrera::where('activo', true)->orderBy('nombre')->get();

        return view('docentes.create', compact('cuentas', 'carreras'));
    }

    // Registra el tutor y asigna sus carreras en una sola operación.
    public function store(Request $request)
    {
        $validated = $this->validar($request);
        $carreraIds = $validated['carrera_ids'];
        unset($validated['carrera_ids']);
        DB::transaction(function () use ($validated, $carreraIds) {
            $docente = Docente::create($validated);
            $docente->carreras()->sync($carreraIds);
        });

        return redirect()->route('docentes.index')->with('success', 'Docente registrado correctamente.');
    }

    // Carga la ficha y sus asignaciones actuales.
    public function edit(Docente $docente)
    {
        $cuentas = User::where('rol', 'gestor')->where('activo', true)
            ->where(fn ($q) => $q->whereDoesntHave('docente')->orWhere('id', $docente->user_id))
            ->orderBy('name')->get();
        $carreras = Carrera::where('activo', true)
            ->orWhereHas('docentes', fn ($query) => $query->where('docentes.id', $docente->id))
            ->orderBy('nombre')->get();
        $docente->load('carreras');

        return view('docentes.edit', compact('docente', 'cuentas', 'carreras'));
    }

    // Actualiza los datos y carreras asignadas al tutor.
    public function update(Request $request, Docente $docente)
    {
        $validated = $this->validar($request, $docente);
        $carreraIds = $validated['carrera_ids'];
        unset($validated['carrera_ids']);
        DB::transaction(function () use ($docente, $validated, $carreraIds) {
            $docente->update($validated);
            $docente->carreras()->sync($carreraIds);
        });

        return redirect()->route('docentes.index')->with('success', 'Docente actualizado correctamente.');
    }

    // Cambia el estado sin eliminar la ficha académica.
    public function toggleActivo(Docente $docente)
    {
        $docente->update(['activo' => ! $docente->activo]);

        return back()->with('success', $docente->activo ? 'Docente activado.' : 'Docente desactivado.');
    }

    // Comprueba campos, correo, carreras y cuenta vinculada.
    private function validar(Request $request, ?Docente $docente = null): array
    {
        $carrerasActuales = $docente?->carreras()->pluck('carreras.id')->all() ?? [];

        return $request->validate([
            'codigo' => ['nullable', 'string', 'max:50', Rule::unique('docentes', 'codigo')->ignore($docente)],
            'nombre' => ['required', 'string', 'max:255', 'regex:'.$this->patronNombre()],
            'email' => [
                'nullable', 'email', 'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $docente): void {
                    $accountEmail = $request->filled('user_id')
                        ? User::whereKey($request->input('user_id'))->value('email')
                        : null;
                    $emails = collect([$value, $accountEmail])
                        ->filter(fn ($email) => filled($email))
                        ->map(fn ($email) => mb_strtolower(trim((string) $email)))
                        ->unique();

                    foreach ($emails as $email) {
                        $duplicate = Docente::where(function ($query) use ($email) {
                            $query->whereRaw('LOWER(email) = ?', [$email])
                                ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->whereRaw('LOWER(email) = ?', [$email]));
                        });

                        if ($docente) {
                            $duplicate->where('id', '!=', $docente->id);
                        }

                        if ($duplicate->exists()) {
                            $fail('Ya existe un docente con ese correo. Edita su ficha para vincular la cuenta y evitar duplicarlo.');

                            return;
                        }
                    }
                },
            ],
            'carrera_ids' => ['required', 'array', 'min:1'],
            'carrera_ids.*' => ['integer', Rule::exists('carreras', 'id')->where(fn ($q) => $q
                ->where('activo', true)
                ->when($carrerasActuales !== [], fn ($carrera) => $carrera->orWhereIn('id', $carrerasActuales)))],
            'user_id' => [
                'nullable',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('rol', 'gestor')->where('activo', true)),
                Rule::unique('docentes', 'user_id')->ignore($docente),
                function (string $attribute, mixed $value, \Closure $fail) use ($docente): void {
                    if (! $value) {
                        return;
                    }

                    $email = User::whereKey($value)->value('email');
                    if (! filled($email)) {
                        return;
                    }

                    $email = mb_strtolower(trim($email));
                    $duplicate = Docente::where(function ($query) use ($email) {
                        $query->whereRaw('LOWER(email) = ?', [$email])
                            ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->whereRaw('LOWER(email) = ?', [$email]));
                    });

                    if ($docente) {
                        $duplicate->where('id', '!=', $docente->id);
                    }

                    if ($duplicate->exists()) {
                        $fail('El correo de esta cuenta ya pertenece a otro docente. Edita su ficha para vincular la cuenta y evitar duplicarlo.');
                    }
                },
            ],
        ], [
            'nombre.regex' => 'El nombre solo puede contener letras, espacios, guiones y apóstrofes.',
        ]);
    }

    // Permite nombres con tildes, espacios, guiones, apóstrofes e iniciales.
    private function patronNombre(): string
    {
        return '/^\p{L}[\p{L}\p{M} .\'’\-]*\p{L}$/u';
    }
}
