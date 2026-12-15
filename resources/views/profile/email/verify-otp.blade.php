<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="author" content="JD Nirwana">
  <meta name="copyright" content="JD Nirwana">
  <title>Masukkan Kode OTP - HorizonU Uniform</title>
  <x-favicon />
  @vite(['resources/css/app.css', 'resources/css/student.css', 'resources/js/app.js'])
</head>
<body class="modal-page-body">
  <div id="screen" class="modal-dialog-card">
    <div onclick="window.location.href='{{ route('profile.edit') }}'" class="sheet-handle" title="Kembali ke Profil" style="cursor: pointer;"></div>

    <a href="{{ route('profile.email.input-email') }}" class="btn-back" style="width: 38px; height: 38px; margin-bottom: 16px; text-decoration: none;" title="Kembali">
      <x-student-icon name="arrow-left" />
    </a>

    <h1 style="font-size: 22px; font-weight: 600; margin-bottom: 8px;">Masukkan Kode OTP</h1>
    <p style="color: var(--muted); font-size: 14px; line-height: 1.4; margin-bottom: 24px;">
      Kami mengirimkan Kode OTP ke email <span style="font-weight: 600; color: var(--dark-text);">{{ $email }}</span> untuk konfirmasi email.
    </p>

    @if (session('success'))
      <div style="background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 12px 16px; border-radius: 12px; font-size: 13px; margin-bottom: 16px;">
        {{ session('success') }}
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

    <form id="otpForm" method="POST" action="{{ route('profile.email.verify-otp.post') }}">
      @csrf
      <input type="hidden" name="code" id="fullOtpCode" value="">

      <div style="display: flex; justify-content: center; gap: 8px; margin-bottom: 20px;">
        <input class="otp-digit" type="text" inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code" maxlength="1" autofocus style="width: 46px; height: 56px; border-radius: 12px; background-color: var(--card-pink); text-align: center; font-size: 26px; font-weight: 700; border: 1px solid var(--border-pink); outline: none;">
        <input class="otp-digit" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" style="width: 46px; height: 56px; border-radius: 12px; background-color: var(--card-pink); text-align: center; font-size: 26px; font-weight: 700; border: 1px solid var(--border-pink); outline: none;">
        <input class="otp-digit" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" style="width: 46px; height: 56px; border-radius: 12px; background-color: var(--card-pink); text-align: center; font-size: 26px; font-weight: 700; border: 1px solid var(--border-pink); outline: none;">
        <input class="otp-digit" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" style="width: 46px; height: 56px; border-radius: 12px; background-color: var(--card-pink); text-align: center; font-size: 26px; font-weight: 700; border: 1px solid var(--border-pink); outline: none;">
        <input class="otp-digit" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" style="width: 46px; height: 56px; border-radius: 12px; background-color: var(--card-pink); text-align: center; font-size: 26px; font-weight: 700; border: 1px solid var(--border-pink); outline: none;">
        <input class="otp-digit" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="1" style="width: 46px; height: 56px; border-radius: 12px; background-color: var(--card-pink); text-align: center; font-size: 26px; font-weight: 700; border: 1px solid var(--border-pink); outline: none;">
      </div>

      <div style="text-align: center; font-size: 14px; margin-bottom: 24px;">
        <span style="color: var(--muted);">Kode kedaluwarsa dalam: </span>
        <span id="countdownTimer" style="font-weight: 600; color: var(--dark-text);">10:00</span>
      </div>

      <button type="submit" class="btn-cta" style="width: 100%; height: 52px; font-size: 15px; border: none; cursor: pointer;">
        Verifikasi OTP
      </button>
    </form>

    <form id="resendOtpForm" method="POST" action="{{ route('profile.email.send-otp') }}" style="margin-top: 14px; text-align: center;">
      @csrf
      <input type="hidden" name="email_pribadi" value="{{ $email }}">
      <button type="submit" id="resendOtpBtn" style="background: transparent; border: none; color: var(--primary); font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: underline;">
        Kirim Ulang Kode OTP
      </button>
    </form>
  </div>

  <script>
    const inputs = document.querySelectorAll('.otp-digit');
    const form = document.getElementById('otpForm');
    const fullCodeInput = document.getElementById('fullOtpCode');

    inputs.forEach((input, index) => {
      input.addEventListener('input', (e) => {
        const cleaned = e.target.value.replace(/\D/g, '');
        if (cleaned.length > 1) {
          cleaned.slice(0, inputs.length).split('').forEach((char, offset) => {
            if (inputs[index + offset]) {
              inputs[index + offset].value = char;
            }
          });
          const nextIdx = Math.min(index + cleaned.length, inputs.length - 1);
          inputs[nextIdx].focus();
        } else {
          e.target.value = cleaned;
          if (cleaned.length === 1 && index < inputs.length - 1) {
            inputs[index + 1].focus();
          }
        }
        updateFullCode();
      });

      input.addEventListener('paste', (e) => {
        const pasted = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, inputs.length);
        if (!pasted) return;
        e.preventDefault();
        pasted.split('').forEach((char, i) => {
          if (inputs[i]) inputs[i].value = char;
        });
        updateFullCode();
        inputs[Math.min(pasted.length - 1, inputs.length - 1)].focus();
      });

      input.addEventListener('keydown', (e) => {
        if (e.key === 'Backspace' && !e.target.value && index > 0) {
          inputs[index - 1].focus();
        }
      });
    });

    function updateFullCode() {
      let code = '';
      inputs.forEach(inp => code += inp.value);
      fullCodeInput.value = code;
    }

    form.addEventListener('submit', (e) => {
      updateFullCode();
      if (fullCodeInput.value.length < 6) {
        e.preventDefault();
        if (typeof window.showAppModal === 'function') {
          window.showAppModal({
            type: 'warning',
            title: 'Perhatian',
            message: 'Silakan masukkan 6 digit kode OTP secara lengkap.',
          });
        } else {
          alert('Silakan masukkan 6 digit kode OTP secara lengkap.');
        }
      }
    });

    // Countdown Timer synced with server expiry timestamp
    const expiresAt = {{ (int) ($expiresAt ?? now()->addMinutes(10)->timestamp) }};
    const timerEl = document.getElementById('countdownTimer');

    function updateTimer() {
      const timeLeft = Math.max(0, expiresAt - Math.floor(Date.now() / 1000));
      if (timeLeft <= 0) {
        timerEl.textContent = 'Kedaluwarsa';
        timerEl.style.color = 'var(--danger)';
        return false;
      }
      const m = String(Math.floor(timeLeft / 60)).padStart(2, '0');
      const s = String(timeLeft % 60).padStart(2, '0');
      timerEl.textContent = `${m}:${s}`;
      return true;
    }

    if (updateTimer()) {
      const interval = setInterval(() => {
        if (!updateTimer()) {
          clearInterval(interval);
        }
      }, 1000);
    }
  </script>
</body>
</html>
