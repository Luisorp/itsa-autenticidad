<?php
// Representa una carrera y sus datos académicos.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Carrera extends Model
{
    public const PERIODICIDADES = [
        'anual' => 'Anual',
        'semestral' => 'Semestral',
    ];

    protected $fillable = ['nombre', 'codigo', 'periodicidad', 'activo'];

    // Convierte el estado activo a verdadero o falso al leerlo de la base.
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    // Devuelve la periodicidad legible para mostrarla en las pantallas.
    public function getPeriodicidadNombreAttribute(): string
    {
        return self::PERIODICIDADES[$this->periodicidad] ?? 'No definida';
    }

    // Relaciones académicas usadas para consultar cuentas y registros asociados.
    public function usuarios()
    {
        return $this->hasMany(User::class);
    }

    public function proyectos()
    {
        return $this->hasMany(ProyectoTitulacion::class);
    }

    public function estudiantes()
    {
        return $this->hasMany(Estudiante::class);
    }

    public function docentes()
    {
        return $this->belongsToMany(Docente::class, 'carrera_docente');
    }
}
