<?php
// Resume en un PDF los resultados ya guardados para un grupo de proyectos.

namespace App\Http\Controllers;

use App\Models\Carrera;
use App\Models\Comparacion;
use App\Models\ProyectoTitulacion;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class InformeAgrupadoController extends Controller
{
    // Muestra filtros y, cuando se seleccionan, una vista previa del resumen.
    public function index(Request $request)
    {
        $carreras = Carrera::orderBy('nombre')->get(['id', 'nombre']);
        $modalidades = ProyectoTitulacion::MODALIDADES;

        if (! $request->query->has('carrera_id') && ! $request->query->has('modalidad')) {
            return view('reportes.agrupado', compact('carreras', 'modalidades'));
        }

        $datos = $this->datosDelInforme($request);

        return view('reportes.agrupado', compact('carreras', 'modalidades') + $datos);
    }

    // Genera el PDF a partir de los mismos filtros y datos de la vista previa.
    public function descargar(Request $request)
    {
        $datos = $this->datosDelInforme($request);
        $pdf = Pdf::loadView('reportes.agrupado-pdf', $datos)->setPaper('a4', 'landscape');
        $nombre = 'informe-proyectos-'.now()->format('Ymd-His').'.pdf';

        return $pdf->download($nombre);
    }

    // Resume el mayor porcentaje guardado para cada proyecto del grupo elegido.
    private function datosDelInforme(Request $request): array
    {
        $filtros = $request->validate([
            'carrera_id' => ['required', 'integer', 'exists:carreras,id'],
            'modalidad' => ['nullable', 'in:'.implode(',', array_keys(ProyectoTitulacion::MODALIDADES))],
            'anio' => ['nullable', 'integer', 'min:2000', 'max:'.(now()->year + 1)],
        ]);

        $carrera = Carrera::findOrFail($filtros['carrera_id']);
        $proyectos = ProyectoTitulacion::query()
            ->with(['estudiante.carrera', 'documento'])
            ->where('activo', true)
            ->where('estado', 'analizado')
            ->when($filtros['modalidad'] ?? null, fn ($query, $modalidad) => $query->where('modalidad', $modalidad))
            ->whereHas('estudiante', fn ($estudiante) => $estudiante->where('carrera_id', $filtros['carrera_id']))
            ->whereHas('documento')
            ->when($filtros['anio'] ?? null, fn ($query, $anio) => $query->where('anio', $anio))
            ->orderBy('titulo')
            ->get();

        $porProyecto = $proyectos->mapWithKeys(fn (ProyectoTitulacion $proyecto) => [
            $proyecto->id => [
                'proyecto' => $proyecto,
                'porcentaje' => null,
                'relacionado' => null,
            ],
        ]);

        $documentoIds = $proyectos->pluck('documento.id')->filter()->values();
        if ($documentoIds->isNotEmpty()) {
            $comparaciones = Comparacion::query()
                ->with(['documentoA.proyecto.estudiante', 'documentoB.proyecto.estudiante'])
                ->where(fn ($query) => $query
                    ->whereIn('documento_a_id', $documentoIds)
                    ->orWhereIn('documento_b_id', $documentoIds))
                ->get();

            foreach ($comparaciones as $comparacion) {
                $proyectoA = $comparacion->documentoA?->proyecto;
                $proyectoB = $comparacion->documentoB?->proyecto;

                foreach ([[$proyectoA, $proyectoB], [$proyectoB, $proyectoA]] as [$proyecto, $otro]) {
                    if (! $proyecto || ! $otro || ! $porProyecto->has($proyecto->id)) {
                        continue;
                    }

                    // Conserva solo pares de la misma carrera y modalidad que el análisis institucional.
                    if ($proyecto->modalidad !== $otro->modalidad || $proyecto->carrera_id !== $otro->carrera_id) {
                        continue;
                    }

                    $actual = $porProyecto->get($proyecto->id);
                    $porcentaje = (float) $comparacion->porcentaje_similitud;
                    if ($actual['porcentaje'] === null || $porcentaje > $actual['porcentaje']) {
                        $actual['porcentaje'] = $porcentaje;
                        $actual['relacionado'] = $otro;
                        $porProyecto->put($proyecto->id, $actual);
                    }
                }
            }
        }

        $filas = $porProyecto->values()->sort(function (array $a, array $b) {
            if ($a['porcentaje'] === $b['porcentaje']) {
                return strcasecmp($a['proyecto']->titulo, $b['proyecto']->titulo);
            }

            if ($a['porcentaje'] === null) {
                return 1;
            }
            if ($b['porcentaje'] === null) {
                return -1;
            }

            return $b['porcentaje'] <=> $a['porcentaje'];
        })->values();

        $modalidadSeleccionada = $filtros['modalidad'] ?? null;

        return [
            'carrera' => $carrera,
            'modalidad' => $modalidadSeleccionada,
            'modalidadNombre' => $modalidadSeleccionada !== null
                ? ProyectoTitulacion::MODALIDADES[$modalidadSeleccionada]
                : 'Todas las modalidades',
            'anio' => $filtros['anio'] ?? null,
            'filas' => $filas,
            'generadoEn' => now(),
        ];
    }
}
