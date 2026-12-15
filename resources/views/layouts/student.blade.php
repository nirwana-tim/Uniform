@props(['title' => 'HorizonU Uniform', 'showNav' => true])
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="author" content="JD Nirwana">
  <meta name="copyright" content="JD Nirwana">
  <title>{{ $title }} - HorizonU Uniform</title>
  <x-favicon />
  @vite(['resources/css/app.css', 'resources/css/student.css', 'resources/js/app.js'])
  @stack('styles')
</head>
<body>
  <div id="screen" class="app-container animate-fade-in">
    {{ $slot }}

    @if($showNav)
      <!-- BOTTOM NAV -->
      <nav class="app-nav">
        <a href="{{ route('dashboard') }}" class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
          @if(request()->routeIs('dashboard'))
            <div class="nav-indicator"></div>
          @endif
          <x-student-icon name="house" />
          <span>Home</span>
        </a>
        <a href="{{ route('student.sizes.index') }}" class="nav-item {{ request()->routeIs('student.sizes.*') ? 'active' : '' }}">
          @if(request()->routeIs('student.sizes.*'))
            <div class="nav-indicator"></div>
          @endif
          <x-student-icon name="ruler-horizontal" />
          <span>Ukuran</span>
        </a>
        <a href="{{ route('student.qr') }}" class="nav-item {{ request()->routeIs('student.qr') ? 'active' : '' }}">
          @if(request()->routeIs('student.qr'))
            <div class="nav-indicator"></div>
          @endif
          <x-student-icon name="qrcode" />
          <span>Kode QR</span>
        </a>
        <a href="{{ route('student.items.index') }}" class="nav-item {{ request()->routeIs('student.items.*') ? 'active' : '' }}">
          @if(request()->routeIs('student.items.*'))
            <div class="nav-indicator"></div>
          @endif
          <x-student-icon name="circle-info" />
          <span>Status</span>
        </a>
      </nav>
    @endif
  </div>

  @if(session('success') || session('error') || session('warning') || session('info') || $errors->any())
    @php
      $flashType = session('success') ? 'success' : (session('error') ? 'danger' : (session('warning') ? 'warning' : (session('info') ? 'info' : 'danger')));
      $flashTitle = session('success') ? 'Berhasil' : (session('error') ? 'Gagal' : (session('warning') ? 'Perhatian' : (session('info') ? 'Informasi' : 'Validasi Gagal')));
      $flashMessage = session('success') ?? session('error') ?? session('warning') ?? session('info') ?? $errors->first();
    @endphp
    <div id="flash-message-data"
         data-type="{{ $flashType }}"
         data-title="{{ $flashTitle }}"
         data-message="{{ $flashMessage }}"
         style="display: none;"></div>
  @endif

  <script>
    // Handle session messages
    document.addEventListener('DOMContentLoaded', () => {
      const flash = document.getElementById('flash-message-data');
      if (flash && typeof window.showAppModal === 'function') {
        window.showAppModal({
          title: flash.dataset.title,
          message: flash.dataset.message,
          type: flash.dataset.type
        });
      }
    });
  </script>
  @stack('scripts')
</body>
</html>
