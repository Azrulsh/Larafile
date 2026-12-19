<header class="topbar">
    <button class="sidebar-toggle" aria-controls="navigation" aria-label="Toggle navigation" aria-expanded="false">
        <i class="fa fa-bars" aria-hidden="true"></i>
    </button>
    @can('file_access')
        <form role="search" action="{{ route('admin.files.index') }}">
            <i class="fa fa-search" aria-hidden="true"></i>
            <input type="search" name="q" aria-label="Search files" placeholder="Search files">
        </form>
    @endcan
    <div class="identity">
        <span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
        <div><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->role?->title }}</small></div>
    </div>
</header>
