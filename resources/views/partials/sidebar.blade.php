<aside id="navigation" class="main-sidebar">
    @include('partials.brand')
    <nav aria-label="Main navigation">
        <h2>Workspace</h2>
        @include('partials.nav-link', ['route' => 'admin.home', 'icon' => 'th-large', 'label' => __('quickadmin.qa_dashboard')])
        @can('file_access')
            @include('partials.nav-link', ['route' => 'admin.files.index', 'icon' => 'file-text-o', 'label' => __('quickadmin.files.title')])
        @endcan
        @can('folder_access')
            @include('partials.nav-link', ['route' => 'admin.folders.index', 'icon' => 'folder-o', 'label' => __('quickadmin.folders.title')])
        @endcan
        @can('file_delete')
            <a href="{{ route('admin.files.index', ['show_deleted' => 1]) }}"
               @if(request()->routeIs('admin.files.index') && request('show_deleted') == 1) aria-current="page" @endif>
                <i class="fa fa-trash-o" aria-hidden="true"></i> @lang('quickadmin.qa_trash')
            </a>
        @endcan
        @can('user_management_access')
            <h2>Administration</h2>
            @can('user_access')
                @include('partials.nav-link', ['route' => 'admin.users.index', 'icon' => 'users', 'label' => __('quickadmin.users.title')])
            @endcan
            @can('role_access')
                @include('partials.nav-link', ['route' => 'admin.roles.index', 'icon' => 'id-badge', 'label' => __('quickadmin.roles.title')])
            @endcan
        @endcan
    </nav>
    <div class="account">
        @include('partials.nav-link', ['route' => 'auth.change_password', 'icon' => 'lock', 'label' => __('quickadmin.qa_change_password')])
        <form method="POST" action="{{ route('auth.logout') }}" id="logout">
            @csrf
            <button type="submit"><i class="fa fa-sign-out" aria-hidden="true"></i> @lang('quickadmin.qa_logout')</button>
        </form>
    </div>
</aside>
