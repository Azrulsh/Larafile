@php
    $active = request()->routeIs(str_replace('.index', '.*', $route))
        && !($route === 'admin.files.index' && request('show_deleted') == 1);
@endphp
<a href="{{ route($route) }}" @if($active) aria-current="page" @endif>
    <i class="fa fa-{{ $icon }}" aria-hidden="true"></i> {{ $label }}
</a>
