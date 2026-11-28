{{-- Pantalla para editar un tutor y mostrar sus campos. --}}
<x-app-layout><x-slot name="header"><h2>Editar docente tutor</h2></x-slot><div class="container py-4"><form method="POST" action="{{ route('docentes.update', $docente) }}">@csrf @method('PUT') @include('docentes._form', ['textoBoton' => 'Actualizar docente'])</form></div></x-app-layout>
