<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="author" content="JD Nirwana">
  <meta name="copyright" content="JD Nirwana">
  <title>Ubah Password - HorizonU Uniform</title>
  <x-favicon />
  @vite(['resources/css/app.css', 'resources/css/student.css', 'resources/js/app.js'])
</head>
<body class="modal-page-body">
  @php
    $mustChange = (bool) auth()->user()?->must_change_password;
  @endphp
  <div id="screen" class="modal-dialog-card">
    @if (! $mustChange)
      <div onclick="window.location.href='{{ route('profile.edit') }}'" class="sheet-handle" title="Kembali ke Profil" style="cursor: pointer;"></div>

      <a href="{{ route('profile.edit') }}" class="btn-back" style="width: 38px; height: 38px; margin-bottom: 16px; text-decoration: none;" title="Kembali ke Profil">
        <x-student-icon name="arrow-left" />
      </a>
    @endif

    <h1 style="font-size: 22px; font-weight: 600; margin-bottom: 8px;">Ubah Password</h1>
    <p style="color: var(--muted); font-size: 14px; line-height: 1.4; margin-bottom: 20px;">
      Masukkan password saat ini untuk melanjutkan proses perubahan password akun Anda.
    </p>

    @if ($mustChange)
      <div style="background: #fffbeb; border: 1px solid #fde68a; color: #92400e; padding: 12px 16px; border-radius: 12px; font-size: 13px; margin-bottom: 16px;">
        Demi keamanan akun, Anda wajib mengganti password bawaan sebelum melanjutkan ke portal.
      </div>
    @endif

    @if (session('warning'))
      <div style="background: #fffbeb; border: 1px solid #fde68a; color: #92400e; padding: 12px 16px; border-radius: 12px; font-size: 13px; margin-bottom: 16px;">
        {{ session('warning') }}
      </div>
    @endif

    @if (session('error'))
      <div style="background: #fef2f2; border: 1px solid #fecaca; color: #dc2626; padding: 12px 16px; border-radius: 12px; font-size: 13px; margin-bottom: 16px;">
        {{ session('error') }}
      </div>
    @endif

    @if ($errors->any())
      <div style="background: #fef2f2; border: 1px solid #fecaca; color: #dc2626; padding: 12px 16px; border-radius: 12px; font-size: 13px; margin-bottom: 16px;">
        <ul style="margin: 0; padding-left: 18px;">
          @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    <form method="POST" action="{{ route('password.change.store') }}">
      @csrf

      <!-- Password Saat Ini -->
      <div class="form-input-pill" style="margin: 12px 0;">
        <x-student-icon name="lock" />
        <input id="currentPass" name="current_password" type="password" required placeholder="Masukkan password saat ini">
        <button type="button" onclick="togglePass('currentPass', this)" class="form-input-toggle-btn" title="Tampilkan atau sembunyikan password" aria-label="Tampilkan atau sembunyikan password">
          <x-student-icon name="eye-slash" data-icon="hidden" />
          <x-student-icon name="eye" data-icon="visible" style="display: none;" />
        </button>
      </div>

      <!-- Password Baru -->
      <div class="form-input-pill" style="margin: 12px 0;">
        <x-student-icon name="lock" />
        <input id="newPass" name="password" type="password" required placeholder="Masukkan password baru">
        <button type="button" onclick="togglePass('newPass', this)" class="form-input-toggle-btn" title="Tampilkan atau sembunyikan password" aria-label="Tampilkan atau sembunyikan password">
          <x-student-icon name="eye-slash" data-icon="hidden" />
          <x-student-icon name="eye" data-icon="visible" style="display: none;" />
        </button>
      </div>

      <!-- Konfirmasi Password Baru -->
      <div class="form-input-pill" style="margin: 12px 0 24px 0;">
        <x-student-icon name="lock" />
        <input id="confirmPass" name="password_confirmation" type="password" required placeholder="Ulangi password baru">
        <button type="button" onclick="togglePass('confirmPass', this)" class="form-input-toggle-btn" title="Tampilkan atau sembunyikan password" aria-label="Tampilkan atau sembunyikan password">
          <x-student-icon name="eye-slash" data-icon="hidden" />
          <x-student-icon name="eye" data-icon="visible" style="display: none;" />
        </button>
      </div>

      <button type="submit" class="btn-cta" style="width: 100%; height: 52px; font-size: 15px; border: none; cursor: pointer;">
        Konfirmasi Password Baru
      </button>
    </form>

    @if ($mustChange)
      <form method="POST" action="{{ route('logout') }}" style="margin-top: 14px; text-align: center;">
        @csrf
        <button type="submit" style="background: transparent; border: none; color: var(--muted); font-size: 13px; font-weight: 500; cursor: pointer; text-decoration: underline;">
          Keluar / Ganti Akun
        </button>
      </form>
    @endif
  </div>

  <script>
    function togglePass(inputId, btn) {
      const input = document.getElementById(inputId);
      const hiddenIcon = btn.querySelector('[data-icon="hidden"]');
      const visibleIcon = btn.querySelector('[data-icon="visible"]');
      if (input.type === 'password') {
        input.type = 'text';
        if (hiddenIcon) hiddenIcon.style.display = 'none';
        if (visibleIcon) visibleIcon.style.display = 'inline-block';
      } else {
        input.type = 'password';
        if (hiddenIcon) hiddenIcon.style.display = 'inline-block';
        if (visibleIcon) visibleIcon.style.display = 'none';
      }
    }
  </script>
</body>
</html>
