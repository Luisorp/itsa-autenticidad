<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 32px 34px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 18px; margin: 0 0 5px; color: #075c3e; }
        h2 { font-size: 12px; margin: 20px 0 8px; }
        p { line-height: 1.45; }
        .subtitulo { color: #52616b; margin: 0 0 16px; }
        .datos { width: 100%; border-collapse: collapse; margin: 12px 0 18px; }
        .datos td { padding: 4px 7px 4px 0; }
        .resultados { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .resultados th, .resultados td { border: 1px solid #cbd5d1; padding: 7px; text-align: left; word-wrap: break-word; }
        .resultados th { background: #eaf2ee; color: #173d30; }
        .nota { margin-top: 14px; padding: 8px; background: #f1f5f4; color: #46534f; }
        .pie { margin-top: 20px; padding-top: 7px; border-top: 1px solid #cbd5d1; color: #65716c; font-size: 8px; }
    </style>
</head>
<body>
    <h1>Resumen comparativo de análisis</h1>
    <p class="subtitulo">Instituto Tecnológico Sacaba · Resumen de proyectos y sus coincidencias más altas</p>

    <table class="datos">
        <tr><td><strong>Carrera:</strong></td><td>{{ $carrera->nombre }}</td><td><strong>Modalidad:</strong></td><td>{{ $modalidadNombre }}</td></tr>
        <tr><td><strong>Gestión seleccionada:</strong></td><td>{{ $anio ?? 'Todas' }}</td><td><strong>Proyectos incluidos:</strong></td><td>{{ $filas->count() }}</td></tr>
        <tr><td><strong>Generado por:</strong></td><td>{{ auth()->user()->name }}</td><td><strong>Fecha:</strong></td><td>{{ $generadoEn->format('d/m/Y H:i') }}</td></tr>
    </table>

    <h2>Resumen de resultados guardados</h2>
    <table class="resultados">
        <thead>
            <tr>
                <th style="width: 22%">Proyecto</th>
                <th style="width: 18%">Estudiante</th>
                <th style="width: 19%">Modalidad</th>
                <th style="width: 8%">Gestión</th>
                <th style="width: 15%">Coincidencia más alta</th>
                <th style="width: 18%">Proyecto relacionado</th>
            </tr>
        </thead>
        <tbody>
            @foreach($filas as $fila)
                <tr>
                    <td>{{ $fila['proyecto']->titulo }}</td>
                    <td>{{ $fila['proyecto']->estudiante?->nombre ?? $fila['proyecto']->estudiante?->cuenta?->name ?? 'No registrado' }}</td>
                    <td>{{ $fila['proyecto']->modalidad_nombre }}</td>
                    <td>{{ $fila['proyecto']->anio }}</td>
                    <td>{{ $fila['porcentaje'] === null ? 'Sin resultados' : number_format($fila['porcentaje'], 2).'%' }}</td>
                    <td>{{ $fila['relacionado']?->titulo ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="pie">El porcentaje indica coincidencia textual y no constituye por sí solo una determinación de plagio. La valoración final corresponde a las personas evaluadoras.</p>
</body>
</html>
