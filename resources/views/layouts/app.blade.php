
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">

    <title>@yield('title', 'SmartLighting')</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="app-shell text-slate-800">

@php
    $navigation = [
        ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'images/dashboard-icon.png', 'icon_image' => true],
        ['label' => 'Device Management', 'route' => 'devices', 'icon' => 'images/devices-icon.png', 'icon_image' => true],
        ['label' => 'Energy Analytics', 'route' => 'energy.analytics', 'icon' => 'images/energy-icon.png', 'icon_image' => true],
        ['label' => 'Motion History', 'route' => 'motion.history', 'icon' => 'images/motion-icon.png', 'icon_image' => true],
        ['label' => 'Settings', 'route' => 'settings', 'icon' => 'images/settings-icon.png', 'icon_image' => true],
    ];
@endphp

<div class="min-h-screen">

    <!-- Desktop Sidebar -->
    <aside class="app-sidebar hidden lg:flex fixed inset-y-0 left-0 z-40 w-64 flex-col text-white p-6">

        <h1 class="text-2xl font-bold mb-10">
            SmartLighting
        </h1>

        <nav class="space-y-3">

            @foreach($navigation as $item)
                <a href="{{ route($item['route']) }}"
                   aria-current="{{ request()->routeIs($item['route']) ? 'page' : 'false' }}"
                   class="flex items-center gap-3 p-3 rounded-lg transition
                   {{ request()->routeIs($item['route'])
                        ? 'bg-blue-600 text-white'
                        : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">

                    @if(!empty($item['icon_image']))
                        <span class="block h-6 w-6 bg-current"
                              style="-webkit-mask: url('{{ asset($item['icon']) }}') center / contain no-repeat; mask: url('{{ asset($item['icon']) }}') center / contain no-repeat;"></span>
                    @else
                        <span class="text-xl">{{ $item['icon'] }}</span>
                    @endif

                    <span>{{ $item['label'] }}</span>

                </a>
            @endforeach

        </nav>
    </aside>


    <!-- Main Content -->
    <main class="min-h-screen p-4 pb-28 sm:p-5 sm:pb-28 lg:ml-64 lg:p-12">

        <header class="app-header mb-8 flex items-start justify-between gap-4">
            <div class="min-w-0 flex-1">
                <h2 class="text-2xl md:text-3xl font-bold tracking-tight">
                    @yield('heading', 'Dashboard')
                </h2>

                <p class="text-sm md:text-base text-slate-500 mt-1">
                    Smart Motion-Based Lighting Control System
                </p>
            </div>

            @auth
                <form class="shrink-0" method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="app-button app-button-secondary px-4 py-2 text-sm font-semibold">
                        Logout
                    </button>
                </form>
            @endauth
        </header>

        @yield('content')

        <footer class="text-center text-sm text-slate-400 mt-10">
            Smart Lighting IoT System | Prototype Dashboard
        </footer>

    </main>


    <!-- Mobile Bottom Navigation -->
    <nav class="app-mobile-nav lg:hidden fixed bottom-0 left-0 right-0 z-50
        text-white border-t">

        <div class="grid grid-cols-5">

            @foreach($navigation as $item)
                <a href="{{ route($item['route']) }}"
                   aria-current="{{ request()->routeIs($item['route']) ? 'page' : 'false' }}"
                   class="flex flex-col items-center justify-center
                   gap-1 py-3 px-1 text-center transition
                   {{ request()->routeIs($item['route'])
                        ? 'text-blue-400 bg-slate-800'
                        : 'text-slate-300 hover:bg-slate-800' }}">

                    @if(!empty($item['icon_image']))
                        <span class="block h-6 w-6 bg-current"
                              style="-webkit-mask: url('{{ asset($item['icon']) }}') center / contain no-repeat; mask: url('{{ asset($item['icon']) }}') center / contain no-repeat;"></span>
                    @else
                        <span class="text-xl leading-none">
                            {{ $item['icon'] }}
                        </span>
                    @endif

                    <span class="text-[10px] leading-tight font-medium">
                        {{ $item['label'] === 'Device Management' ? 'Device' :
                           ($item['label'] === 'Energy Analytics' ? 'Energy' :
                           ($item['label'] === 'Motion History' ? 'Motion' :
                           $item['label'])) }}
                    </span>

                </a>
            @endforeach

        </div>
    </nav>

</div>

@stack('scripts')



</body>
</html>
