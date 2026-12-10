@php
    $portalCompanyName = rescue(fn () => \App\Models\Company::current()?->name, null, false) ?: 'Centro Educacional Criança Inteligente';
    $menu = [
        ['route' => 'portal.show', 'label' => 'Início', 'active' => ['portal.show']],
        ['route' => 'portal.invoices.index', 'label' => 'Faturas', 'active' => ['portal.invoices.index']],
        ['route' => 'portal.enrollments.index', 'label' => 'Alunos', 'active' => ['portal.enrollments.index']],
        ['route' => 'portal.agendas.index', 'label' => 'Agenda', 'active' => ['portal.agendas.index', 'portal.agendas.show']],
        ['route' => 'portal.profile', 'label' => 'Meus dados', 'active' => ['portal.profile']],
    ];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Portal da Família') · {{ $portalCompanyName }}</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        "azul-principal": "#0094d2",
                        "azul-hover": "#0077a8",
                        "azul-claro": "#e6f3f9",
                        "verde-principal": "#4caf50",
                        "verde-hover": "#3d8b40",
                        "verde-claro": "#e8f5e9",
                        "verde-secundaria": "#2e7d32",
                        "laranja-accent": "#fff3e0",
                    },
                },
            },
        };
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Nunito:wght@700;800&display=swap" rel="stylesheet" />

    <style>
        body { font-family: "Inter", sans-serif; }
        h1, h2, h3 { font-family: "Nunito", "Inter", sans-serif; }
        .focus-azul:focus { border-color: #0094d2; box-shadow: 0 0 0 3px rgba(0, 148, 210, 0.2); }
        .portal-link:focus-visible, .portal-focus:focus-visible { outline: 3px solid rgba(0, 148, 210, 0.35); outline-offset: 2px; }
        .portal-nav::-webkit-scrollbar { display: none; }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; } }
    </style>

    @yield('extra_css')
</head>

<body class="flex min-h-screen flex-col bg-gray-50 text-gray-800">
    <header class="sticky top-0 z-40 w-full border-b border-gray-200 bg-white">
        <div class="mx-auto flex h-20 max-w-6xl items-center justify-between gap-4 px-4">
            <a href="{{ isset($portalCustomer) ? route('portal.show') : route('portal.login') }}" class="portal-link flex items-center rounded" aria-label="Início do Portal da Família">
                <img src="{{ asset('assets/images/positive.png') }}" alt="{{ $portalCompanyName }}" class="hidden h-16 md:block" />
                <img src="{{ asset('assets/images/logo_mobile.png') }}" alt="{{ $portalCompanyName }}" class="h-14 md:hidden" />
            </a>

            @isset($portalCustomer)
                <div class="flex items-center gap-3">
                    <span class="hidden text-sm text-gray-600 sm:inline">Olá, <strong class="text-gray-900">{{ \Illuminate\Support\Str::before(trim($portalCustomer->name), ' ') }}</strong></span>
                    <form method="POST" action="{{ route('portal.logout') }}">
                        @csrf
                        <button type="submit" class="portal-focus inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-bold text-gray-700 transition hover:border-azul-principal hover:text-azul-principal">
                            Sair
                        </button>
                    </form>
                </div>
            @else
                <a href="/" class="portal-link rounded font-bold text-azul-principal hover:text-azul-hover">← Site da escola</a>
            @endisset
        </div>

        @isset($portalCustomer)
            <nav aria-label="Áreas do portal" class="border-t border-gray-100">
                <ul class="portal-nav mx-auto flex max-w-6xl overflow-x-auto px-1 sm:gap-1 sm:px-2 [scrollbar-width:none]">
                    @foreach ($menu as $item)
                        @php($active = request()->routeIs(...$item['active']))
                        <li class="flex-none">
                            <a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
                                class="portal-link inline-flex min-h-12 items-center whitespace-nowrap border-b-2 px-2 text-sm font-bold transition sm:px-3 {{ $active ? 'border-azul-principal text-azul-principal' : 'border-transparent text-gray-600 hover:text-azul-principal' }}">
                                {{ $item['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endisset
    </header>

    <main class="flex-1 py-6 md:py-10">
        <div class="mx-auto max-w-6xl px-4">
            @if (session('status'))
                <p role="status" class="mb-6 rounded-xl border border-green-200 bg-verde-claro px-4 py-3 text-sm font-semibold text-verde-secundaria">{{ session('status') }}</p>
            @endif

            @yield('content')
        </div>
    </main>

    <footer class="mt-10 bg-azul-principal text-white">
        <div class="mx-auto max-w-6xl px-4 py-6 text-center text-sm">
            © {{ now()->year }} {{ $portalCompanyName }}
        </div>
    </footer>

    @yield('extra_js')
</body>

</html>
