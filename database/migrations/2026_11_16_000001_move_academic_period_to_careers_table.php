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
        Schema::table('carreras', function (Blueprint $table) {
            $table->string('periodicidad', 20)->default('anual')->after('codigo');
        });

        // If a career has at least one semester-based project, its periodicity is semestral.
        $carrerasSemestrales = DB::table('proyectos_titulacion')
            ->whereIn('periodo_academico', ['semestre_i', 'semestre_ii'])
            ->distinct()
            ->pluck('carrera_id');

        if ($carrerasSemestrales->isNotEmpty()) {
            DB::table('carreras')
                ->whereIn('id', $carrerasSemestrales)
                ->update(['periodicidad' => 'semestral']);
        }

        Schema::table('proyectos_titulacion', function (Blueprint $table) {
            $table->dropColumn('periodo_academico');
        });
    }

    public function down(): void
    {
        Schema::table('proyectos_titulacion', function (Blueprint $table) {
            $table->string('periodo_academico', 20)->nullable()->after('anio');
        });

        foreach (DB::table('proyectos_titulacion as proyectos')
            ->join('carreras', 'proyectos.carrera_id', '=', 'carreras.id')
            ->select('proyectos.id', 'carreras.periodicidad')
            ->get() as $proyecto) {
            // The old schema distinguished Semester I and II; don't invent which one on rollback.
            DB::table('proyectos_titulacion')
                ->where('id', $proyecto->id)
                ->update(['periodo_academico' => $proyecto->periodicidad === 'anual' ? 'anual' : null]);
        }

        Schema::table('carreras', function (Blueprint $table) {
            $table->dropColumn('periodicidad');
        });
    }
};
