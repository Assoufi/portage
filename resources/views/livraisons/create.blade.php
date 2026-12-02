@extends('layouts.app')

@section('title', 'Créer un Bon de Livraison')

@section('header')
    <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        Créer un nouveau bon de livraison
    </h2>
@endsection

@section('content')
    <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
        <div class="p-6">
            <form method="POST" action="{{ route('livraisons.store') }}">
                @csrf

                @include('livraisons.form')

                <div class="mt-6 flex justify-end space-x-3">
                    <a href="{{ route('livraisons.index') }}"
                       class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                        Annuler
                    </a>
                    <button type="submit"
                            class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                        Créer le bon de livraison
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
