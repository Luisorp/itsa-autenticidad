<?php
// Representa los datos académicos de un estudiante.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Estudiante extends Model
{
    protected $fillable = [
        'codigo',
        'nombre',
        'email',
        'carrera_id',
        'gestion_ingreso',
        'user_id',
        'activo',
    ];

    // Interpreta el estado activo como booleano.
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    // Usa los datos académicos y recurre a la cuenta si están vacíos.
    public function getNombreAttribute(?string $value): string
    {
        return filled($value) ? $value : ($this->cuenta?->name ?? '');
    }

    public function getEmailAttribute(?string $value): ?string
    {
        return filled($value) ? $value : $this->cuenta?->email;
    }

    // Relaciones académicas del estudiante y proyectos que tiene registrados.
    public function carrera()
    {
        return $this->belongsTo(Carrera::class);
    }

    public function cuenta()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function proyectos()
    {
        return $this->hasMany(ProyectoTitulacion::class, 'estudiante_id');
    }
}
