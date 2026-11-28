<?php
// Lista reportes y controla el acceso a sus archivos.

namespace App\Http\Controllers;

use App\Models\Reporte;
use Illuminate\Support\Facades\Storage;

class ReporteController extends Controller
{
    // Los usuarios ven solo reportes de sus proyectos; gestión ve el historial.
    public function index()
    {
        $query = Reporte::with(['proyecto', 'generadoPor'])->latest();

        if (auth()->user()->esUsuario()) {
            $query->whereHas('proyecto.estudiante', fn ($estudiante) => $estudiante->where('user_id', auth()->id()));
        }

        $reportes = $query->paginate(10);

        return view('reportes.index', compact('reportes'));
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
