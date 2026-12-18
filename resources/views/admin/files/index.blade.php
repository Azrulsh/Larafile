@inject('request', 'Illuminate\Http\Request')
@extends('layouts.app')

@section('content')
    <h3 class="page-title">@lang('quickadmin.files.title')</h3>
    @can('file_create')
        <p>

            @if (auth()->user()->hasFileLimit() && $userFilesCount >= \App\File::BASIC_LIMIT)
                <a href="{{ route('admin.files.create') }}" class="btn btn-success disabled">@lang('quickadmin.qa_add_new')</a>
                <a href="{{url('/admin/subscriptions')}}" class="btn btn-primary">Upgrade plan to Premium for $9.99/month</a>
            @else
                <a href="{{ route('admin.files.create') }}" class="btn btn-success">@lang('quickadmin.qa_add_new')</a>
            @endif
            @if(!is_null(Auth::getUser()->role_id) && config('quickadmin.can_see_all_records_role_id') == Auth::getUser()->role_id)
                @if(Session::get('File.filter', 'all') == 'my')
                    <a href="?filter=all" class="btn btn-default">Show all records</a>
                @else
                    <a href="?filter=my" class="btn btn-default">Filter my records</a>
                @endif
            @endif
        </p>
    @endcan

    @can('file_delete')
        <p>
        <ul class="list-inline">
            <li><a href="{{ route('admin.files.index') }}" style="{{ request('show_deleted') == 1 ? '' : 'font-weight: 700' }}">@lang('quickadmin.qa_all')</a></li>
            |
            <li><a href="{{ route('admin.files.index') }}?show_deleted=1" style="{{ request('show_deleted') == 1 ? 'font-weight: 700' : '' }}">@lang('quickadmin.qa_trash')</a></li>
        </ul>
        </p>
    @endcan


    <div class="panel panel-default">
        <div class="panel-heading">
            @lang('quickadmin.qa_list')
        </div>

        <div class="panel-body table-responsive">
            @include('partials.list-search', ['records' => $files])
            <table data-paging="false" data-searching="false" data-info="false" class="table table-bordered table-striped {{ count($files) > 0 ? 'datatable' : '' }} @can('file_delete') @if ( request('show_deleted') != 1 ) dt-select @endif @endcan">
                <thead>
                <tr>
                    @can('file_delete')
                        @if ( request('show_deleted') != 1 )
                            <th style="text-align:center;"><input type="checkbox" id="select-all"/></th>@endif
                    @endcan

                    <th>Filename</th>
                    <th>Folder</th>
                    @if( request('show_deleted') == 1 )
                        <th>&nbsp;</th>
                    @else
                        <th>&nbsp;</th>
                    @endif
                </tr>
                </thead>

                <tbody>

                @if (count($files) > 0)
                    @foreach ($files as $file)
                        <tr data-entry-id="{{ $file->id }}">
                            @can('file_delete')
                                @if ( request('show_deleted') != 1 )
                                    <td></td>@endif
                            @endcan
                            <td field-key='filename'> @foreach($file->getMedia('filename') as $media)
                                    <p class="form-group">
                                        @if (!$file->trashed() && $file->created_by_id == auth()->id())
                                            <a href="{{url('/admin/' . $file->uuid . '/download')}}" target="_blank">{{ $media->name }} ({{ $media->human_readable_size }})</a>
                                        @else
                                            {{ $media->name }} ({{ $media->human_readable_size }})
                                        @endif
                                    </p>
                                @endforeach</td>
                            <td field-key='folder'>{{ $file->folder->name ?? '' }}</td>
                            @if( request('show_deleted') == 1 )
                                <td>
                                    @if (auth()->user()->hasFileLimit() && $userFilesCount >= \App\File::BASIC_LIMIT)
                                        @can('file_delete')
                                            @include('partials.action-form', ['action' => route('admin.files.perma_del', $file->id), 'method' => 'DELETE', 'label' => 'quickadmin.qa_permadel'])
                                        @endcan
                                    @else
                                    @can('file_delete')
                                        @include('partials.action-form', ['action' => route('admin.files.restore', $file->id), 'method' => 'POST', 'label' => 'quickadmin.qa_restore'])
                                    @endcan
                                    @can('file_delete')
                                        @include('partials.action-form', ['action' => route('admin.files.perma_del', $file->id), 'method' => 'DELETE', 'label' => 'quickadmin.qa_permadel'])
                                    @endcan
                                        @endif
                                </td>

                            @else
                                <td>
                                    @if ($file->created_by_id == auth()->id())
                                        <a href="{{ route('admin.files.show', $file->id) }}" class="btn btn-xs btn-primary">@lang('quickadmin.qa_view')</a>
                                        <a href="{{ route('admin.files.edit', $file->id) }}" class="btn btn-xs btn-info">@lang('quickadmin.qa_edit')</a>
                                        <a href="{{ url('admin/'.$file->uuid.'/download') }}" class="btn btn-xs btn-success">Download</a>
                                    @endif
                                    @can('file_delete')
                                        @include('partials.action-form', ['action' => route('admin.files.destroy', $file->id), 'method' => 'DELETE', 'label' => 'quickadmin.qa_delete'])
                                    @endcan
                                </td>
                            @endif
                        </tr>
                    @endforeach
                @else
                    <tr>
                        <td colspan="9">@lang('quickadmin.qa_no_entries_in_table')</td>
                    </tr>
                @endif
                </tbody>
            </table>
            {{ $files->links('pagination::bootstrap-4') }}
        </div>
    </div>



@stop

@section('javascript')
    <script>
        @can('file_delete')
                @if ( request('show_deleted') != 1 ) window.route_mass_crud_entries_destroy = '{{ route('admin.files.mass_destroy') }}'; @endif
        @endcan

    </script>
@endsection
