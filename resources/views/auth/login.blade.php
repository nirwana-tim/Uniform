<x-guest-layout>
    <div x-data="{
            showSmtpModal: false,
            submitting: false,
            email: @js(old('email', '')),
            password: '',
            captcha: '',
            clientErrors: {
                email: @js($errors->first('email') ?? ''),
                password: @js($errors->first('password') ?? ''),
                captcha: @js($errors->first('captcha') ?? ''),
            },
            serverErrors: {
                email: @js($errors->has('email')),
                password: @js($errors->has('password')),
                captcha: @js($errors->has('captcha')),
            },
            clearError(field) {
                this.clientErrors[field] = '';
                this.serverErrors[field] = false;
            },
            hasError(field) {
                return Boolean(this.clientErrors[field]) || Boolean(this.serverErrors[field]);
            },
            handleSubmit(event) {
                const emailVal = document.getElementById('email')?.value ?? this.email;
                const passwordVal = document.getElementById('password')?.value ?? this.password;
                const captchaVal = document.getElementById('captcha')?.value ?? this.captcha;
                this.email = emailVal;
                this.password = passwordVal;
                this.captcha = captchaVal;

                this.clientErrors = { email: '', password: '', captcha: '' };
                let firstInvalidId = null;

                if (!String(emailVal).trim()) {
                    this.clientErrors.email = 'NIM / Email wajib diisi.';
                    firstInvalidId = firstInvalidId || 'email';
                }
                if (!String(passwordVal)) {
                    this.clientErrors.password = 'Password wajib diisi.';
                    firstInvalidId = firstInvalidId || 'password';
                }
                if (!String(captchaVal).trim()) {
                    this.clientErrors.captcha = 'Kode verifikasi wajib diisi.';
                    firstInvalidId = firstInvalidId || 'captcha';
                }

                if (firstInvalidId) {
                    event.preventDefault();
                    this.submitting = false;
                    this.$nextTick(() => document.getElementById(firstInvalidId)?.focus());
                    return;
                }

                this.submitting = true;
            }
        }"
        @pageshow.window="submitting = false">

        {{-- Heading --}}
        <div class="mb-6 sm:mb-8">
            <h2 class="font-display font-bold text-2xl sm:text-[32px] leading-none text-brand-dark">
                Masuk Akun
            </h2>
            <p class="mt-2 text-sm sm:text-base xl:text-[18px] font-normal leading-[1.2] text-gray-600">
                Masukkan kredensial Anda untuk melanjutkan
            </p>
        </div>

        <x-auth-session-status class="mb-4" :status="session('status')" />

        @if (session('error'))
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                {{ session('error') }}
            </div>
        @endif

        <form method="POST" action="{{ route('login') }}" @submit="handleSubmit($event)" novalidate class="space-y-4">
            @csrf

            {{-- NIM / Email --}}
            <div>
                <label for="email" class="block text-sm sm:text-base xl:text-[18px] font-semibold leading-none text-gray-700 mb-2">
                    NIM / Email
                    <span :class="hasError('email') ? 'text-red-600' : 'text-gray-400'" class="transition-colors">*</span>
                </label>
                <input id="email"
                       type="text"
                       name="email"
                       x-model="email"
                       @input="clearError('email')"
                       required
                       autofocus
                       autocomplete="username"
                       placeholder="Masukkan sesuai kredensial Anda"
                       :aria-invalid="hasError('email') ? 'true' : 'false'"
                       :class="hasError('email')
                           ? 'bg-red-50 border-red-500 text-red-900 placeholder:text-red-400 focus:border-red-600 focus:ring-red-600'
                           : 'bg-white border-gray-300 text-brand-dark placeholder:text-gray-400 focus:border-brand-red focus:ring-brand-red'"
                       class="w-full h-12 sm:h-14 px-4 rounded-lg border text-sm sm:text-base xl:text-[18px] focus:outline-none focus:ring-1 transition-colors @error('email') bg-red-50 border-red-500 @enderror">
                <p x-show="clientErrors.email" x-cloak x-transition.opacity.duration.150ms
                   class="mt-1.5 text-xs text-red-600 flex items-center gap-1.5 font-medium">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span x-text="clientErrors.email"></span>
                </p>
            </div>

            {{-- Password --}}
            <div x-data="{ show: false }">
                <label for="password" class="block text-sm sm:text-base xl:text-[18px] font-semibold leading-none text-gray-700 mb-2">
                    Password
                    <span :class="hasError('password') ? 'text-red-600' : 'text-gray-400'" class="transition-colors">*</span>
                </label>
                <div class="relative">
                    <input id="password"
                           :type="show ? 'text' : 'password'"
                           name="password"
                           x-model="password"
                           @input="clearError('password')"
                           required
                           autocomplete="current-password"
                           placeholder="Masukkan password Anda"
                           :aria-invalid="hasError('password') ? 'true' : 'false'"
                           :class="hasError('password')
                               ? 'bg-red-50 border-red-500 text-red-900 placeholder:text-red-400 focus:border-red-600 focus:ring-red-600'
                               : 'bg-white border-gray-300 text-brand-dark placeholder:text-gray-400 focus:border-brand-red focus:ring-brand-red'"
                           class="w-full h-12 sm:h-14 px-4 pr-12 rounded-lg border text-sm sm:text-base xl:text-[18px] focus:outline-none focus:ring-1 transition-colors @error('password') bg-red-50 border-red-500 @enderror">
                    <button type="button"
                            @click="show = !show"
                            :aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'"
                            :class="hasError('password') ? 'text-red-500 hover:text-red-700' : 'text-gray-500 hover:text-brand-red'"
                            class="absolute right-3 top-1/2 -translate-y-1/2 p-1 rounded transition-colors">
                        {{-- Eye icon (show password) --}}
                        <svg x-show="!show" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                        </svg>
                        {{-- Eye-off icon (hide password) --}}
                        <svg x-show="show" x-cloak class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.879L21 21"/>
                        </svg>
                    </button>
                </div>
                <p x-show="clientErrors.password" x-cloak x-transition.opacity.duration.150ms
                   class="mt-1.5 text-xs text-red-600 flex items-center gap-1.5 font-medium">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span x-text="clientErrors.password"></span>
                </p>
            </div>

            {{-- Verifikasi CAPTCHA --}}
            <div x-data="{ refreshing: false }">
                <label for="captcha" class="block text-sm sm:text-base xl:text-[18px] font-semibold leading-none text-gray-700 mb-2">
                    Verifikasi
                    <span :class="hasError('captcha') ? 'text-red-600' : 'text-gray-400'" class="transition-colors">*</span>
                </label>
                <div class="flex items-center gap-4 sm:gap-5 mb-3">
                    <img src="{{ captcha_src('math') }}"
                         alt="captcha"
                         id="captcha-img"
                         decoding="async"
                         x-on:load="refreshing = false"
                         x-on:error="refreshing = false"
                         :class="{ 'opacity-45 scale-[0.99]': refreshing }"
                         class="rounded-lg border border-gray-200 h-12 sm:h-14 w-auto max-w-[293px] object-cover bg-white transition-all duration-200">
                    <button type="button"
                            @click="refreshing = true; document.getElementById('captcha-img').src='{{ captcha_src('math') }}&'+Date.now()"
                            class="p-2 rounded-lg text-gray-500 hover:text-brand-red hover:bg-gray-200/70 transition-colors flex-shrink-0"
                            title="Muat ulang CAPTCHA"
                            aria-label="Muat ulang CAPTCHA">
                        <svg :class="{ 'animate-spin text-brand-red': refreshing }" class="w-4 h-4 transition-transform duration-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                    </button>
                </div>
                <input id="captcha"
                       type="text"
                       name="captcha"
                       x-model="captcha"
                       @input="clearError('captcha')"
                       required
                       inputmode="numeric"
                       placeholder="Masukkan hasil penjumlahan"
                       :aria-invalid="hasError('captcha') ? 'true' : 'false'"
                       :class="hasError('captcha')
                           ? 'bg-red-50 border-red-500 text-red-900 placeholder:text-red-400 focus:border-red-600 focus:ring-red-600'
                           : 'bg-white border-gray-300 text-brand-dark placeholder:text-gray-400 focus:border-brand-red focus:ring-brand-red'"
                       class="w-full h-12 sm:h-14 px-4 rounded-lg border text-sm sm:text-base xl:text-[18px] focus:outline-none focus:ring-1 transition-colors @error('captcha') bg-red-50 border-red-500 @enderror">
                <p x-show="clientErrors.captcha" x-cloak x-transition.opacity.duration.150ms
                   class="mt-1.5 text-xs text-red-600 flex items-center gap-1.5 font-medium">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span x-text="clientErrors.captcha"></span>
                </p>
            </div>

            {{-- Remember Me --}}
            <div class="pt-0.5">
                <label for="remember_me" class="inline-flex items-center gap-2.5 cursor-pointer select-none">
                    <input id="remember_me"
                           type="checkbox"
                           name="remember"
                           value="1"
                           @checked(old('remember'))
                           class="w-4 h-4 rounded border-gray-300 bg-white text-brand-red focus:ring-brand-red cursor-pointer">
                    <span class="text-sm sm:text-base xl:text-[18px] font-normal leading-none text-gray-600">
                        Ingat saya
                    </span>
                </label>
            </div>

            {{-- Submit --}}
            <div class="pt-3 sm:pt-4">
                <button type="submit"
                        id="btn-login"
                        :disabled="submitting"
                        class="w-full h-12 sm:h-[58px] bg-brand-red hover:bg-brand-darkRed disabled:opacity-70 text-white rounded-full text-base sm:text-[18px] leading-[1.2] font-semibold shadow-button active:scale-[0.99] transition duration-200">
                    <span x-show="!submitting">Masuk Sekarang</span>
                    <span x-show="submitting" x-cloak>Memproses...</span>
                </button>
            </div>

            {{-- Lupa Password --}}
            @if (Route::has('password.request'))
                <div class="text-center pt-3 sm:pt-4">
                    @if (\App\Models\SmtpSetting::isActiveConfigured())
                        <a href="{{ route('password.request') }}"
                           class="inline-block text-sm sm:text-base xl:text-[18px] font-semibold leading-none text-gray-600 hover:text-brand-red transition-colors">
                            Lupa Password? Klik di sini!
                        </a>
                    @else
                        <button type="button"
                                @click="showSmtpModal = true"
                                class="inline-block text-sm sm:text-base xl:text-[18px] font-semibold leading-none text-gray-600 hover:text-brand-red transition-colors">
                            Lupa Password? Klik di sini!
                        </button>
                    @endif
                </div>
            @endif
        </form>

        {{-- SMTP Warning Modal (teleported to body so parent transforms never trap fixed positioning) --}}
        <template x-teleport="body">
            <div x-show="showSmtpModal"
                 x-cloak
                 x-effect="document.body.classList.toggle('overflow-hidden', showSmtpModal)"
                 @keydown.escape.window="showSmtpModal = false"
                 role="dialog"
                 aria-modal="true"
                 aria-labelledby="smtp-modal-title"
                 class="fixed inset-0 z-[9990] flex items-center justify-center p-4">

                {{-- Backdrop --}}
                <div x-show="showSmtpModal"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0"
                     x-transition:enter-end="opacity-100"
                     x-transition:leave="transition ease-in duration-150"
                     x-transition:leave-start="opacity-100"
                     x-transition:leave-end="opacity-0"
                     @click="showSmtpModal = false"
                     class="fixed inset-0 bg-black/50 backdrop-blur-[2px]"></div>

                {{-- Dialog Panel --}}
                <div x-show="showSmtpModal"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-150"
                     x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                     x-transition:leave-end="opacity-0 scale-95 translate-y-2"
                     class="relative z-10 bg-white rounded-2xl p-6 sm:p-7 max-w-sm w-full shadow-2xl border border-gray-200">
                    <button type="button"
                            @click="showSmtpModal = false"
                            aria-label="Tutup"
                            class="absolute top-4 right-4 p-1.5 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition-colors">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>

                    <div class="text-center">
                        <div class="mx-auto mb-4 w-14 h-14 rounded-full bg-red-50 border border-red-100 flex items-center justify-center text-brand-red">
                            <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <h3 id="smtp-modal-title" class="font-display text-xl font-bold text-brand-dark mb-2">
                            Lupa Password?
                        </h3>
                        <p class="text-sm text-gray-600 mb-6 leading-relaxed">
                            Fitur reset password via email belum tersedia saat ini. Silakan hubungi bagian <strong class="text-gray-800">Finance</strong> untuk mendapatkan password baru Anda.
                        </p>
                        <button type="button"
                                @click="showSmtpModal = false"
                                class="w-full h-11 inline-flex items-center justify-center px-5 bg-brand-red text-white rounded-full text-sm font-semibold hover:bg-brand-darkRed shadow-button active:scale-[0.99] transition">
                            Mengerti
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>

@push('scripts')
<script>
    setInterval(function () {
        var img = document.getElementById('captcha-img');
        if (img) {
            img.src = '{{ captcha_src("math") }}&' + Date.now();
        }
    }, 90000);
</script>
@endpush
</x-guest-layout>
