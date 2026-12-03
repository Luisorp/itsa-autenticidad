<?php
// Lista reportes y controla el acceso a sus archivos.

namespace App\Http\Controllers;

use App\Models\Carrera;
use App\Models\ProyectoTitulacion;
use App\Models\Reporte;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReporteController extends Controller
{
    // Los usuarios ven solo reportes de sus proyectos; gestión ve el historial.
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'carrera_id' => ['nullable', 'integer', 'exists:carreras,id'],
            'modalidad' => ['nullable', 'in:'.implode(',', array_keys(ProyectoTitulacion::MODALIDADES))],
            'fecha_desde' => ['nullable', 'date_format:Y-m-d'],
            'fecha_hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
        ]);

        $query = Reporte::with(['proyecto.estudiante.carrera', 'generadoPor'])->latest();

        if (auth()->user()->esUsuario()) {
            $query->whereHas('proyecto.estudiante', fn ($estudiante) => $estudiante->where('user_id', auth()->id()));
        } else {
            // Estos filtros solo refinan el historial; no crean reportes ni cambian los existentes.
            $query->when($filtros['buscar'] ?? null, function ($query, $buscar) {
                $query->whereHas('proyecto', function ($proyecto) use ($buscar) {
                    $proyecto->where('titulo', 'like', "%{$buscar}%")
                        ->orWhereHas('estudiante', fn ($estudiante) => $estudiante
                            ->where('nombre', 'like', "%{$buscar}%")
                            ->orWhere('codigo', 'like', "%{$buscar}%"));
                });
            });

            $query->when($filtros['carrera_id'] ?? null, fn ($query, $carreraId) =>
                $query->whereHas('proyecto.estudiante', fn ($estudiante) => $estudiante->where('carrera_id', $carreraId))
            );
            $query->when($filtros['modalidad'] ?? null, fn ($query, $modalidad) =>
                $query->whereHas('proyecto', fn ($proyecto) => $proyecto->where('modalidad', $modalidad))
            );
            $query->when($filtros['fecha_desde'] ?? null, fn ($query, $fecha) => $query->whereDate('updated_at', '>=', $fecha));
            $query->when($filtros['fecha_hasta'] ?? null, fn ($query, $fecha) => $query->whereDate('updated_at', '<=', $fecha));
        }

        $reportes = $query->paginate(10)->withQueryString();
        $carreras = auth()->user()->esUsuario() ? collect() : Carrera::orderBy('nombre')->get(['id', 'nombre']);
        $modalidades = ProyectoTitulacion::MODALIDADES;

        return view('reportes.index', compact('reportes', 'carreras', 'modalidades'));
    }

    // Autoriza la consulta y entrega el archivo PDF guardado.
    public function verArchivo(Reporte $reporte)
    {
        $reporte->loadMissing('proyecto.estudiante');
        abort_if(
            auth()->user()->esUsuario() && $reporte->proyecto?->estudiante?->user_id !== auth()->id(),
            403,
            'No tienes permiso para consultar este reporte.'
        );

        abort_unless(Storage::disk('public')->exists($reporte->ruta_pdf), 404, 'El archivo del reporte no existe en el almacenamiento.');

        return Storage::disk('public')->response(
            $reporte->ruta_pdf,
            basename($reporte->ruta_pdf),
            ['Content-Type' => 'application/pdf'],
            'inline'
        );
    }
}
