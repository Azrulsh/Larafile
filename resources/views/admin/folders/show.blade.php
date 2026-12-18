@extends('layouts.app')

@section('content')
    <h3 class="page-title">{{$folder->name}}</h3>
    <p>

        @if (auth()->user()->hasFileLimit() && $userFilesCount >= \App\File::BASIC_LIMIT)
            <a href="{{url('admin/files/create?folder_id=' . $folder->id)}}" class="btn btn-success disabled">Add file to this Folder</a>
            <a href="{{url('/admin/subscriptions')}}" class="btn btn-primary">Upgrade plan to Premium for $9.99/month</a>
        @else
            <a href="{{url('admin/files/create?folder_id=' . $folder->id)}}" class="btn btn-success">Add New File to this Folder</a>
        @endif
    </p>
    <div class="panel panel-default">
        <div class="panel-heading">
            Files
        </div>
        {{--<div class="tab-content">--}}

        {{--<div role="tabpanel" class="tab-pane active" id="files">--}}
        <div class="panel-body table-responsive">
            @include('partials.list-search', ['records' => $files])
            <table data-paging="false" data-searching="false" data-info="false" class="table table-bordered table-striped {{ count($files) > 0 ? 'datatable' : '' }} @can('file_delete') @if ( request('show_deleted') != 1 ) dt-select @endif @endcan">
                <thead>
                <tr>
                    @can('file_delete')
                        @if ( request('show_deleted') != 1 )
                            @include('partials.bulk-select', ['action' => route('admin.files.mass_destroy')])
                        @endif
                    @endcan

                    <th>Filename</th>
                    <th>Folder</th>
                    @if( request('show_deleted') == 1 )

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
                            <td field-key='folder'>{{ $folder->name }}</td>
                            @if( request('show_deleted') == 1 )
                                <td>
                                    @can('file_delete')
                                        @include('partials.action-form', ['action' => route('admin.files.restore', $file->id), 'method' => 'POST', 'label' => 'quickadmin.qa_restore'])
                                    @endcan
                                    @can('file_delete')
                                        @include('partials.action-form', ['action' => route('admin.files.perma_del', $file->id), 'method' => 'DELETE', 'label' => 'quickadmin.qa_permadel'])
                                    @endcan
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
    {{--</div>--}}
    {{--</div>--}}

    <p>&nbsp;</p>

    <a href="{{ route('admin.folders.index') }}" class="btn btn-default">@lang('quickadmin.qa_back_to_list')</a>


@stop
