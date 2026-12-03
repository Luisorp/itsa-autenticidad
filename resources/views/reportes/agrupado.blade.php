<x-app-layout>
    <x-slot name="header">
        <div class="page-title">
            <h2>Resumen comparativo de proyectos</h2>
            <span>Resumen de resultados ya calculados por el sistema</span>
        </div>
    </x-slot>

    <div class="container-fluid">
        <div class="alert alert-info" role="note">
            Este informe no vuelve a analizar los PDF ni guarda un nuevo reporte individual. Resume la coincidencia más alta que ya está registrada para cada proyecto analizado.
        </div>

        <form method="GET" action="{{ route('reportes.agrupado') }}" class="catalog-filters report-filters mb-3">
            <div>
                <label for="carrera_id" class="form-label">Carrera <span aria-hidden="true">*</span></label>
                <select id="carrera_id" name="carrera_id" class="form-select" required>
                    <option value="">Selecciona una carrera</option>
                    @foreach($carreras as $opcionCarrera)
                        <option value="{{ $opcionCarrera->id }}" @selected((string) request('carrera_id') === (string) $opcionCarrera->id)>{{ $opcionCarrera->nombre }}</option>
                    @endforeach
                </select>
                @error('carrera_id') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="modalidad" class="form-label">Modalidad</label>
                <select id="modalidad" name="modalidad" class="form-select">
                    <option value="">Todas las modalidades</option>
                    @foreach($modalidades as $codigo => $nombre)
                        <option value="{{ $codigo }}" @selected(request('modalidad') === $codigo)>{{ $nombre }}</option>
                    @endforeach
                </select>
                @error('modalidad') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
            </div>
            <div>
                <label for="anio" class="form-label">Gestión del proyecto</label>
                <input id="anio" type="number" min="2000" max="{{ now()->year + 1 }}" name="anio" class="form-control" value="{{ request('anio') }}" placeholder="Todas">
                @error('anio') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
            </div>
            <div class="catalog-filter-actions">
                <button class="btn btn-primary" type="submit"><i class="bi bi-eye me-1"></i> Ver vista previa</button>
                <a class="btn btn-outline-secondary" href="{{ route('reportes.agrupado') }}">Limpiar</a>
            </div>
        </form>

        @isset($filas)
            <section aria-labelledby="resumen-informe">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h3 id="resumen-informe" class="h5 mb-1">Vista previa</h3>
                        <p class="mb-0 text-muted">
                            {{ $carrera->nombre }} · {{ $modalidadNombre }} · Gestión {{ $anio ?? 'todas' }}
                            · {{ $filas->count() }} {{ $filas->count() === 1 ? 'proyecto' : 'proyectos' }} analizados
                        </p>
                    </div>
                    @if($filas->isNotEmpty())
                        <form method="GET" action="{{ route('reportes.agrupado.pdf') }}">
                            <input type="hidden" name="carrera_id" value="{{ $carrera->id }}">
                            <input type="hidden" name="modalidad" value="{{ request('modalidad') }}">
                            @if($anio)<input type="hidden" name="anio" value="{{ $anio }}">@endif
                            <button class="btn btn-success" type="submit"><i class="bi bi-file-earmark-pdf me-1"></i> Descargar informe PDF</button>
                        </form>
                    @endif
                </div>

                <div class="alert alert-secondary" role="note">
                    La gestión filtra los proyectos mostrados. Para hallar la coincidencia más alta de cada uno, se consideran sus comparaciones guardadas de la misma carrera y modalidad, aunque el proyecto relacionado sea de otra gestión.
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead>
                            <tr>
                                <th scope="col">Proyecto</th>
                                <th scope="col">Estudiante</th>
                                <th scope="col">Modalidad</th>
                                <th scope="col">Gestión</th>
                                <th scope="col">Coincidencia más alta</th>
                                <th scope="col">Proyecto relacionado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($filas as $fila)
                                <tr>
                                    <td>{{ $fila['proyecto']->titulo }}</td>
                                    <td>{{ $fila['proyecto']->estudiante?->nombre ?? $fila['proyecto']->estudiante?->cuenta?->name ?? 'No registrado' }}</td>
                                    <td>{{ $fila['proyecto']->modalidad_nombre }}</td>
                                    <td>{{ $fila['proyecto']->anio }}</td>
                                    <td>{{ $fila['porcentaje'] === null ? 'Sin resultados' : number_format($fila['porcentaje'], 2).'%' }}</td>
                                    <td>{{ $fila['relacionado']?->titulo ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center">No se encontraron proyectos activos y analizados con documento para esos filtros.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endisset
    </div>
</x-app-layout>
