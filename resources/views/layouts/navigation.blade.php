{{-- resources/views/layouts/navigation.blade.php --}}
<nav x-data="{ open: false }" class="bg-white border-b border-gray-100">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}">
                        <x-application-logo class="block h-9 w-auto fill-current text-gray-800" />
                    </a>
                </div>
                
                <!-- Navigation Links -->
                <div class="hidden space-x-8 sm:-my-px sm:ml-10 sm:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        Dashboard
                    </x-nav-link>
                    
                    <!-- Menu Missions (même modèle que le dropdown utilisateur) -->
                    <div class="flex items-center">
                        <x-dropdown align="left" width="w-56">
                            <x-slot name="trigger">
                                <button class="inline-flex items-center px-1 pt-1 border-b-2 text-sm font-medium leading-5 transition duration-150 ease-in-out focus:outline-none {{ request()->routeIs('missions.*') || request()->routeIs('stats.prestations-non-declarees') || request()->routeIs('stats.missions-terminees') || request()->routeIs('commandes.*') ? 'border-indigo-400 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                                    <span>Missions</span>
                                    <svg class="fill-current h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </x-slot>

                            <x-slot name="content">
                                <x-dropdown-link :href="route('missions.index')"
                                                 class="{{ request()->routeIs('missions.index') ? 'bg-gray-100' : '' }}">
                                    Gestion
                                </x-dropdown-link>
                                <x-dropdown-link :href="route('stats.prestations-non-declarees')"
                                                 class="{{ request()->routeIs('stats.prestations-non-declarees') ? 'bg-gray-100' : '' }}">
                                    Prestations non déclarées
                                </x-dropdown-link>
                                <x-dropdown-link :href="route('stats.missions-terminees')"
                                                 class="{{ request()->routeIs('stats.missions-terminees') ? 'bg-gray-100' : '' }}">
                                    Missions Terminées
                                </x-dropdown-link>
                                <x-dropdown-link :href="route('commandes.index')"
                                                 class="{{ request()->routeIs('commandes.*') ? 'bg-gray-100' : '' }}">
                                    Commandes
                                </x-dropdown-link>
                            </x-slot>
                        </x-dropdown>
                    </div>
                    
                    <x-nav-link :href="route('consultants.index')" :active="request()->routeIs('consultants.*')">
                        Consultants
                    </x-nav-link>
                    
                    <x-nav-link :href="route('clients.index')" :active="request()->routeIs('clients.*')">
                        Clients
                    </x-nav-link>
                    
                    <x-nav-link :href="route('fournisseurs.index')" :active="request()->routeIs('fournisseurs.*')">
                        Fournisseurs
                    </x-nav-link>
                    
                    <!-- Menu Comptabilité (même modèle que le dropdown utilisateur) -->
                    <div class="flex items-center">
                        <x-dropdown align="left" width="w-56">
                            <x-slot name="trigger">
                                <button class="inline-flex items-center px-1 pt-1 border-b-2 text-sm font-medium leading-5 transition duration-150 ease-in-out focus:outline-none {{ request()->routeIs('paiements.*') || request()->routeIs('repartitions.*') ? 'border-indigo-400 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                                    <span>Comptabilité</span>
                                    <svg class="fill-current h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </x-slot>

                            <x-slot name="content">
                                <x-dropdown-link :href="route('paiements.index')"
                                                 class="{{ request()->routeIs('paiements.*') ? 'bg-gray-100' : '' }}">
                                    Paiements
                                </x-dropdown-link>
                                <x-dropdown-link :href="route('repartitions.index')"
                                                 class="{{ request()->routeIs('repartitions.*') ? 'bg-gray-100' : '' }}">
                                    Répartitions
                                </x-dropdown-link>
                            </x-slot>
                        </x-dropdown>
                    </div>

                    <!-- Menu Factures (factures + bons de livraison) -->
                    <div class="flex items-center">
                        <x-dropdown align="left" width="w-56">
                            <x-slot name="trigger">
                                <button class="inline-flex items-center px-1 pt-1 border-b-2 text-sm font-medium leading-5 transition duration-150 ease-in-out focus:outline-none {{ request()->routeIs('factures.*') || request()->routeIs('livraisons.*') || request()->routeIs('devis.*') || request()->routeIs('avoirs.*') ? 'border-indigo-400 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                                    <span>Factures</span>
                                    <svg class="fill-current h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </x-slot>

                            <x-slot name="content">
                                <x-dropdown-link :href="route('factures.index')"
                                                 class="{{ request()->routeIs('factures.*') && !request()->routeIs('factures.non-reglees') ? 'bg-gray-100' : '' }}">
                                    Factures
                                </x-dropdown-link>
                                <x-dropdown-link :href="route('factures.non-reglees')"
                                                 class="{{ request()->routeIs('factures.non-reglees') ? 'bg-gray-100' : '' }}">
                                    Factures non réglées
                                </x-dropdown-link>
                                <form method="POST" action="{{ route('factures.synchroniser-missions') }}" data-sync-missions>
                                    @csrf
                                    <button type="submit" class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 transition duration-150 ease-in-out">
                                        Synchroniser Missions
                                    </button>
                                </form>
                                <x-dropdown-link :href="route('livraisons.index')"
                                                 class="{{ request()->routeIs('livraisons.*') ? 'bg-gray-100' : '' }}">
                                    Bon Livraison
                                </x-dropdown-link>
                                <x-dropdown-link :href="route('devis.index')"
                                                 class="{{ request()->routeIs('devis.*') ? 'bg-gray-100' : '' }}">
                                    Devis
                                </x-dropdown-link>
                                <x-dropdown-link :href="route('avoirs.index')"
                                                 class="{{ request()->routeIs('avoirs.*') ? 'bg-gray-100' : '' }}">
                                    Avoirs
                                </x-dropdown-link>
                            </x-slot>
                        </x-dropdown>
                    </div>

                    <!-- Menu Documents (même modèle que le dropdown utilisateur) -->
                    <div class="flex items-center">
                        <x-dropdown align="left" width="w-56">
                            <x-slot name="trigger">
                                <button class="inline-flex items-center px-1 pt-1 border-b-2 text-sm font-medium leading-5 transition duration-150 ease-in-out focus:outline-none {{ request()->routeIs('attestations.*') || request()->routeIs('database.*') ? 'border-indigo-400 text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                                    <span>Documents</span>
                                    <svg class="fill-current h-4 w-4 ml-1" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </x-slot>

                            <x-slot name="content">
                                <x-dropdown-link :href="route('attestations.index')"
                                                 class="{{ request()->routeIs('attestations.*') ? 'bg-gray-100' : '' }}">
                                    Attestation de mission
                                </x-dropdown-link>
                                @if(auth()->user()?->is_admin)
                                    <x-dropdown-link :href="route('database.index')"
                                                     class="{{ request()->routeIs('database.*') ? 'bg-gray-100' : '' }}">
                                        Database
                                    </x-dropdown-link>
                                @endif
                            </x-slot>
                        </x-dropdown>
                    </div>
                </div>
            </div>
            
            <!-- Settings Dropdown -->
            <div class="hidden sm:flex sm:items-center sm:ml-6">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 bg-white hover:text-gray-700 focus:outline-none transition ease-in-out duration-150">
                            <div>{{ Auth::user()->name }}</div>
                            <div class="ml-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>
                    
                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            Mon Profil
                        </x-dropdown-link>
                        
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                Déconnexion
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>
            
            <!-- Hamburger -->
            <div class="-mr-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>
    
    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                Dashboard
            </x-responsive-nav-link>
            <!-- Sous-menu Missions responsive -->
            <div x-data="{ missionsOpen: false }" @click.outside="missionsOpen = false" @keydown.escape.stop="missionsOpen = false">
                <button @click="missionsOpen = !missionsOpen"
                        class="w-full flex items-center justify-between px-4 py-2 text-base font-medium text-gray-500 hover:text-gray-700 hover:bg-gray-100 focus:outline-none transition duration-150">
                    <span>Missions</span>
                    <svg class="w-4 h-4 transition-transform" :class="{'rotate-180': missionsOpen}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <div x-show="missionsOpen" x-transition class="pl-4" style="display: none;">
                    <x-responsive-nav-link :href="route('missions.index')" :active="request()->routeIs('missions.index')">
                        Gestion
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('stats.prestations-non-declarees')" :active="request()->routeIs('stats.prestations-non-declarees')">
                        Prestations non déclarées
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('stats.missions-terminees')" :active="request()->routeIs('stats.missions-terminees')">
                        Missions Terminées
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('commandes.index')" :active="request()->routeIs('commandes.*')">
                        Commandes
                    </x-responsive-nav-link>
                </div>
            </div>

            <x-responsive-nav-link :href="route('consultants.index')" :active="request()->routeIs('consultants.*')">
                Consultants
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('clients.index')" :active="request()->routeIs('clients.*')">
                Clients
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('fournisseurs.index')" :active="request()->routeIs('fournisseurs.*')">
                Fournisseurs
            </x-responsive-nav-link>
            <!-- Sous-menu Comptabilité responsive -->
            <div x-data="{ comptabiliteOpen: false }" @click.outside="comptabiliteOpen = false" @keydown.escape.stop="comptabiliteOpen = false">
                <button @click="comptabiliteOpen = !comptabiliteOpen"
                        class="w-full flex items-center justify-between px-4 py-2 text-base font-medium {{ request()->routeIs('paiements.*') || request()->routeIs('repartitions.*') ? 'text-gray-900' : 'text-gray-500 hover:text-gray-700' }} hover:bg-gray-100 focus:outline-none transition duration-150">
                    <span>Comptabilité</span>
                    <svg class="w-4 h-4 transition-transform" :class="{'rotate-180': comptabiliteOpen}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <div x-show="comptabiliteOpen" x-transition class="pl-4" style="display: none;">
                    <x-responsive-nav-link :href="route('paiements.index')" :active="request()->routeIs('paiements.*')">
                        Paiements
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('repartitions.index')" :active="request()->routeIs('repartitions.*')">
                        Répartitions
                    </x-responsive-nav-link>
                    
                </div>
            </div>

            <!-- Sous-menu Factures responsive -->
            <div x-data="{ facturesOpen: false }" @click.outside="facturesOpen = false" @keydown.escape.stop="facturesOpen = false">
                <button @click="facturesOpen = !facturesOpen"
                        class="w-full flex items-center justify-between px-4 py-2 text-base font-medium {{ request()->routeIs('factures.*') || request()->routeIs('livraisons.*') || request()->routeIs('devis.*') || request()->routeIs('avoirs.*') ? 'text-gray-900' : 'text-gray-500 hover:text-gray-700' }} hover:bg-gray-100 focus:outline-none transition duration-150">
                    <span>Factures</span>
                    <svg class="w-4 h-4 transition-transform" :class="{'rotate-180': facturesOpen}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <div x-show="facturesOpen" x-transition class="pl-4" style="display: none;">
                    <x-responsive-nav-link :href="route('factures.index')" :active="request()->routeIs('factures.*') && !request()->routeIs('factures.non-reglees')">
                        Factures
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('factures.non-reglees')" :active="request()->routeIs('factures.non-reglees')">
                        Factures non réglées
                    </x-responsive-nav-link>
                    <form method="POST" action="{{ route('factures.synchroniser-missions') }}" data-sync-missions>
                        @csrf
                        <button type="submit" class="block w-full ps-3 pe-4 py-2 border-l-4 border-transparent text-start text-base font-medium text-gray-600 hover:text-gray-800 hover:bg-gray-50 hover:border-gray-300 focus:outline-none focus:text-gray-800 focus:bg-gray-50 focus:border-gray-300 transition duration-150 ease-in-out">
                            Synchroniser Missions
                        </button>
                    </form>
                    <x-responsive-nav-link :href="route('livraisons.index')" :active="request()->routeIs('livraisons.*')">
                        Bon Livraison
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('devis.index')" :active="request()->routeIs('devis.*')">
                        Devis
                    </x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('avoirs.index')" :active="request()->routeIs('avoirs.*')">
                        Avoirs
                    </x-responsive-nav-link>
                </div>
            </div>

            <!-- Sous-menu Documents responsive -->
            <div x-data="{ documentsOpen: false }" @click.outside="documentsOpen = false" @keydown.escape.stop="documentsOpen = false">
                <button @click="documentsOpen = !documentsOpen"
                        class="w-full flex items-center justify-between px-4 py-2 text-base font-medium {{ request()->routeIs('attestations.*') || request()->routeIs('database.*') ? 'text-gray-900' : 'text-gray-500 hover:text-gray-700' }} hover:bg-gray-100 focus:outline-none transition duration-150">
                    <span>Documents</span>
                    <svg class="w-4 h-4 transition-transform" :class="{'rotate-180': documentsOpen}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <div x-show="documentsOpen" x-transition class="pl-4" style="display: none;">
                    <x-responsive-nav-link :href="route('attestations.index')" :active="request()->routeIs('attestations.*')">
                        Attestation de mission
                    </x-responsive-nav-link>
                    
                    @if(auth()->user()?->is_admin)
                        <x-responsive-nav-link :href="route('database.index')" :active="request()->routeIs('database.*')">
                            Database
                        </x-responsive-nav-link>
                    @endif
                </div>
            </div>
        </div>
        
        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800">{{ Auth::user()->name }}</div>
                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
            </div>
            
            <div class="mt-3 space-y-1">
                <x-responsive-nav-link :href="route('profile.edit')">
                    Mon Profil
                </x-responsive-nav-link>
                
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-responsive-nav-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                        Déconnexion
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>

<script>
    document.addEventListener('submit', function (event) {
        const form = event.target.closest('form[data-sync-missions]');
        if (!form || !window.axios) return;

        if (!window.confirm('Rattacher les factures non rattachées à leurs missions ?')) {
            event.preventDefault();
            return;
        }

        event.preventDefault();

        const bouton = form.querySelector('button[type="submit"]');
        if (bouton) {
            bouton.disabled = true;
            bouton.classList.add('opacity-50', 'cursor-wait');
        }

        axios.post(form.action, {})
            .then(function ({ data }) {
                if (data.rattachees > 0) {
                    window.notify?.success(data.message);
                } else {
                    window.notify?.warning(data.message);
                }
            })
            .catch(function (err) {
                window.notify?.error(err?.response?.data?.message || 'Erreur lors de la synchronisation des missions.');
            })
            .finally(function () {
                if (bouton) {
                    bouton.disabled = false;
                    bouton.classList.remove('opacity-50', 'cursor-wait');
                }
            });
    });
</script>