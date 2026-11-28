<?php
// Genera y permite descargar copias SQL.

namespace App\Http\Controllers;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;

class RespaldoController extends Controller
{
    // Prepara la carpeta privada donde se guardan las copias SQL.
    protected function rutaRespaldos(): string
    {
        $ruta = config('filesystems.backups_path', storage_path('app/respaldos'));

        if (! File::isDirectory($ruta)) {
            File::makeDirectory($ruta, 0755, true);
        }

        return $ruta;
    }

    // Muestra las copias existentes para que el administrador las descargue.
    public function index()
    {
        $archivos = collect(File::files($this->rutaRespaldos()))
            ->sortByDesc(fn ($archivo) => $archivo->getMTime())
            ->map(fn ($archivo) => [
                'nombre' => $archivo->getFilename(),
                'tamano' => round($archivo->getSize() / 1024, 1),
                'fecha' => date('d/m/Y H:i', $archivo->getMTime()),
            ]);

        return view('respaldos.index', compact('archivos'));
    }

    // Exporta los registros de las tablas principales a un archivo SQL.
    public function generar()
    {
        $nombreArchivo = 'respaldo_' . now()->format('Y-m-d_His_u') . '.sql';
        $ruta = $this->rutaRespaldos() . DIRECTORY_SEPARATOR . $nombreArchivo;

        // Ordena las tablas para exportar primero las principales y luego sus dependencias.
        $tablas = ['carreras', 'users', 'estudiantes', 'docentes', 'carrera_docente', 'proyectos_titulacion', 'documentos', 'comparaciones', 'reportes'];
        $mysql = DB::getDriverName() === 'mysql';
        $pdo = DB::connection()->getPdo();

        $sql = "-- Respaldo generado el " . now()->format('d/m/Y H:i:s') . "\n";
        // Desactiva temporalmente las restricciones para poder restaurar las relaciones.
        $sql .= $mysql ? "SET FOREIGN_KEY_CHECKS=0;\n\n" : "PRAGMA foreign_keys=OFF;\n\n";
        foreach (array_reverse($tablas) as $tabla) {
            $sql .= "DELETE FROM `{$tabla}`;\n";
        }
        $sql .= "\n";

        foreach ($tablas as $tabla) {
            $filas = DB::table($tabla)->get();

            if ($filas->isEmpty()) {
                continue;
            }

            $sql .= "-- Tabla: {$tabla}\n";

            // Convierte cada fila en una sentencia INSERT compatible con el motor activo.
            foreach ($filas as $fila) {
                $datos = (array) $fila;
                $columnas = array_keys($datos);
                $valores = array_map(function ($valor) use ($pdo) {
                    return is_null($valor) ? 'NULL' : $pdo->quote((string) $valor);
                }, array_values($datos));

                $sql .= "INSERT INTO `{$tabla}` (`" . implode('`, `', $columnas) . "`) VALUES (" . implode(', ', $valores) . ");\n";
            }

            $sql .= "\n";
        }

        $sql .= $mysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : "PRAGMA foreign_keys=ON;\n";

        File::put($ruta, $sql);

        return redirect()->route('respaldos.index')->with('success', 'Respaldo generado correctamente.');
    }

    // Comprueba que el archivo exista antes de enviarlo al navegador.
    public function descargar(string $archivo)
    {
        $ruta = $this->rutaRespaldos() . DIRECTORY_SEPARATOR . basename($archivo);

        if (! File::exists($ruta)) {
            abort(404);
        }

        return response()->download($ruta);
    }
}
