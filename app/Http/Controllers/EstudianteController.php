<?php
// Registra, importa y administra estudiantes.

namespace App\Http\Controllers;

use App\Models\Carrera;
use App\Models\Estudiante;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EstudianteController extends Controller
{
    // Muestra estudiantes con búsqueda y filtros por carrera y gestión de ingreso.
    public function index(Request $request)
    {
        $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'carrera_id' => ['nullable', 'integer', 'exists:carreras,id'],
            'gestion_ingreso' => ['nullable', 'integer', 'min:2000', 'max:'.(now()->year + 1)],
        ]);

        $query = Estudiante::with(['carrera', 'cuenta'])
            ->orderByRaw('COALESCE(estudiantes.nombre, (SELECT name FROM users WHERE users.id = estudiantes.user_id))');

        if ($request->filled('buscar')) {
            $termino = $request->string('buscar')->toString();
            $query->where(fn ($q) => $q->where('nombre', 'like', "%{$termino}%")
                ->orWhere('codigo', 'like', "%{$termino}%")
                ->orWhere('email', 'like', "%{$termino}%")
                ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->where('name', 'like', "%{$termino}%")
                    ->orWhere('email', 'like', "%{$termino}%")));
        }

        if ($request->filled('carrera_id')) {
            $query->where('carrera_id', $request->integer('carrera_id'));
        }

        if ($request->filled('gestion_ingreso')) {
            $query->where('gestion_ingreso', $request->integer('gestion_ingreso'));
        }

        $estudiantes = $query->paginate(15)->withQueryString();
        $carreras = Carrera::where('activo', true)->orderBy('nombre')->get();
        $gestiones = Estudiante::query()->whereNotNull('gestion_ingreso')->distinct()->orderByDesc('gestion_ingreso')->pluck('gestion_ingreso');

        return view('estudiantes.index', compact('estudiantes', 'carreras', 'gestiones'));
    }

    // Prepara carreras y cuentas disponibles para vincular.
    public function create()
    {
        $carreras = Carrera::where('activo', true)->orderBy('nombre')->get();
        $cuentas = User::where('rol', 'usuario')->where('activo', true)->whereDoesntHave('estudiante')->orderBy('name')->get();

        return view('estudiantes.create', compact('carreras', 'cuentas'));
    }

    // Valida y guarda un nuevo registro académico.
    public function store(Request $request)
    {
        $datos = $this->validar($request);
        Estudiante::create($datos);

        return redirect()->route('estudiantes.index')->with('success', 'Estudiante registrado correctamente.');
    }

    // Carga los datos actuales para editar al estudiante.
    public function edit(Estudiante $estudiante)
    {
        $carreras = Carrera::where(fn ($q) => $q->where('activo', true)->orWhere('id', $estudiante->carrera_id))
            ->orderBy('nombre')->get();
        $cuentas = User::where('rol', 'usuario')->where('activo', true)
            ->where(fn ($q) => $q->whereDoesntHave('estudiante')->orWhere('id', $estudiante->user_id))
            ->orderBy('name')->get();

        return view('estudiantes.edit', compact('estudiante', 'carreras', 'cuentas'));
    }

    // Actualiza la ficha y protege la carrera si ya tiene proyectos.
    public function update(Request $request, Estudiante $estudiante)
    {
        $datos = $this->validar($request, $estudiante);

        if ($estudiante->proyectos()->exists() && (int) $datos['carrera_id'] !== (int) $estudiante->carrera_id) {
            return back()->withErrors([
                'carrera_id' => 'No se puede cambiar la carrera de un estudiante que ya tiene proyectos registrados.',
            ])->withInput();
        }

        $estudiante->update($datos);

        return redirect()->route('estudiantes.index')->with('success', 'Estudiante actualizado correctamente.');
    }

    // Activa o desactiva al estudiante sin borrar su historial.
    public function toggleActivo(Estudiante $estudiante)
    {
        $estudiante->update(['activo' => ! $estudiante->activo]);

        return back()->with('success', $estudiante->activo ? 'Estudiante activado.' : 'Estudiante desactivado.');
    }

    // Lee un CSV completo, valida sus filas y solo guarda si no hay errores.
    public function importar(Request $request)
    {
        $request->validate(['archivo' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);

        $archivo = fopen($request->file('archivo')->getRealPath(), 'r');
        $primeraLinea = fgets($archivo);
        abort_if($primeraLinea === false, 422, 'El archivo CSV está vacío.');
        $delimitador = substr_count($primeraLinea, ';') > substr_count($primeraLinea, ',') ? ';' : ',';
        $encabezados = array_map($this->normalizarEncabezado(...), str_getcsv($primeraLinea, $delimitador));
        $indices = array_flip($encabezados);

        foreach (['codigo', 'nombre', 'carrera'] as $requerido) {
            if (! array_key_exists($requerido, $indices)) {
                fclose($archivo);

                return back()->withErrors(['archivo' => "Falta la columna obligatoria '{$requerido}'."]);
            }
        }

        $carreras = Carrera::pluck('id', 'codigo')->mapWithKeys(fn ($id, $codigo) => [Str::upper(trim($codigo)) => $id]);
        $filas = [];
        $errores = [];
        $codigos = [];
        $correos = [];
        $numeroLinea = 1;

        while (($columnas = fgetcsv($archivo, 0, $delimitador)) !== false) {
            $numeroLinea++;
            if (count(array_filter($columnas, fn ($valor) => trim((string) $valor) !== '')) === 0) {
                continue;
            }

            $valor = fn (string $columna) => trim((string) ($columnas[$indices[$columna] ?? -1] ?? ''));
            $codigo = $valor('codigo');
            $nombre = $valor('nombre');
            $codigoCarrera = Str::upper($valor('carrera'));
            $email = $valor('email') ?: null;
            $gestion = $valor('gestion') ?: ($valor('gestion_ingreso') ?: null);

            if ($codigo === '' || $nombre === '') {
                $errores[] = "Línea {$numeroLinea}: código y nombre son obligatorios.";

                continue;
            }
            if (mb_strlen($nombre) > 255 || preg_match($this->patronNombre(), $nombre) !== 1) {
                $errores[] = "Línea {$numeroLinea}: el nombre debe tener hasta 255 caracteres y usar solo letras, espacios, guiones o apóstrofes.";

                continue;
            }
            if (isset($codigos[$codigo])) {
                $errores[] = "Línea {$numeroLinea}: el código {$codigo} está repetido en el archivo.";

                continue;
            }
            if (! isset($carreras[$codigoCarrera])) {
                $errores[] = "Línea {$numeroLinea}: la carrera {$codigoCarrera} no existe.";

                continue;
            }
            if ($email && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errores[] = "Línea {$numeroLinea}: el correo no es válido.";

                continue;
            }
            if ($gestion && (! ctype_digit((string) $gestion) || (int) $gestion < 2000 || (int) $gestion > (int) date('Y') + 1)) {
                $errores[] = "Línea {$numeroLinea}: la gestión no es válida.";

                continue;
            }

            $estudianteExistente = Estudiante::where('codigo', $codigo)->first();
            if ($email) {
                $correoNormalizado = mb_strtolower(trim($email));

                if (isset($correos[$correoNormalizado]) && $correos[$correoNormalizado] !== $codigo) {
                    $errores[] = "Línea {$numeroLinea}: el correo {$email} está repetido en el archivo.";

                    continue;
                }

                $estudianteConCorreo = Estudiante::where(function ($query) use ($correoNormalizado) {
                    $query->whereRaw('LOWER(email) = ?', [$correoNormalizado])
                        ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->whereRaw('LOWER(email) = ?', [$correoNormalizado]));
                });
                if ($estudianteExistente) {
                    $estudianteConCorreo->where('id', '!=', $estudianteExistente->id);
                }

                if ($estudianteConCorreo->exists()) {
                    $errores[] = "Línea {$numeroLinea}: el correo ya pertenece a otro estudiante.";

                    continue;
                }
            }
            if ($estudianteExistente
                && $estudianteExistente->proyectos()->exists()
                && (int) $estudianteExistente->carrera_id !== (int) $carreras[$codigoCarrera]) {
                $errores[] = "LÃ­nea {$numeroLinea}: no se puede cambiar la carrera de {$codigo} porque tiene proyectos registrados.";

                continue;
            }

            $codigos[$codigo] = true;
            if ($email) {
                $correos[mb_strtolower(trim($email))] = $codigo;
            }
            $filas[] = [
                'codigo' => $codigo,
                'nombre' => $nombre,
                'email' => $email,
                'carrera_id' => $carreras[$codigoCarrera],
                'gestion_ingreso' => $gestion ? (int) $gestion : null,
                'activo' => true,
            ];
        }
        fclose($archivo);

        if ($errores !== []) {
            return back()->withErrors(['archivo' => implode(' ', array_slice($errores, 0, 8))]);
        }
        if ($filas === []) {
            return back()->withErrors(['archivo' => 'El archivo no contiene estudiantes para importar.']);
        }

        DB::transaction(function () use ($filas) {
            foreach ($filas as $fila) {
                $estudiante = Estudiante::updateOrCreate(['codigo' => $fila['codigo']], $fila);

            }
        });

        return back()->with('success', count($filas).' estudiantes importados o actualizados correctamente.');
    }

    // Descarga una plantilla CSV con las columnas esperadas.
    public function plantilla()
    {
        $contenido = "codigo,nombre,email,carrera,gestion\nEST-001,Nombre completo,correo@ejemplo.com,SIS,".date('Y')."\n";

        return response($contenido, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla_estudiantes.csv"',
        ]);
    }

    // Reglas comunes para crear o actualizar una ficha académica.
    private function validar(Request $request, ?Estudiante $estudiante = null): array
    {
        return $request->validate([
            'codigo' => ['nullable', 'string', 'max:50', Rule::unique('estudiantes', 'codigo')->ignore($estudiante)],
            'nombre' => ['required', 'string', 'max:255', 'regex:'.$this->patronNombre()],
            'email' => [
                'nullable', 'email', 'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $estudiante): void {
                    $accountEmail = $request->filled('user_id')
                        ? User::whereKey($request->input('user_id'))->value('email')
                        : null;
                    $emails = collect([$value, $accountEmail])
                        ->filter(fn ($email) => filled($email))
                        ->map(fn ($email) => mb_strtolower(trim((string) $email)))
                        ->unique();

                    foreach ($emails as $email) {
                        $duplicate = Estudiante::where(function ($query) use ($email) {
                            $query->whereRaw('LOWER(email) = ?', [$email])
                                ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->whereRaw('LOWER(email) = ?', [$email]));
                        });

                        if ($estudiante) {
                            $duplicate->where('id', '!=', $estudiante->id);
                        }

                        if ($duplicate->exists()) {
                            $fail('Ya existe un estudiante con ese correo. Edita su ficha para vincular la cuenta y evitar duplicarlo.');

                            return;
                        }
                    }
                },
            ],
            'carrera_id' => ['required', Rule::exists('carreras', 'id')->where(fn ($q) => $q
                ->where('activo', true)
                ->when($estudiante, fn ($carrera) => $carrera->orWhere('id', $estudiante->carrera_id)))],
            'gestion_ingreso' => ['nullable', 'integer', 'min:2000', 'max:'.(date('Y') + 1)],
            'user_id' => [
                'nullable',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('rol', 'usuario')->where('activo', true)),
                Rule::unique('estudiantes', 'user_id')->ignore($estudiante),
                function (string $attribute, mixed $value, \Closure $fail) use ($estudiante): void {
                    if (! $value) {
                        return;
                    }

                    $email = User::whereKey($value)->value('email');
                    if (! filled($email)) {
                        return;
                    }

                    $email = mb_strtolower(trim($email));
                    $duplicate = Estudiante::where(function ($query) use ($email) {
                        $query->whereRaw('LOWER(email) = ?', [$email])
                            ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->whereRaw('LOWER(email) = ?', [$email]));
                    });

                    if ($estudiante) {
                        $duplicate->where('id', '!=', $estudiante->id);
                    }

                    if ($duplicate->exists()) {
                        $fail('El correo de esta cuenta ya pertenece a otro estudiante. Edita su ficha para vincular la cuenta y evitar duplicarlo.');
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

    // Unifica encabezados CSV para aceptar variaciones de escritura.
    private function normalizarEncabezado(string $encabezado): string
    {
        return Str::of($encabezado)->trim()->lower()->ascii()->replace([' ', '-'], '_')->toString();
    }
}
