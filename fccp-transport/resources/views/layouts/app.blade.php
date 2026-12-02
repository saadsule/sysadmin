<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'FCCP Transport Management')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
    .swal2-container {
        z-index: 100000 !important;
    }
</style>
</head>
<body class="min-h-screen bg-[#f6f7f9] text-slate-900 antialiased">
    <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/95 backdrop-blur">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
            <div class="flex items-center gap-6">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3 shrink-0">
                    <img
                        src="{{ asset('images/fccp-logo.png') }}"
                        alt="Federal Constitutional Court of Pakistan Logo"
                        class="h-11 w-11 rounded-xl bg-white p-1 border border-slate-200/80 object-contain shadow-2xs"
                    >
                    <div class="leading-tight">
                        <span class="block text-sm font-bold text-slate-900">Transport Portal</span>
                        <span class="hidden sm:block text-[11px] text-slate-500">Federal Constitutional Court of Pakistan</span>
                    </div>
                </a>

                <nav class="hidden md:flex items-center gap-1 rounded-xl bg-slate-100 p-1 border border-slate-200/70">
                    <a href="{{ route('dashboard') }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold {{ request()->routeIs('dashboard') ? 'bg-white text-emerald-950 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                        Trips &amp; Dispatch
                    </a>

                    @if (auth()->user()->hasRole('staff', 'administrator', 'superadmin'))
                        <a href="{{ route('trips.create') }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold {{ request()->routeIs('trips.create') ? 'bg-white text-emerald-950 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                            Request Trip
                        </a>
                    @endif

                    @if (auth()->user()->hasRole('administrator', 'superadmin'))
                        <a href="{{ route('users.index') }}" class="rounded-lg px-3.5 py-1.5 text-xs font-semibold {{ request()->routeIs('users.index') ? 'bg-white text-emerald-950 shadow-xs' : 'text-slate-600 hover:text-slate-900' }}">
                            Users &amp; Roles
                        </a>
                    @endif

                    @if (in_array(auth()->user()->role, ['administrator', 'superadmin'], true))
                        <a
                            href="{{ route('fleet.index') }}"
                            class="rounded-full px-4 py-1.5 text-xs font-semibold transition {{ request()->routeIs('fleet.*') ? 'bg-white text-emerald-950 shadow-2xs' : 'text-slate-700 hover:text-emerald-950' }}"
                        >
                            Vehicles
                        </a>
                    @endif

                    @if (in_array(auth()->user()->role, ['administrator', 'superadmin'], true))
                        <a
                            href="{{ route('assignments.index') }}"
                            class="rounded-full px-4 py-1.5 text-xs font-semibold transition {{ request()->routeIs('assignments.*') ? 'bg-white text-emerald-950 shadow-2xs' : 'text-slate-700 hover:text-emerald-950' }}"
                        >
                            Vehicles Assignments
                        </a>
                    @endif
                </nav>
            </div>

            <!-- Right User Dropdown -->
            <div class="relative" id="user-menu-wrapper">
                <button
                    type="button"
                    id="user-menu-button"
                    aria-expanded="false"
                    aria-haspopup="true"
                    class="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-3 py-1.5 text-left transition cursor-pointer"
                >
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-900 text-xs font-bold text-amber-200">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </span>
                    <div class="leading-tight">
                        <p class="text-xs font-semibold text-slate-900">{{ auth()->user()->name }}</p>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-800">{{ auth()->user()->role }}</p>
                    </div>
                    <svg id="user-menu-chevron" class="h-4 w-4 text-slate-400 transition-transform" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                    </svg>
                </button>

                <div
                    id="user-menu-dropdown"
                    role="menu"
                    aria-labelledby="user-menu-button"
                    class="hidden absolute right-0 mt-2 w-56 origin-top-right rounded-xl border border-slate-200 bg-white py-1.5 shadow-lg ring-1 ring-black/5 z-50"
                >
                    <div class="px-3.5 py-2 border-b border-slate-100">
                        <p class="text-xs font-semibold text-slate-900 truncate">{{ auth()->user()->name }}</p>
                        <p class="text-[11px] text-slate-500 truncate">{{ auth()->user()->email }}</p>
                    </div>

                    <a
                        href="{{ route('profile.show') }}"
                        role="menuitem"
                        class="flex items-center gap-2.5 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:text-emerald-900 transition"
                    >
                        <span>My Profile</span>
                    </a>

                    <div class="my-1 border-t border-slate-100"></div>

                    <form method="POST" action="{{ route('logout') }}" role="none">
                        @csrf
                        <button
                            type="submit"
                            role="menuitem"
                            class="flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-xs font-semibold text-rose-700 hover:bg-rose-50 transition cursor-pointer"
                        >
                            <span>Log Out</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-8 space-y-6">
        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <ul class="list-disc list-inside space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        window.confirmFormSubmit = async (form, options = {}) => {
            if (!form) return false;

            if (typeof Swal === 'undefined') {
                if (window.confirm(options.fallbackText || 'Are you sure you want to proceed?')) {
                    form.submit();
                }
                return false;
            }

            const result = await Swal.fire({
                title: options.title || 'Are you sure?',
                text: options.text || 'Please confirm this action.',
                icon: options.icon || 'warning',
                showCancelButton: true,
                confirmButtonText: options.confirmButtonText || 'Yes, Confirm',
                cancelButtonText: options.cancelButtonText || 'Cancel',
                confirmButtonColor: options.confirmButtonColor || '#064e3b',
                cancelButtonColor: '#64748b',
                reverseButtons: true,
            });

            if (result.isConfirmed) {
                form.submit();
            }

            return false;
        };
    </script>
    <script>
        (() => {
            const wrapper = document.getElementById('user-menu-wrapper');
            const button = document.getElementById('user-menu-button');
            const dropdown = document.getElementById('user-menu-dropdown');
            const chevron = document.getElementById('user-menu-chevron');

            if (!wrapper || !button || !dropdown) return;

            const closeMenu = () => {
                dropdown.classList.add('hidden');
                button.setAttribute('aria-expanded', 'false');
                chevron?.classList.remove('rotate-180');
            };

            const toggleMenu = (event) => {
                event.stopPropagation();
                const isHidden = dropdown.classList.contains('hidden');
                if (isHidden) {
                    dropdown.classList.remove('hidden');
                    button.setAttribute('aria-expanded', 'true');
                    chevron?.classList.add('rotate-180');
                } else {
                    closeMenu();
                }
            };

            button.addEventListener('click', toggleMenu);

            document.addEventListener('click', (event) => {
                if (!wrapper.contains(event.target)) {
                    closeMenu();
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeMenu();
                }
            });
        })();
    </script>
</body>
</html>