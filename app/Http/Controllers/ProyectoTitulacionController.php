<?php
// Gestiona proyectos, documentos, análisis y reportes.

namespace App\Http\Controllers;

use App\Models\Carrera;
use App\Models\Comparacion;
use App\Models\Docente;
use App\Models\Documento;
use App\Models\Estudiante;
use App\Models\ProyectoTitulacion;
use App\Models\Reporte;
use App\Services\SimilitudService;
use App\Services\TextoPdfService;
use App\Services\SeccionesDocumentoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProyectoTitulacionController extends Controller
{
    // Muestra el catálogo y aplica filtros según la cuenta activa.
    public function index(Request $request)
    {
        $carreras = Carrera::where('activo', true)->orderBy('nombre')->get();
        $anios = ProyectoTitulacion::select('anio')->distinct()->orderByDesc('anio')->pluck('anio');
        $modalidades = ProyectoTitulacion::MODALIDADES;
        $periodosAcademicos = Carrera::PERIODICIDADES;

        $vista = $request->string('vista')->toString() === 'archivados' ? 'archivados' : 'activos';
        $estado = in_array($request->string('estado')->toString(), ['pendiente_analisis', 'analizado'], true)
            ? $request->string('estado')->toString()
            : null;
        $orden = in_array($request->string('orden')->toString(), ['recientes', 'antiguos', 'titulo_asc', 'titulo_desc'], true)
            ? $request->string('orden')->toString()
            : 'recientes';

        $estadisticas = [
            'activos' => ProyectoTitulacion::where('activo', true)->count(),
            'pendientes' => ProyectoTitulacion::where('activo', true)->where('estado', 'pendiente_analisis')->count(),
            'analizados' => ProyectoTitulacion::where('activo', true)->where('estado', 'analizado')->count(),
            'archivados' => ProyectoTitulacion::where('activo', false)->count(),
        ];

        $query = ProyectoTitulacion::with(['estudiante.carrera', 'estudiante.cuenta', 'documento'])
            ->where('activo', $vista === 'activos');

        if (auth()->user()->esUsuario()) {
            $query->whereHas('estudiante', fn ($estudiante) => $estudiante->where('user_id', auth()->id()));
        }

        if ($request->filled('carrera_id')) {
            $query->whereHas('estudiante', fn ($estudiante) => $estudiante->where('carrera_id', $request->integer('carrera_id')));
        }

        if ($request->filled('anio')) {
            $query->where('anio', $request->anio);
        }

        if ($request->filled('modalidad')) {
            $query->where('modalidad', $request->modalidad);
        }

        $periodicidad = $request->string('periodicidad')->toString();
        if (array_key_exists($periodicidad, Carrera::PERIODICIDADES)) {
            $query->whereHas('estudiante.carrera', fn ($carrera) => $carrera->where('periodicidad', $periodicidad));
        } else {
            $periodicidad = '';
        }

        if ($estado) {
            $query->where('estado', $estado);
        }

        if ($request->filled('buscar')) {
            $termino = $request->buscar;
            $query->where(function ($q) use ($termino) {
                $q->where('titulo', 'like', "%{$termino}%")
                    ->orWhereHas('estudiante', function ($q2) use ($termino) {
                        $q2->where('nombre', 'like', "%{$termino}%")
                            ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->where('name', 'like', "%{$termino}%"));
                    });
            });
        }

        match ($orden) {
            'antiguos' => $query->orderBy('anio')->orderBy('titulo'),
            'titulo_asc' => $query->orderBy('titulo'),
            'titulo_desc' => $query->orderByDesc('titulo'),
            default => $query->orderByDesc('anio')->orderByDesc('id'),
        };

        $proyectos = $query->paginate(10)->withQueryString();

        return view('proyectos.index', compact(
            'proyectos', 'carreras', 'anios', 'modalidades', 'periodosAcademicos', 'periodicidad', 'vista', 'estado', 'orden', 'estadisticas'
        ));
    }

    // Prepara los datos para registrar un proyecto.
    public function create(Request $request)
    {
        $carreras = Carrera::where('activo', true)->orderBy('nombre')->get();
        $estudianteSeleccionado = $request->old('estudiante_id')
            ? Estudiante::find($request->old('estudiante_id'))
            : null;
        $tutorSeleccionado = $request->old('tutor_id')
            ? Docente::find($request->old('tutor_id'))
            : null;
        $modalidades = ProyectoTitulacion::MODALIDADES;
        return view('proyectos.create', compact('carreras', 'estudianteSeleccionado', 'tutorSeleccionado', 'modalidades'));
    }

    // Valida el proyecto, guarda el PDF y extrae su texto.
    public function store(Request $request, TextoPdfService $textoPdf)
    {
        $validated = $request->validate([
            'titulo' => 'required|string|max:255',
            'resumen' => 'nullable|string',
            'modalidad' => ['required', Rule::in(array_keys(ProyectoTitulacion::MODALIDADES))],
            'carrera_id' => ['required', Rule::exists('carreras', 'id')->where(fn ($q) => $q->where('activo', true))],
            'estudiante_id' => ['required', Rule::exists('estudiantes', 'id')->where(fn ($q) => $q
                ->where('activo', true)
                ->where('carrera_id', $request->integer('carrera_id'))), Rule::unique('proyectos_titulacion', 'estudiante_id')],
            'tutor_id' => ['nullable', $this->reglaTutorParaCarrera($request->integer('carrera_id'))],
            'anio' => 'required|integer|min:2000|max:'.(date('Y') + 1),
            'documento' => 'required|file|mimes:pdf|max:51200',
        ]);

        DB::transaction(function () use ($validated, $request, $textoPdf) {
            $proyecto = ProyectoTitulacion::create([
                'titulo' => $validated['titulo'],
                'resumen' => $validated['resumen'] ?? null,
                'modalidad' => $validated['modalidad'],
                'estudiante_id' => $validated['estudiante_id'],
                'tutor_id' => $validated['tutor_id'] ?? null,
                'anio' => $validated['anio'],
                'estado' => 'pendiente_analisis',
            ]);

            $archivo = $request->file('documento');
            $ruta = $archivo->store('documentos', 'public');

            $texto = $textoPdf->extraer(Storage::disk('public')->path($ruta));

            Documento::create([
                'proyecto_id' => $proyecto->id,
                'nombre_archivo' => $archivo->getClientOriginalName(),
                'ruta_archivo' => $ruta,
                'tipo_archivo' => $archivo->getClientOriginalExtension(),
                'tamano_archivo' => $archivo->getSize(),
                'hash_archivo' => hash_file('sha256', $archivo->getRealPath()),
                'contenido_extraido' => $texto,
            ]);
        });

        return redirect()->route('proyectos.index')->with('success', 'Proyecto registrado correctamente.');
    }

    // Carga los datos actuales para editar el proyecto.
    public function edit(Request $request, ProyectoTitulacion $proyecto)
    {
        $carreraId = $proyecto->estudiante?->carrera_id;
        $carreras = Carrera::where(function ($query) use ($carreraId) {
            $query->where('activo', true)->orWhere('id', $carreraId);
        })->orderBy('nombre')->get();
        $estudianteSeleccionado = Estudiante::find($request->old('estudiante_id', $proyecto->estudiante_id));
        $tutorSeleccionado = $request->old('tutor_id', $proyecto->tutor_id)
            ? Docente::find($request->old('tutor_id', $proyecto->tutor_id))
            : null;
        $modalidades = ProyectoTitulacion::MODALIDADES;
        return view('proyectos.edit', compact('proyecto', 'carreras', 'estudianteSeleccionado', 'tutorSeleccionado', 'modalidades'));
    }

    // Actualiza los datos y, si llega otro PDF, invalida resultados anteriores.
    public function update(Request $request, ProyectoTitulacion $proyecto, TextoPdfService $textoPdf)
    {
        // Si conserva el estudiante actual, no lo bloquea por proyectos duplicados antiguos.
        $reglasEstudiante = ['required', Rule::exists('estudiantes', 'id')->where(fn ($q) => $q
            ->where('carrera_id', $request->integer('carrera_id'))
            ->where(fn ($estado) => $estado->where('activo', true)->orWhere('id', $proyecto->estudiante_id)))];

        if ((int) $request->input('estudiante_id') !== (int) $proyecto->estudiante_id) {
            $reglasEstudiante[] = Rule::unique('proyectos_titulacion', 'estudiante_id')->ignore($proyecto->id);
        }

        $validated = $request->validate([
            'titulo' => 'required|string|max:255',
            'resumen' => 'nullable|string',
            'modalidad' => ['required', Rule::in(array_keys(ProyectoTitulacion::MODALIDADES))],
            'carrera_id' => ['required', Rule::in([(string) $proyecto->estudiante?->carrera_id])],
            'estudiante_id' => $reglasEstudiante,
            'tutor_id' => ['nullable', $this->reglaTutorParaCarrera($request->integer('carrera_id'), $proyecto)],
            'anio' => 'required|integer|min:2000|max:'.(date('Y') + 1),
            'documento' => 'nullable|file|mimes:pdf|max:51200',
        ]);

        $archivo = $request->file('documento');
        unset($validated['documento']);
        unset($validated['carrera_id']);

        if (! $archivo) {
            $proyecto->update($validated);

            return redirect()->route('proyectos.index')->with('success', 'Proyecto actualizado correctamente.');
        }

        $rutaNueva = $archivo->store('documentos', 'public');
        $rutaAnterior = $proyecto->documento?->ruta_archivo;
        $reporteAnterior = $proyecto->reporte?->ruta_pdf;

        try {
            $texto = $textoPdf->extraer(Storage::disk('public')->path($rutaNueva));

            DB::transaction(function () use ($proyecto, $validated, $archivo, $rutaNueva, $texto) {
                $documentoId = $proyecto->documento?->id;
                if ($documentoId) {
                    Comparacion::where('documento_a_id', $documentoId)
                        ->orWhere('documento_b_id', $documentoId)
                        ->delete();
                }

                $proyecto->reporte()->delete();
                $proyecto->update([...$validated, 'estado' => 'pendiente_analisis']);
                $proyecto->documento()->updateOrCreate([], [
                    'nombre_archivo' => $archivo->getClientOriginalName(),
                    'ruta_archivo' => $rutaNueva,
                    'tipo_archivo' => $archivo->getClientOriginalExtension(),
                    'tamano_archivo' => $archivo->getSize(),
                    'hash_archivo' => hash_file('sha256', $archivo->getRealPath()),
                    'contenido_extraido' => $texto,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($rutaNueva);
            throw $exception;
        }

        if ($rutaAnterior && $rutaAnterior !== $rutaNueva) {
            Storage::disk('public')->delete($rutaAnterior);
        }
        if ($reporteAnterior) {
            Storage::disk('public')->delete($reporteAnterior);
        }

        return redirect()->route('proyectos.index')->with('success', 'Proyecto y documento actualizados. Los análisis anteriores fueron invalidados y deben ejecutarse nuevamente.');
    }

    // Cambia el estado del proyecto entre activo y archivado.
    public function toggleArchivado(ProyectoTitulacion $proyecto)
    {
        $proyecto->update(['activo' => ! $proyecto->activo]);

        return redirect()
            ->route('proyectos.index', ['vista' => $proyecto->activo ? 'activos' : 'archivados'])
            ->with('success', $proyecto->activo
                ? 'Proyecto restaurado y disponible nuevamente.'
                : 'Proyecto archivado. Sus documentos, análisis y reportes se conservaron.');
    }

    // Compara el proyecto contra proyectos activos de su carrera y modalidad.
    public function analizar(ProyectoTitulacion $proyecto, SeccionesDocumentoService $secciones)
    {
        if (! $proyecto->activo) {
            return redirect()->route('proyectos.index')->with('error', 'No se puede analizar un proyecto archivado. Restáuralo primero.');
        }

        $documento = $proyecto->documento;

        $contenidoPrincipal = $secciones->extraer((string) $documento?->contenido_extraido)['texto'];
        if (trim($contenidoPrincipal) === '') {
            return redirect()->route('proyectos.index')->with('error', 'No se reconoció contenido analizable. Revisa los encabezados de introducción, desarrollo o conclusiones del PDF.');
        }

        $otrosDocumentos = Documento::where('id', '!=', $documento->id)
            ->whereNotNull('contenido_extraido')
            ->where('contenido_extraido', '!=', '')
            ->whereHas('proyecto', function ($query) use ($proyecto) {
                $query->whereHas('estudiante', fn ($estudiante) => $estudiante->where('carrera_id', $proyecto->estudiante?->carrera_id))
                    ->where('modalidad', $proyecto->modalidad)
                    ->where('activo', true);
            })
            ->get();

        $textosComparables = $otrosDocumentos->mapWithKeys(fn (Documento $otro) => [
            $otro->id => $secciones->extraer((string) $otro->contenido_extraido)['texto'],
        ])->filter(fn ($texto) => trim($texto) !== '');

        if ($textosComparables->isEmpty()) {
            $proyecto->update(['estado' => 'analizado']);

            return redirect()->route('proyectos.resultados', $proyecto)->with('success', 'Análisis completado (todavía no hay otros proyectos de la misma carrera y modalidad con texto disponible para comparar).');
        }

        $servicio = new SimilitudService;

        Comparacion::where('documento_a_id', $documento->id)
            ->orWhere('documento_b_id', $documento->id)
            ->delete();

        foreach ($otrosDocumentos->whereIn('id', $textosComparables->keys()) as $otro) {
            $porcentaje = $servicio->compararTextos($contenidoPrincipal, $textosComparables[$otro->id])['porcentaje'];

            $idA = min($documento->id, $otro->id);
            $idB = max($documento->id, $otro->id);

            Comparacion::updateOrCreate(
                ['documento_a_id' => $idA, 'documento_b_id' => $idB],
                ['porcentaje_similitud' => $porcentaje, 'algoritmo_usado' => SeccionesDocumentoService::ALGORITMO]
            );
        }

        $proyecto->update(['estado' => 'analizado']);

        return redirect()->route('proyectos.resultados', $proyecto)->with('success', 'Análisis completado.');
    }

    // Muestra y filtra las coincidencias guardadas para este proyecto.
    public function resultados(Request $request, ProyectoTitulacion $proyecto)
    {
        $this->autorizarConsulta($proyecto);
        $documento = $proyecto->documento;

        if (! $documento) {
            return redirect()->route('proyectos.index')->with('error', 'Este proyecto no tiene documento asociado.');
        }

        $request->validate([
            'min' => ['nullable', 'numeric', 'between:0,100'],
            'max' => ['nullable', 'numeric', 'between:0,100', 'gte:min'],
        ]);

        $query = $this->comparacionesDeLaMismaModalidad($documento, $proyecto->modalidad)
            ->with(['documentoA.proyecto.estudiante.cuenta', 'documentoB.proyecto.estudiante.cuenta']);

        if ($request->filled('min')) {
            $query->where('porcentaje_similitud', '>=', $request->min);
        }

        if ($request->filled('max')) {
            $query->where('porcentaje_similitud', '<=', $request->max);
        }

        $mostrarTodos = $request->boolean('todos');
        $totalComparaciones = (clone $query)->count();
        $comparaciones = $query->orderByDesc('porcentaje_similitud')->orderBy('id')
            ->when(! $mostrarTodos, fn ($consulta) => $consulta->limit(10))
            ->get();

        return view('proyectos.resultados', compact('proyecto', 'documento', 'comparaciones', 'mostrarTodos', 'totalComparaciones'));
    }

    // Entrega el PDF solo si la cuenta tiene permiso para consultar el proyecto.
    public function verDocumento(ProyectoTitulacion $proyecto)
    {
        $this->autorizarConsulta($proyecto);
        $documento = $proyecto->documento;

        abort_if(! $documento, 404, 'El proyecto no tiene un documento asociado.');
        abort_unless(Storage::disk('public')->exists($documento->ruta_archivo), 404, 'El archivo PDF no existe en el almacenamiento.');

        return Storage::disk('public')->response(
            $documento->ruta_archivo,
            $documento->nombre_archivo,
            ['Content-Type' => 'application/pdf'],
            'inline'
        );
    }

    // Genera, guarda y descarga el reporte de similitud.
    public function reporte(ProyectoTitulacion $proyecto)
    {
        $this->autorizarConsulta($proyecto);

        $documento = $proyecto->documento;

        if (! $documento) {
            return redirect()->route('proyectos.index')->with('error', 'Este proyecto no tiene documento.');
        }

        $proyecto->load(['estudiante.carrera', 'estudiante.cuenta', 'tutor.cuenta']);

        $consultaComparaciones = $this->comparacionesDeLaMismaModalidad($documento, $proyecto->modalidad)
            ->with(['documentoA.proyecto.estudiante.cuenta', 'documentoB.proyecto.estudiante.cuenta'])
            ->orderByDesc('porcentaje_similitud');
        $totalComparaciones = (clone $consultaComparaciones)->count();
        $comparaciones = $consultaComparaciones->limit(5)->get();

        $pdf = Pdf::loadView('reportes.pdf', compact('proyecto', 'documento', 'comparaciones', 'totalComparaciones'));

        $nombreArchivo = 'reporte_'.$proyecto->id.'_'.Str::limit(Str::slug($proyecto->titulo), 120, '').'.pdf';
        $ruta = 'reportes/'.$nombreArchivo;

        Storage::disk('public')->put($ruta, $pdf->output());

        Reporte::updateOrCreate(
            ['proyecto_id' => $proyecto->id],
            ['generado_por' => auth()->id(), 'ruta_pdf' => $ruta]
        );

        return $pdf->download($nombreArchivo);
    }

    // Limita el reporte a comparaciones hechas entre la misma modalidad.
    private function comparacionesDeLaMismaModalidad(Documento $documento, string $modalidad)
    {
        return Comparacion::query()->where(function ($query) use ($documento, $modalidad) {
            $query->where(function ($comparacion) use ($documento, $modalidad) {
                $comparacion->where('documento_a_id', $documento->id)
                    ->whereHas('documentoB.proyecto', fn ($proyecto) => $proyecto->where('modalidad', $modalidad));
            })->orWhere(function ($comparacion) use ($documento, $modalidad) {
                $comparacion->where('documento_b_id', $documento->id)
                    ->whereHas('documentoA.proyecto', fn ($proyecto) => $proyecto->where('modalidad', $modalidad));
            });
        });
    }

    // Los estudiantes solo pueden consultar proyectos asociados a su cuenta.
    private function autorizarConsulta(ProyectoTitulacion $proyecto): void
    {
        $proyecto->loadMissing('estudiante');
        abort_if(
            auth()->user()->esUsuario() && $proyecto->estudiante?->user_id !== auth()->id(),
            403,
            'No tienes permiso para consultar este proyecto.'
        );
    }

    // Búsqueda dinámica para seleccionar estudiantes en formularios.
    public function buscarEstudiantes(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'carrera_id' => ['required', 'integer', 'exists:carreras,id'],
            'proyecto_id' => ['nullable', 'integer', 'exists:proyectos_titulacion,id'],
        ]);
        $termino = trim($validated['q'] ?? '');

        $estudiantes = Estudiante::where('activo', true)
            ->where('carrera_id', $validated['carrera_id'])
            ->whereDoesntHave('proyectos', fn ($proyectos) => $proyectos
                ->when($validated['proyecto_id'] ?? null, fn ($query, $proyectoId) => $query->where('id', '!=', $proyectoId)))
            ->when($termino !== '', fn ($query) => $query->where(function ($filtro) use ($termino) {
                $filtro->where('nombre', 'like', "%{$termino}%")
                    ->orWhere('codigo', 'like', "%{$termino}%")
                    ->orWhere('email', 'like', "%{$termino}%")
                    ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->where('name', 'like', "%{$termino}%")
                        ->orWhere('email', 'like', "%{$termino}%"));
            }))
            ->with('cuenta')
            ->orderBy('nombre')->limit(15)->get()
            ->map(fn ($estudiante) => [
                'id' => $estudiante->id,
                'label' => $estudiante->nombre,
                'meta' => collect([$estudiante->codigo, $estudiante->email])->filter()->join(' · '),
            ]);

        return response()->json(['data' => $estudiantes]);
    }

    // Busca tutores activos de la carrera seleccionada para el formulario.
    public function buscarDocentes(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'carrera_id' => ['required', 'integer', 'exists:carreras,id'],
        ]);
        $termino = trim($validated['q'] ?? '');

        $docentes = Docente::where('activo', true)
            ->whereHas('carreras', fn ($carrera) => $carrera->where('carreras.id', $validated['carrera_id']))
            ->when($termino !== '', fn ($query) => $query->where(function ($filtro) use ($termino) {
                $filtro->where('nombre', 'like', "%{$termino}%")
                    ->orWhere('codigo', 'like', "%{$termino}%")
                    ->orWhere('email', 'like', "%{$termino}%")
                    ->orWhereHas('cuenta', fn ($cuenta) => $cuenta->where('name', 'like', "%{$termino}%")
                        ->orWhere('email', 'like', "%{$termino}%"));
            }))
            ->with('cuenta')
            ->orderBy('nombre')->limit(15)->get()
            ->map(fn ($docente) => [
                'id' => $docente->id,
                'label' => $docente->nombre,
                'meta' => collect([$docente->codigo, $docente->email])->filter()->join(' · '),
            ]);

        return response()->json(['data' => $docentes]);
    }

    // Limita la selección a docentes asociados con la carrera del proyecto.
    private function reglaTutorParaCarrera(int $carreraId, ?ProyectoTitulacion $proyecto = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($carreraId, $proyecto) {
            if ($value === null || $value === '') {
                return;
            }

            $esValido = Docente::whereKey($value)
                ->whereHas('carreras', fn ($carrera) => $carrera->where('carreras.id', $carreraId))
                ->where(fn ($estado) => $estado->where('activo', true)
                    ->when($proyecto?->tutor_id, fn ($query, $tutorId) => $query->orWhere('id', $tutorId)))
                ->exists();

            if (! $esValido) {
                $fail('El docente tutor no está asignado a la carrera seleccionada.');
            }
        };
    }
}
