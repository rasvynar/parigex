@extends('layouts.install')

@section('brand_title', 'Get Started')
@section('brand_text', 'Create your first administrator account to continue using Parigex.')
@section('card_title', 'Create Administrator Account')

@section('content')
    <form class="px-form" role="form" method="post" action="{{ route('install.action.user') }}">
        @csrf
        <div class="px-group">
            <label for="username" class="sr-only">{{ __('install.user.username') }}</label>
            <div class="px-field">
                <i class="fa-solid fa-user px-icon"></i>
                <input type="text" class="form-control @error('username') is-invalid @enderror" name="username" id="username" value="{{ old('username') }}" placeholder="{{ __('install.user.username') }}" autocomplete="username" autofocus>
            </div>
            @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="px-group">
            <label for="password" class="sr-only">{{ __('install.user.password') }}</label>
            <div class="px-field">
                <i class="fa-solid fa-lock px-icon"></i>
                <input type="password" class="form-control px-has-eye @error('password') is-invalid @enderror" name="password" id="password" placeholder="{{ __('install.user.password') }}" autocomplete="new-password">
                <button type="button" class="px-eye" id="toggle-password" aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
            </div>
            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="px-group">
            <label for="email" class="sr-only">{{ __('install.user.email') }}</label>
            <div class="px-field">
                <i class="fa-solid fa-envelope px-icon"></i>
                <input type="email" class="form-control @error('email') is-invalid @enderror" name="email" id="email" value="{{ old('email') }}" placeholder="{{ __('install.user.email') }} ({{ __('optional') }})" autocomplete="email">
            </div>
            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button type="submit" class="btn btn-primary btn-block px-submit">{{ __('Create Admin Account') }} <i class="fa-solid fa-arrow-right ml-1"></i></button>
    </form>
@endsection

@section('scripts')
    <script>
        $('#toggle-password').on('click', function () {
            var input = $('#password');
            var show = input.attr('type') === 'password';
            input.attr('type', show ? 'text' : 'password');
            $(this).attr('aria-label', show ? 'Hide password' : 'Show password')
                .find('i').toggleClass('fa-eye fa-eye-slash');
        });
    </script>
@endsection
