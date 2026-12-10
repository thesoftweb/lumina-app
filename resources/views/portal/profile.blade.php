@extends('portal.layout')

@section('title', 'Meus dados')

@section('content')
@php
    use App\Services\Portal\PortalAuth;
@endphp

<div class="mb-6 md:mb-8">
    <h1 class="text-3xl font-bold text-azul-principal">Meus dados</h1>
    <p class="mt-1 text-gray-600">Mantenha o celular e o e-mail em dia para receber avisos e cobranças.</p>
</div>

<div class="grid gap-6 lg:grid-cols-2">
    <section aria-labelledby="titulo-cadastro" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <h2 id="titulo-cadastro" class="mb-4 text-xl font-bold text-gray-900">Cadastro atual</h2>
        <dl class="space-y-3 text-sm">
            <div><dt class="text-gray-500">Nome</dt><dd class="font-bold text-gray-900">{{ $customer->name }}</dd></div>
            <div><dt class="text-gray-500">CPF</dt><dd class="font-bold text-gray-900">{{ PortalAuth::formatDocument($customer->document) }}</dd></div>
            <div><dt class="text-gray-500">Celular</dt><dd class="font-bold text-gray-900">{{ $customer->phone ?: 'Não informado' }}</dd></div>
            <div><dt class="text-gray-500">E-mail</dt><dd class="font-bold text-gray-900">{{ $customer->email ?: 'Não informado' }}</dd></div>
        </dl>
        <p class="mt-4 text-sm text-gray-500">Para mudar nome, CPF ou endereço, fale com a secretaria.</p>
    </section>

    <section aria-labelledby="titulo-atualizar" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <h2 id="titulo-atualizar" class="mb-1 text-xl font-bold text-gray-900">Atualizar contato</h2>
        <p class="mb-4 text-sm text-gray-600">A secretaria confere e atualiza o cadastro. Preencha só o que mudou.</p>

        @if ($pending)
            <div role="status" class="mb-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <p class="font-bold">Atualização enviada em {{ $pending->created_at->format('d/m/Y') }}, aguardando a secretaria:</p>
                <ul class="mt-1 list-disc pl-5">
                    @if ($pending->phone)<li>Celular: {{ $pending->phone }}</li>@endif
                    @if ($pending->email)<li>E-mail: {{ $pending->email }}</li>@endif
                </ul>
                <p class="mt-2">Se enviar outra, ela substitui esta.</p>
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="mb-4 rounded-lg border border-red-300 bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('portal.profile.update') }}" class="space-y-4">
            @csrf
            <div>
                <label for="phone" class="mb-1 block font-bold text-gray-700">Novo celular (com DDD)</label>
                <input type="tel" id="phone" name="phone" inputmode="tel" autocomplete="tel" maxlength="15" value="{{ old('phone') }}" placeholder="(00) 00000-0000"
                    class="focus-azul w-full rounded-lg border border-gray-300 px-4 py-3 focus:outline-none" />
            </div>
            <div>
                <label for="email" class="mb-1 block font-bold text-gray-700">Novo e-mail</label>
                <input type="email" id="email" name="email" autocomplete="email" maxlength="255" value="{{ old('email') }}" placeholder="nome@exemplo.com"
                    class="focus-azul w-full rounded-lg border border-gray-300 px-4 py-3 focus:outline-none" />
            </div>
            <div>
                <label for="notes" class="mb-1 block font-bold text-gray-700">Observação <span class="font-normal text-gray-500">(opcional)</span></label>
                <textarea id="notes" name="notes" rows="2" maxlength="500" class="focus-azul w-full rounded-lg border border-gray-300 px-4 py-3 focus:outline-none">{{ old('notes') }}</textarea>
            </div>
            <button type="submit" class="portal-focus min-h-12 w-full rounded-lg bg-azul-principal px-6 font-bold text-white transition hover:bg-azul-hover sm:w-auto">Enviar para a secretaria</button>
        </form>
    </section>
</div>
@endsection

@section('extra_js')
<script>
    document.getElementById('phone').addEventListener('input', (event) => {
        const d = event.target.value.replace(/\D/g, '').slice(0, 11);
        event.target.value = d.length > 10
            ? d.replace(/^(\d{2})(\d{5})(\d{0,4}).*/, '($1) $2-$3')
            : d.replace(/^(\d{2})(\d{4})(\d{0,4}).*/, '($1) $2-$3').replace(/^(\d{0,2})$/, '$1');
    });
</script>
@endsection
