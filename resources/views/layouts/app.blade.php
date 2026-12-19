<!DOCTYPE html>
<html lang="en">
<head>
    @include('partials.head')
</head>
<body class="workspace">
    <a href="#content" class="skip">Skip to content</a>
    @include('partials.sidebar')
    <button class="scrim" aria-label="Close navigation" tabindex="-1"></button>
    <div class="workspace-body">
        @include('partials.topbar')
        <main id="content" class="content-wrapper" tabindex="-1">
            @if(isset($siteTitle))
                <h1>{{ $siteTitle }}</h1>
            @endif
            @if(session('message'))
                <div class="alert alert-info" role="status">{{ session('message') }}</div>
            @endif
            @if($errors->any())
                <ul class="alert alert-danger" role="alert">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @yield('content')
        </main>
    </div>
    @include('partials.javascripts')
</body>
</html>
