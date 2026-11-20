<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Carrera extends Model
{
    public const PERIODICIDADES = [
        'anual' => 'Anual',
        'semestral' => 'Semestral',
    ];

    protected $fillable = ['nombre', 'codigo', 'periodicidad', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function getPeriodicidadNombreAttribute(): string
    {
        return self::PERIODICIDADES[$this->periodicidad] ?? 'No definida';
    }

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
