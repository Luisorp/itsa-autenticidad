<?php
// Representa los datos académicos de un tutor.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Docente extends Model
{
    protected $fillable = [
        'codigo',
        'nombre',
        'email',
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

    // Relaciones de acceso, tutorías y carreras asignadas.
    public function cuenta()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function proyectosTutorados()
    {
        return $this->hasMany(ProyectoTitulacion::class, 'tutor_id');
    }

    public function carreras()
    {
        return $this->belongsToMany(Carrera::class, 'carrera_docente');
    }
}
