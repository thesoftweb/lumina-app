@extends('portal.layout')

@section('title', 'Entrar')

@section('content')
<div class="mx-auto max-w-lg">
    <div class="rounded-2xl bg-white p-6 shadow-lg sm:p-10">
        <div class="mb-8 text-center">
            <p class="mb-2 text-xs font-bold uppercase tracking-[0.18em] text-verde-secundaria">Área da família</p>
            <h1 class="text-3xl font-bold text-azul-principal sm:text-4xl">Portal da Família</h1>
            <p class="mt-2 text-gray-600">Faturas, boletim, agenda e documentos dos seus filhos.</p>
        </div>

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        <form action="{{ route('portal.access') }}" method="POST" class="space-y-5">
            @csrf

            <div>
                <label for="document" class="mb-2 block font-bold text-gray-700">CPF do responsável</label>
                <input type="text" id="document" name="document" inputmode="numeric" autocomplete="off"
                    class="focus-azul w-full rounded-lg border border-gray-300 px-4 py-3 text-lg focus:outline-none"
                    placeholder="000.000.000-00" required maxlength="14" value="{{ old('document') }}" />
            </div>

            <div>
                <label for="birth_date" class="mb-2 block font-bold text-gray-700">Data de nascimento de um dos alunos</label>
                <input type="date" id="birth_date" name="birth_date" max="{{ now()->subDay()->toDateString() }}"
                    class="focus-azul w-full rounded-lg border border-gray-300 px-4 py-3 text-lg focus:outline-none" required />
                <p class="mt-2 text-sm text-gray-500">Serve para confirmar que é você. Pode ser a de qualquer filho matriculado.</p>
            </div>

            <button type="submit" class="portal-focus min-h-12 w-full rounded-lg bg-azul-principal px-6 py-3 text-lg font-bold text-white transition hover:bg-azul-hover">
                Entrar
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-gray-500">Não consegue entrar? Fale com a secretaria para conferir o cadastro.</p>
    </div>
</div>
@endsection

@section('extra_js')
<script>
    document.getElementById('document').addEventListener('input', (event) => {
        const digits = event.target.value.replace(/\D/g, '').slice(0, 11);
        event.target.value = digits
            .replace(/^(\d{3})(\d)/, '$1.$2')
            .replace(/^(\d{3})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d)/, '.$1-$2');
    });
</script>
@endsection
