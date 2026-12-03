<x-app-layout>
{{-- Lista los reportes disponibles para la cuenta. --}}
    <x-slot name="header"><div class="page-title"><h2>Reportes generados</h2><span>{{ Auth::user()->esUsuario() ? 'Resultados de tus proyectos' : 'Historial institucional de reportes' }}</span></div></x-slot>

    <div class="container-fluid">
        {{-- El listado se limita a los reportes que el servidor autorizó para la cuenta. --}}
        @if(!Auth::user()->esUsuario())
            <div class="d-flex justify-content-end mb-3">
                <a class="btn btn-primary" href="{{ route('reportes.agrupado') }}"><i class="bi bi-file-earmark-bar-graph me-1"></i> Resumen comparativo</a>
            </div>
            <form method="GET" action="{{ route('reportes.index') }}" class="catalog-filters report-filters mb-3">
                <div class="catalog-search">
                    <label for="buscar" class="form-label">Buscar proyecto o estudiante</label>
                    <div class="input-group"><span class="input-group-text"><i class="bi bi-search"></i></span><input id="buscar" type="search" name="buscar" class="form-control" value="{{ request('buscar') }}" placeholder="Título, nombre o código"></div>
                </div>
                <div>
                    <label for="carrera_id" class="form-label">Carrera</label>
                    <select id="carrera_id" name="carrera_id" class="form-select">
                        <option value="">Todas</option>
                        @foreach($carreras as $carrera)
                            <option value="{{ $carrera->id }}" @selected((string) request('carrera_id') === (string) $carrera->id)>{{ $carrera->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="modalidad" class="form-label">Modalidad</label>
                    <select id="modalidad" name="modalidad" class="form-select">
                        <option value="">Todas</option>
                        @foreach($modalidades as $codigo => $nombre)
                            <option value="{{ $codigo }}" @selected(request('modalidad') === $codigo)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fecha_desde" class="form-label">Generado desde</label>
                    <input id="fecha_desde" type="date" name="fecha_desde" class="form-control" value="{{ request('fecha_desde') }}">
                </div>
                <div>
                    <label for="fecha_hasta" class="form-label">Generado hasta</label>
                    <input id="fecha_hasta" type="date" name="fecha_hasta" class="form-control" value="{{ request('fecha_hasta') }}">
                </div>
                <div class="catalog-filter-actions">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filtrar</button>
                    <a class="btn btn-outline-secondary" href="{{ route('reportes.index') }}">Limpiar</a>
                </div>
            </form>
        @endif

        <table role="table" class="table mobile-record-table table-bordered">
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">Proyecto</th>
                    <th scope="col" role="columnheader">Carrera</th>
                    <th scope="col" role="columnheader">Modalidad</th>
                    <th scope="col" role="columnheader">Generado por</th>
                    <th scope="col" role="columnheader">Fecha</th>
                    <th scope="col" role="columnheader">Descarga</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
                @forelse($reportes as $reporte)
                    <tr role="row">
                        <td role="cell" data-label="Proyecto">{{ $reporte->proyecto->titulo }}</td>
                        <td role="cell" data-label="Carrera">{{ $reporte->proyecto->estudiante?->carrera?->nombre ?? 'No definida' }}</td>
                        <td role="cell" data-label="Modalidad">{{ $reporte->proyecto->modalidad_nombre }}</td>
                        <td role="cell" data-label="Generado por">{{ $reporte->generadoPor->name }}</td>
                        <td role="cell" data-label="Fecha">{{ $reporte->updated_at->format('d/m/Y H:i') }}</td>
                        <td role="cell" data-label="Descarga">
                            @if($reporte->archivo_disponible)
                                <a href="{{ route('reportes.archivo', $reporte) }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf me-1"></i>Ver PDF</a>
                            @else
                                <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle me-1"></i>PDF no disponible</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr role="row"><td role="cell" colspan="6" class="text-center">No hay reportes que coincidan con los filtros seleccionados.</td></tr>
                @endforelse
            </tbody>
        </table>

        {{ $reportes->links() }}
    </div>
</x-app-layout>
