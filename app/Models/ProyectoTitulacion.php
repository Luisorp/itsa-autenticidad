<?php
// Define los datos y relaciones de un proyecto.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProyectoTitulacion extends Model
{
    public const MODALIDADES = [
        'proyecto_grado' => 'Proyecto de grado',
        'sociocomunitario_productivo' => 'Proyecto sociocomunitario productivo',
        'emprendimiento_productivo' => 'Proyecto de emprendimiento productivo',
        'trabajo_dirigido_externo' => 'Trabajo dirigido externo',
    ];

    protected $table = 'proyectos_titulacion';

    protected $fillable = [
        'titulo',
        'resumen',
        'modalidad',
        'estudiante_id',
        'tutor_id',
        'anio',
        'estado',
        'activo',
    ];

    // Interpreta el estado activo como booleano.
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    // Convierte el código interno de modalidad en su nombre visible.
    public function getModalidadNombreAttribute(): string
    {
        return self::MODALIDADES[$this->modalidad] ?? 'Modalidad no definida';
    }

    // Obtiene el período desde la carrera del estudiante.
    public function getPeriodoAcademicoNombreAttribute(): string
    {
        return $this->carrera?->periodicidad_nombre ?? 'No definida';
    }

    // La carrera se deriva del estudiante y no se duplica en el proyecto.
    public function getCarreraAttribute(): ?Carrera
    {
        return $this->estudiante?->carrera;
    }

    // Atajo para consultar el identificador de la carrera derivada.
    public function getCarreraIdAttribute(): ?int
    {
        return $this->estudiante?->carrera_id;
    }

    // Relaciones del proyecto con sus participantes y archivos generados.
    public function estudiante()
    {
        return $this->belongsTo(Estudiante::class, 'estudiante_id');
    }

    public function tutor()
    {
        return $this->belongsTo(Docente::class, 'tutor_id');
    }

    public function documento()
    {
        return $this->hasOne(Documento::class, 'proyecto_id');
    }

    public function reporte()
    {
        return $this->hasOne(Reporte::class, 'proyecto_id');
    }
}
