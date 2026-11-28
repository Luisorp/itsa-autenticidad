<x-app-layout>
{{-- Formulario para modificar una carrera. --}}
    <x-slot name="header">
        <h2>Editar carrera</h2>
    </x-slot>

    <div class="container py-4">
        <form action="{{ route('carreras.update', $carrera) }}" method="POST">
            @csrf
            @method('PUT')

            <div class="mb-3">
                <label for="nombre" class="form-label">Nombre</label>
                <input type="text" name="nombre" id="nombre" class="form-control @error('nombre') is-invalid @enderror" value="{{ old('nombre', $carrera->nombre) }}">
                @error('nombre')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="mb-3">
                <label for="codigo" class="form-label">Código</label>
                <input type="text" name="codigo" id="codigo" class="form-control @error('codigo') is-invalid @enderror" value="{{ old('codigo', $carrera->codigo) }}">
                @error('codigo')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="mb-3">
                <label for="periodicidad" class="form-label">Periodo académico de la carrera</label>
                <select name="periodicidad" id="periodicidad" class="form-select @error('periodicidad') is-invalid @enderror" required>
                    @foreach(\App\Models\Carrera::PERIODICIDADES as $valor => $nombre)
                        <option value="{{ $valor }}" @selected(old('periodicidad', $carrera->periodicidad) === $valor)>{{ $nombre }}</option>
                    @endforeach
                </select>
                @error('periodicidad')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">El cambio también se reflejará en los proyectos asociados a esta carrera.</div>
            </div>

            <button type="submit" class="btn btn-primary">Actualizar</button>
            <a href="{{ route('carreras.index') }}" class="btn btn-secondary">Cancelar</a>
        </form>
    </div>
</x-app-layout>
