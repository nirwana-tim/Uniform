<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="author" content="JD Nirwana">
    <meta name="copyright" content="JD Nirwana">
    <title>@yield('code', 'Error') — @yield('title', 'Terjadi Kesalahan') | {{ config('app.name', 'Horizon') }}</title>
    <x-favicon />
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: linear-gradient(135deg, #fdf2f4 0%, #f9fafb 55%, #f3f4f6 100%);
            color: #1f2937;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .error-card {
            width: 100%;
            max-width: 460px;
            background: #ffffff;
            border: 1px solid #f0dadc;
            border-radius: 20px;
            padding: 36px 28px;
            text-align: center;
            box-shadow: 0 20px 45px -15px rgba(152, 4, 22, 0.14);
        }
        .error-brand {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 18px;
            font-size: 13px;
            font-weight: 700;
            color: #980416;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }
        .error-code {
            margin: 0;
            font-size: 64px;
            font-weight: 800;
            line-height: 1;
            color: @yield('accent', '#980416');
            letter-spacing: -0.03em;
        }
        .error-title {
            margin: 14px 0 8px 0;
            font-size: 20px;
            font-weight: 700;
            color: #111827;
        }
        .error-message {
            margin: 0 0 26px 0;
            font-size: 14.5px;
            line-height: 1.6;
            color: #4b5563;
        }
        .error-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: center;
        }
        .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border-radius: 10px;
            background: #980416;
            color: #ffffff;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 0.15s ease;
        }
        .btn-primary:hover { background: #7f0312; }
        .btn-outline {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 18px;
            border-radius: 10px;
            border: 1px solid #d1d5db;
            background: #ffffff;
            color: #374151;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            transition: background-color 0.15s ease;
        }
        .btn-outline:hover { background: #f9fafb; }
        .error-footer {
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid #f3f4f6;
            font-size: 12px;
            color: #9ca3af;
        }
    </style>
</head>
<body>
    @php
        $isAuth = false;
        try {
            $isAuth = auth()->check();
        } catch (\Throwable) {
            $isAuth = false;
        }
    @endphp
    <main class="error-card">
        <div class="error-brand">HorizonU Uniform</div>
        <h1 class="error-code">@yield('code', 'Error')</h1>
        <h2 class="error-title">@yield('title', 'Terjadi Kesalahan')</h2>
        <p class="error-message">@yield('message', 'Terjadi kesalahan saat memproses permintaan Anda.')</p>

        <div class="error-actions">
            @if ($isAuth)
                <a href="{{ route('dashboard') }}" class="btn-primary">Kembali ke Dashboard</a>
                @if (url()->previous() && url()->previous() !== url()->current())
                    <a href="{{ url()->previous() }}" class="btn-outline">Kembali</a>
                @endif
            @else
                <a href="{{ route('login') }}" class="btn-primary">Ke Halaman Login</a>
                <a href="{{ url('/') }}" class="btn-outline">Beranda</a>
            @endif
        </div>

        <div class="error-footer">HorizonU Uniform &mdash; JD Nirwana</div>
    </main>
</body>
</html>
