@if($student)
  <x-student-layout title="Profil Akun" :showNav="false">
    <!-- HERO COVER & HEADER -->
    <div class="profile-hero">
      <img src="{{ Vite::asset('resources/images/student/profile-header.webp') }}" alt="Profile Cover" decoding="async" fetchpriority="high" class="profile-hero-img">
      <div class="profile-hero-top">
        <a href="{{ route('dashboard') }}" class="btn-back" title="Kembali ke Beranda">
          <x-student-icon name="arrow-left" />
        </a>
        <h1 class="header-back-title">Profil Akun</h1>
      </div>
    </div>

    <!-- AVATAR -->
    <div class="profile-avatar-wrap">
      <x-student-icon name="user" />
    </div>

    <!-- NAME & NIM -->
    <div class="profile-name-sec">
      <h2 class="profile-name">{{ $student->name }}</h2>
      <p class="profile-nim">{{ $student->nim }}</p>
    </div>

    <!-- MAIN CONTENT -->
    <main class="app-content">
      <div class="profile-dashboard-grid">
        <!-- SECTION 1: INFORMASI MAHASISWA -->
        <div class="profile-col">
          <div class="section-header">
            <h3 class="section-title">Informasi Mahasiswa</h3>
          </div>

          <div class="info-card">
            <!-- Faculty -->
            <div class="info-row">
              <x-student-icon name="building" class="info-row-icon" />
              <div class="info-row-content">
                <p class="info-row-label">Faculty</p>
                <p class="info-row-val">{{ $student->studyProgram?->faculty?->name ?? '-' }}</p>
              </div>
            </div>

            <div class="info-row-divider"></div>

            <!-- Study Program -->
            <div class="info-row">
              <x-student-icon name="book-open" class="info-row-icon" />
              <div class="info-row-content">
                <p class="info-row-label">Studi Program</p>
                <p class="info-row-val">{{ $student->studyProgram?->name ?? '-' }}</p>
              </div>
            </div>

            <div class="info-row-divider"></div>

            <!-- Batch -->
            <div class="info-row">
              <x-student-icon name="users" class="info-row-icon" />
              <div class="info-row-content">
                <p class="info-row-label">Batch</p>
                <p class="info-row-val">{{ $student->generation?->name ?? $student->generation?->code ?? '-' }}</p>
              </div>
            </div>
          </div>
        </div>

        <!-- SECTION 2: PENGATURAN AKUN -->
        <div class="profile-col">
          <div class="section-header">
            <h3 class="section-title">Pengaturan Akun</h3>
          </div>

          <div class="info-card">
            <!-- Email Universitas -->
            <div class="info-row">
              <x-student-icon name="envelope" class="info-row-icon" />
              <div class="info-row-content">
                <p class="info-row-label">Email Universitas</p>
                <p class="info-row-val">{{ $student->email_kampus ?: $user->email }}</p>
              </div>
            </div>

            <div class="info-row-divider"></div>

            <!-- Email Pribadi -->
            <a href="{{ route('profile.email.change') }}" class="info-row" style="cursor: pointer; text-decoration: none;" title="Klik untuk ubah email pribadi">
              <x-student-icon name="envelope" class="info-row-icon" />
              <div class="info-row-content">
                <p class="info-row-label">Email Pribadi</p>
                <p class="info-row-val">{{ $student->email_pribadi ?: 'Belum diatur' }}</p>
              </div>
              <x-student-icon name="chevron-right" class="info-row-chevron" />
            </a>

            <div class="info-row-divider"></div>

            <!-- Password -->
            <a href="{{ route('password.change') }}" class="info-row" style="cursor: pointer; text-decoration: none;" title="Klik untuk ubah password">
              <x-student-icon name="lock" class="info-row-icon" />
              <div class="info-row-content">
                <p class="info-row-label">Password</p>
                <p class="info-row-val">Ubah password Anda</p>
              </div>
              <x-student-icon name="chevron-right" class="info-row-chevron" />
            </a>

            <div class="info-row-divider"></div>

            <!-- Logout -->
            <form id="logoutForm" action="{{ route('logout') }}" method="POST" style="display: none;">
              @csrf
            </form>
            <div onclick="confirmStudentLogout()" class="info-row cursor-pointer" style="cursor: pointer;" title="Keluar dari akun">
              <x-student-icon name="arrow-right-from-bracket" class="info-row-icon" style="color: var(--danger);" />
              <div class="info-row-content">
                <p class="info-row-val" style="color: var(--danger);">Logout</p>
                <p class="info-row-label" style="color: var(--danger);">Keluar dari akun</p>
              </div>
              <x-student-icon name="chevron-right" class="info-row-chevron" style="color: var(--danger);" />
            </div>
          </div>
        </div>
      </div>
    </main>

    @push('scripts')
    <script>
      function confirmStudentLogout() {
        showAppModal({
          title: 'Keluar dari Akun?',
          message: 'Apakah Anda yakin ingin keluar dari akun HorizonU Uniform? Anda harus login kembali untuk mengakses data seragam Anda.',
          type: 'danger',
          cancelText: 'Batal',
          confirmText: 'Ya, Logout',
          onConfirm: () => {
            document.getElementById('logoutForm').submit();
          }
        });
      }
    </script>
    @endpush
  </x-student-layout>
@else
  <x-app-layout>
    <x-slot name="header">
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">
        {{ __('Profile') }}
      </h2>
    </x-slot>

    <div>
      <div class="space-y-6">
        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
          <div class="max-w-xl">
            @include('profile.partials.update-profile-information-form')
          </div>
        </div>

        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
          <div class="max-w-xl">
            @include('profile.partials.update-password-form')
          </div>
        </div>
      </div>
    </div>
  </x-app-layout>
@endif
