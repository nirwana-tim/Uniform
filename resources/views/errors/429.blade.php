<x-app-layout>
    <div class="min-h-screen flex items-center justify-center">
        <div class="text-center max-w-md px-4">
            <h1 class="text-6xl font-bold text-amber-500">429</h1>
            <p class="mt-4 text-lg font-semibold text-gray-800">Terlalu banyak permintaan</p>
            <p class="mt-2 text-sm text-gray-500">Anda melakukan terlalu banyak permintaan dalam waktu singkat. Silakan tunggu beberapa saat sebelum mencoba lagi.</p>
            <div class="mt-6 flex items-center justify-center gap-3">
                @auth
                    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}" class="px-4 py-2 border border-primary-500 text-primary-700 rounded-lg hover:bg-primary-50 text-sm font-medium">Kembali</a>
                    <a href="{{ route('dashboard') }}" class="px-4 py-2 bg-primary-700 text-white rounded-lg hover:bg-primary-800 text-sm font-medium">Ke Dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="px-4 py-2 bg-primary-700 text-white rounded-lg hover:bg-primary-800 text-sm font-medium">Kembali ke Halaman Login</a>
                @endauth
            </div>
        </div>
    </div>
</x-app-layout>
