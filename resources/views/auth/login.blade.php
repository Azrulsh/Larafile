@extends('layouts.auth')

@section('content')
    <div class="panel">
        <h1>Welcome back</h1>
        <p>Sign in to access your files.</p>
        @if($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif
        <form method="POST" action="{{ route('auth.login.submit') }}">
            @csrf
            <div class="form-group">
                <label for="email">@lang('quickadmin.qa_email')</label>
                <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" autocomplete="email" required>
            </div>
            <div class="form-group">
                <label for="password">@lang('quickadmin.qa_password')</label>
                <input type="password" id="password" name="password" class="form-control" autocomplete="current-password" required>
            </div>
            <div class="login-options">
                <label><input type="checkbox" name="remember"> @lang('quickadmin.qa_remember_me')</label>
                <a href="{{ route('auth.password.reset') }}">@lang('quickadmin.qa_forgot_password')</a>
            </div>
            <button type="submit" class="btn btn-primary">@lang('quickadmin.qa_login')</button>
        </form>
    </div>
    <a href="{{ route('auth.register') }}">@lang('quickadmin.qa_registration')</a>
@endsection
