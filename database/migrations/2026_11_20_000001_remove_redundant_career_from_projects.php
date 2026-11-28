<?php
// Actualiza la estructura de datos del sistema.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $projectsWithoutCareer = DB::table('proyectos_titulacion as proyectos')
            ->join('estudiantes', 'estudiantes.id', '=', 'proyectos.estudiante_id')
            ->whereNull('estudiantes.carrera_id')
            ->pluck('proyectos.id');

        if ($projectsWithoutCareer->isNotEmpty()) {
            throw new RuntimeException(
                'No se quitó proyectos_titulacion.carrera_id: los estudiantes de estos proyectos no tienen carrera asignada: '
                .$projectsWithoutCareer->implode(', ')
            );
        }

        // The student is the source of truth. Preserve all projects and related files,
        // updating legacy mismatches before removing the duplicated career column.
        $projectsWithCareerMismatch = DB::table('proyectos_titulacion as proyectos')
            ->join('estudiantes', 'estudiantes.id', '=', 'proyectos.estudiante_id')
            ->whereColumn('proyectos.carrera_id', '!=', 'estudiantes.carrera_id')
            ->select(['proyectos.id', 'estudiantes.carrera_id'])
            ->get();

        foreach ($projectsWithCareerMismatch as $project) {
            DB::table('proyectos_titulacion')
                ->where('id', $project->id)
                ->update(['carrera_id' => $project->carrera_id]);
        }

        Schema::table('proyectos_titulacion', function (Blueprint $table) {
            $table->dropForeign(['carrera_id']);
            $table->dropColumn('carrera_id');
        });
    }

    public function down(): void
    {
        $projectsWithoutCareer = DB::table('proyectos_titulacion as proyectos')
            ->join('estudiantes', 'estudiantes.id', '=', 'proyectos.estudiante_id')
            ->whereNull('estudiantes.carrera_id')
            ->pluck('proyectos.id');

        if ($projectsWithoutCareer->isNotEmpty()) {
            throw new RuntimeException(
                'No se puede restaurar proyectos_titulacion.carrera_id: estos estudiantes no tienen carrera asignada: '
                .$projectsWithoutCareer->implode(', ')
            );
        }

        Schema::table('proyectos_titulacion', function (Blueprint $table) {
            $table->unsignedBigInteger('carrera_id')->nullable()->after('modalidad');
        });

        $projects = DB::table('proyectos_titulacion as proyectos')
            ->join('estudiantes', 'estudiantes.id', '=', 'proyectos.estudiante_id')
            ->select(['proyectos.id', 'estudiantes.carrera_id'])
            ->get();

        foreach ($projects as $project) {
            DB::table('proyectos_titulacion')
                ->where('id', $project->id)
                ->update(['carrera_id' => $project->carrera_id]);
        }

        Schema::table('proyectos_titulacion', function (Blueprint $table) {
            $table->unsignedBigInteger('carrera_id')->nullable(false)->change();
            $table->foreign('carrera_id')->references('id')->on('carreras');
        });
    }
};
