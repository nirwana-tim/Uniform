<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pengingat Pengambilan Seragam</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; color: #1f2937; background-color: #f9fafb; padding: 24px; margin: 0;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden;">
        <div style="background-color: #980416; color: #ffffff; padding: 20px 24px;">
            <h2 style="margin: 0; font-size: 18px;">Pengingat Pengambilan Seragam</h2>
            <p style="margin: 4px 0 0; font-size: 13px; opacity: 0.9;">Horizon UniStock — Periode {{ $period }}</p>
        </div>

        <div style="padding: 24px;">
            <p style="margin: 0 0 12px;">Halo <strong>{{ $student->name }}</strong> ({{ $student->nim }}),</p>

            <p style="margin: 0 0 16px; line-height: 1.5; font-size: 14px;">
                Anda tercatat sudah berstatus <strong>Lunas (Eligible)</strong> pada periode <strong>{{ $period }}</strong>, namun masih terdapat perlengkapan/seragam yang belum diambil. Harap segera melakukan pengambilan pada jadwal layanan berikut:
            </p>

            <div style="background-color: #fdf2f2; border-left: 4px solid #980416; padding: 14px 16px; border-radius: 6px; margin-bottom: 18px; font-size: 14px;">
                <p style="margin: 0 0 6px;"><strong>Tanggal Pengambilan:</strong> {{ $pickupDate }}</p>
                <p style="margin: 0 0 6px;"><strong>Jam Operasional:</strong> {{ $pickupTime }}</p>
                <p style="margin: 0;"><strong>Lokasi Pengambilan:</strong> {{ $pickupLocation }}</p>
            </div>

            @if($customMessage)
                <p style="margin: 0 0 16px; font-size: 13px; color: #374151; background: #f3f4f6; padding: 10px 12px; border-radius: 6px;">
                    {{ $customMessage }}
                </p>
            @endif

            <h3 style="font-size: 14px; margin: 0 0 8px; color: #111827;">Rincian Barang yang Siap Diambil:</h3>
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 13px;">
                <thead>
                    <tr style="background-color: #f3f4f6;">
                        <th style="text-align: left; padding: 8px; border: 1px solid #e5e7eb;">Nama Barang</th>
                        <th style="text-align: center; padding: 8px; border: 1px solid #e5e7eb;">Ukuran</th>
                        <th style="text-align: center; padding: 8px; border: 1px solid #e5e7eb;">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($pendingItems as $item)
                        <tr>
                            <td style="padding: 8px; border: 1px solid #e5e7eb;">{{ $item['name'] }}</td>
                            <td style="text-align: center; padding: 8px; border: 1px solid #e5e7eb;">{{ $item['size'] }}</td>
                            <td style="text-align: center; padding: 8px; border: 1px solid #e5e7eb;">{{ $item['remaining_qty'] }} pcs</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @if($qrDataUrl)
                @php
                    $qrSrc = $qrDataUrl;
                    if (isset($message) && str_starts_with((string) $qrDataUrl, 'data:image/png;base64,')) {
                        $rawQr = base64_decode(substr((string) $qrDataUrl, 22), true);
                        if ($rawQr !== false) {
                            $qrSrc = $message->embedData($rawQr, 'qr-' . $student->nim . '.png', 'image/png');
                        }
                    }
                @endphp
                <div style="text-align: center; padding: 16px; border: 1px dashed #d1d5db; border-radius: 8px; margin-bottom: 16px;">
                    <p style="margin: 0 0 10px; font-size: 12px; color: #4b5563;">Tunjukkan QR Code ini kepada petugas konter saat pengambilan:</p>
                    <img src="{{ $qrSrc }}" alt="QR Code {{ $student->nim }}" style="width: 180px; height: 180px;">
                    <p style="margin: 8px 0 0; font-size: 12px; font-family: monospace; color: #111827;">NIM: {{ $student->nim }}</p>
                </div>
            @endif

            <p style="margin: 0; font-size: 12px; color: #6b7280;">
                * Tidak ada biaya tambahan untuk pengambilan hak seragam yang sudah lunas dibayar. Terima kasih.
            </p>
        </div>
    </div>
</body>
</html>
