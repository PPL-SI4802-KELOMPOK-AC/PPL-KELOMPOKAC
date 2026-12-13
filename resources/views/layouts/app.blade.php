<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c3d5b">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <meta name="description" content="TerangDesa — jelajahi wilayah pendataan kebutuhan listrik di Jawa Barat.">
    <title>@yield('title', 'TerangDesa')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $usesTopNavigation = !auth()->check() || auth()->user()->role !== 'pemerintah' || request()->routeIs('home');
@endphp
<body class="@yield('body-class'){{ $usesTopNavigation ? ' top-navigation-page' : '' }}">
    <a class="skip-link" href="#konten">Lewati ke konten</a>
    @unless(request()->routeIs('home', 'wilayah.index', 'wilayah.map', 'progres.*', 'login', 'pengajuan.*', 'pemerintah.dashboard'))
        <div class="ambient" aria-hidden="true"><div class="ambient__back"></div><div class="ambient__front"></div><div class="ambient__cursor"></div></div>
    @endunless
    @unless($usesTopNavigation)
    <button class="drawer-backdrop" data-drawer-close aria-label="Tutup menu navigasi" hidden></button>
    <aside id="sidebar" class="sidebar" aria-label="Menu aplikasi TerangDesa" tabindex="-1">
        <button class="button drawer-close" data-drawer-close type="button" hidden>Tutup menu ×</button>
        <a class="brand" href="{{ route('home') }}" aria-label="TerangDesa, beranda">
            <span class="brand__symbol" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg></span>
            <span class="brand__text">TerangDesa<small>PEMETAAN &amp; PENGAJUAN PLTS</small></span>
        </a>
        <p class="sidebar-label">RUANG KERJA</p>
        <nav aria-label="Navigasi utama">
            @can('staff.permission', 'dashboard.view')
            <a href="{{ route('pemerintah.dashboard') }}" @if(request()->routeIs('pemerintah.dashboard')) aria-current="page" @endif><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Dashboard</a>
            @endcan
            @if(!auth()->check() || auth()->user()->role === 'masyarakat')
                <a href="{{ route('pengajuan.lokasi') }}" @if(request()->routeIs('pengajuan.*') && !request()->routeIs('pengajuan.riwayat')) aria-current="page" @endif><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 21s7-6 7-12a7 7 0 0 0-14 0c0 6 7 12 7 12Z"/><circle cx="12" cy="9" r="2"/></svg>Pengajuan PLTS</a>
            @endif
            @can('staff.permission', 'wilayah.view')<a href="{{ route('wilayah.index') }}" @if(request()->routeIs('wilayah.index')) aria-current="page" @endif><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/></svg>Data wilayah</a>@endcan
            <a href="{{ route('pemerintah.kandidat-prioritas.kelola') }}" @if(request()->routeIs('pemerintah.kandidat-prioritas.kelola')) aria-current="page" @endif>
                <svg class="lucide-list-ordered" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M11 5h10"/>
                    <path d="M11 12h10"/>
                    <path d="M11 19h10"/>
                    <path d="M4 4h1v5"/>
                    <path d="M4 9h2"/>
                    <path d="M6.5 20H3.4c0-1 2.6-1.925 2.6-3.5a1.5 1.5 0 0 0-2.6-1.02"/>
                </svg>
                Prioritas Wilayah
            </a>
            @can('staff.permission', 'progres.view')<a href="{{ route('progres.index') }}" @if(request()->routeIs('progres.*')) aria-current="page" @endif><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 19V5m0 14h17M8 15l4-4 3 2 6-7"/><path d="M17 6h4v4"/></svg>Progres elektrifikasi</a>@endcan
            @can('staff.permission', 'laporan.view')<a href="{{ route('pemerintah.laporan.index') }}" @if(request()->routeIs('pemerintah.laporan.*')) aria-current="page" @endif><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M8 13h8M8 17h8"/></svg>Laporan</a>@endcan
            @can('staff.permission', 'antrean.view')<a href="{{ route('pemerintah.antrean.index') }}" @if(request()->routeIs('pemerintah.antrean.*')) aria-current="page" @endif><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 5h14M5 12h14M5 19h14"/><circle cx="3" cy="5" r=".5"/><circle cx="3" cy="12" r=".5"/><circle cx="3" cy="19" r=".5"/></svg>Antrean pemeriksaan</a>@endcan
            @can('staff.permission', 'verifikasi.view')
                <a href="{{ route('pemerintah.verifikasi.index') }}" @if(request()->routeIs('pemerintah.verifikasi.*')) aria-current="page" @endif><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/><path d="M21 12a9 9 0 1 1-2.64-6.36"/></svg>Pekerjaan verifikasi</a>
            @endcan
            @can('staff.permission', \App\Services\StaffPermissionCatalog::FOLLOW_UP)
                <a href="{{ route('pemerintah.tindak-lanjut.index') }}" @if(request()->routeIs('pemerintah.tindak-lanjut.*')) aria-current="page" @endif>
                    <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="8" y="2" width="8" height="4" rx="1.5"/><path d="M8 4H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2M8 14l3 3 5-6"/></svg>
                    Tindak lanjut
                </a>
            @endcan
            <a href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>Beranda</a>
            <a href="{{ route('wilayah.map') }}" @if(request()->routeIs('wilayah.map')) aria-current="page" @endif><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m3 5 6-2 6 2 6-2v16l-6 2-6-2-6 2Zm6-2v16m6-14v16"/></svg>Peta Wilayah</a>
        </nav>
        <div class="sidebar-context"><strong>TerangDesa · Jawa Barat</strong><span>Energi untuk setiap desa</span><span>Pendataan kebutuhan energi desa</span></div>
    </aside>
    @endunless
    <div class="workspace">
        @if($usesTopNavigation)
            @include('layouts.partials.top-navigation')
        @else
        <header class="site-header">
            <button class="button drawer-toggle" type="button" data-drawer-open aria-controls="sidebar" aria-expanded="false" hidden>☰ <span>Menu</span></button>
            <p class="breadcrumb">{{ request()->routeIs('pemerintah.dashboard') ? 'Pemerintah' : 'TerangDesa' }} <span aria-hidden="true">/</span> <span>@yield('breadcrumb', 'Beranda')</span></p>
            <div class="workspace-identity">
                <span class="workspace-identity__icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 5 6-2 6 2 6-2v16l-6 2-6-2-6 2Zm6-2v16m6-14v16"/></svg></span>
                <div><strong>@auth{{ auth()->user()->name }}@else TerangDesa @endauth</strong><span>@auth{{ ucfirst(auth()->user()->role ?? 'Akun terhubung') }}@else Pemetaan wilayah @endauth</span></div>
                @auth
                    <form action="{{ route('logout') }}" method="POST" data-leave-form>@csrf<button class="button" type="submit">Keluar</button></form>
                @else
                    @unless(request()->routeIs('login'))<a class="button" href="{{ route('login') }}">Masuk</a>@endunless
                @endauth
            </div>
        </header>
        @endif
        <main id="konten" class="content-width" tabindex="-1">@yield('content')</main>
        <footer class="site-footer content-width"><span>TerangDesa · Jawa Barat</span><span>Pendataan kebutuhan energi desa</span></footer>
    </div>
</body>
</html>
