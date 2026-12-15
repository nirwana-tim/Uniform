@extends('errors.layout')

@section('code', '403')
@section('title', 'Akses Ditolak')
@section('message')
    @php
        $resolvedMessage = isset($exception) && $exception->getMessage() !== ''
            ? $exception->getMessage()
            : ($message ?? 'Anda tidak memiliki hak akses ke halaman ini.');
    @endphp
    {{ $resolvedMessage }}
@endsection
