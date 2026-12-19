@extends('layouts.app')

@section('content')
    <h1>@lang('quickadmin.qa_dashboard')</h1>
    @isset($recent)
        <section class="hero">
            <div>
                <h2>Welcome back, {{ auth()->user()->name }}</h2>
                <p>Manage your files and folders in one place.</p>
                <div class="actions">
                    @can('file_create')
                        @if(!auth()->user()->hasFileLimit() || $fileCount < \App\File::BASIC_LIMIT)
                            <a class="btn btn-primary" href="{{ route('admin.files.create') }}"><i class="fa fa-upload"></i> Upload files</a>
                        @else
                            <a class="btn btn-primary" href="{{ route('admin.subscriptions.index') }}">View plans</a>
                        @endif
                    @endcan
                    @can('folder_create')
                        <a class="btn btn-default" href="{{ route('admin.folders.create') }}"><i class="fa fa-plus"></i> New folder</a>
                    @endcan
                </div>
            </div>
            <svg viewBox="0 0 340 200" aria-hidden="true">
                <ellipse cx="173" cy="173" rx="133" ry="11" fill="#a4daca"/>
                <g transform="rotate(-7 165 120)">
                    <path d="M80 150V52q0-10 10-10h46l14 15h86q12 0 12 12v88H80Z" fill="#09675f"/>
                    <g transform="rotate(18 204 105)">
                        <rect x="160" y="32" width="91" height="110" rx="9" fill="#ffce7b"/>
                        <circle cx="184" cy="54" r="9" fill="#fff5ce"/>
                        <path d="M169 96l26-26 15 14 16-19 16 21v10Z" fill="#e89549"/>
                    </g>
                    <rect x="103" y="28" width="90" height="114" rx="9" fill="#fff"/>
                    <path d="M119 48h33m-33 13h58m-58 13h50" stroke="#94c4cc" stroke-width="6" stroke-linecap="round"/>
                    <path d="M78 92q0-9 10-9h165q10 0 8 10l-14 65q-2 10-13 10H92q-10 0-11-10Z" fill="#18a890"/>
                    <path d="M90 90h157" stroke="#74e0bf" stroke-width="4" stroke-linecap="round"/>
                    <circle cx="168" cy="127" r="24" fill="#e0fff4"/>
                    <path d="M168 138v-22m-10 10 10-10 10 10" stroke="#08786b" stroke-width="5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
                </g>
                <path d="M48 58v20m-10-10h20m226 41v16m-8-8h16" stroke="#138f80" stroke-width="4" stroke-linecap="round"/>
                <circle cx="285" cy="53" r="6" fill="#eba13f"/>
            </svg>
        </section>
        <div class="metrics">
            <a href="{{ route('admin.files.index') }}"><i class="fa fa-file-text-o"></i><span>My files<strong>{{ $fileCount }}</strong></span></a>
            <a href="{{ route('admin.folders.index') }}"><i class="fa fa-folder-o"></i><span>My folders<strong>{{ $folderCount }}</strong></span></a>
            <a href="{{ route('admin.files.index', ['show_deleted' => 1]) }}"><i class="fa fa-trash-o"></i><span>Files in trash<strong>{{ $trashCount }}</strong></span></a>
        </div>
        <section class="panel recent">
            <div class="panel-heading"><h2>Recent files</h2><a href="{{ route('admin.files.index') }}">View all <i class="fa fa-angle-right"></i></a></div>
            @forelse($recent as $file)
                @php($media = $file->listingMedia->first())
                <a class="file-row" href="{{ route('admin.files.show', $file) }}">
                    <i class="fa fa-file-o"></i>
                    <strong>{{ $media?->file_name ?? 'File #'.$file->id }}</strong>
                    <span>{{ $file->folder?->name }}</span>
                    <span>{{ $media?->human_readable_size }}</span>
                    <i class="fa fa-angle-right"></i>
                </a>
            @empty
                <div class="empty"><i class="fa fa-files-o"></i><h3>No files yet</h3><p>Your latest uploads will appear here.</p></div>
            @endforelse
        </section>
    @else
        <p>@lang('quickadmin.qa_dashboard_text')</p>
    @endisset
@endsection
