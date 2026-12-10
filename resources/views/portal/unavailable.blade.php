@extends('portal.layout')

@section('title', $title)

@section('content')
<div class="mx-auto max-w-lg rounded-xl border border-gray-200 bg-white p-8 text-center shadow-sm">
    <h1 class="text-2xl font-bold text-gray-900">{{ $title }}</h1>
    <p class="mt-2 text-gray-600">{{ $message }}</p>
    <a href="{{ route('portal.invoices.index', ['aba' => 'pagas']) }}" class="portal-link mt-6 inline-flex min-h-11 items-center rounded-lg bg-azul-principal px-5 font-bold text-white hover:bg-azul-hover">Voltar às faturas</a>
</div>
@endsection
