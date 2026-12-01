@extends('layouts.librenmsv1')

@push('styles')
    <link href="{{ asset('images/parigex-login.css') }}?v=2" rel="stylesheet">
@endpush

@section('content')
    @include('auth.login-form')
    @if($errors->any())
        <script>toastr.error('{{ $errors->first() }}')</script>
    @endif
@endsection
