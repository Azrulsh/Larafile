<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head')
</head>
<body class="guest">
    <main>
        @include('partials.brand')
        @yield('content')
        @unless(request()->routeIs('auth.login'))
            <a href="{{ route('auth.login') }}">@lang('quickadmin.qa_login')</a>
        @endunless
    </main>
    @include('partials.javascripts')
</body>
</html>
