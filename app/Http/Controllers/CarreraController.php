<?php
// Administra carreras y periodos académicos.

namespace App\Http\Controllers;

use App\Models\Carrera;
use Illuminate\Http\Request;

class CarreraController extends Controller
{
    // Muestra las carreras registradas.
    public function index()
    {
        $carreras = Carrera::orderBy('nombre')->paginate(10);
        return view('carreras.index', compact('carreras'));
    }

    // Abre el formulario de registro.
    public function create()
    {
        return view('carreras.create');
    }

    // Valida y guarda una carrera nueva.
    public function store(Request $request)
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:255|unique:carreras,nombre',
            'codigo' => 'nullable|string|max:20|unique:carreras,codigo',
            'periodicidad' => ['required', 'in:'.implode(',', array_keys(Carrera::PERIODICIDADES))],
        ]);

        Carrera::create($validated);

        return redirect()->route('carreras.index')->with('success', 'Carrera creada correctamente.');
    }

    // Carga una carrera para mostrar su formulario de edición.
    public function edit(Carrera $carrera)
    {
        return view('carreras.edit', compact('carrera'));
    }

    // Actualiza los datos académicos de la carrera.
    public function update(Request $request, Carrera $carrera)
    {
        $validated = $request->validate([
            'nombre' => 'required|string|max:255|unique:carreras,nombre,' . $carrera->id,
            'codigo' => 'nullable|string|max:20|unique:carreras,codigo,' . $carrera->id,
            'periodicidad' => ['required', 'in:'.implode(',', array_keys(Carrera::PERIODICIDADES))],
        ]);

        $carrera->update($validated);

        return redirect()->route('carreras.index')->with('success', 'Carrera actualizada correctamente.');
    }

    // Desactiva o reactiva sin borrar los registros relacionados.
    public function toggleActivo(Carrera $carrera)
    {
        $carrera->update(['activo' => ! $carrera->activo]);

        return redirect()->route('carreras.index')->with('success', $carrera->activo ? 'Carrera activada.' : 'Carrera desactivada. Sus datos históricos se conservaron.');
    }
}
