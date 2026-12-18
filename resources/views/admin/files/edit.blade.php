@extends('layouts.app')

@section('content')
    <h3 class="page-title">@lang('quickadmin.files.title')</h3>
    
    <form method="POST" action="{{ route('admin.files.update', $file->id) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

    <div class="panel panel-default">
        <div class="panel-heading">
            @lang('quickadmin.qa_edit')
        </div>

        <div class="panel-body">
            <div class="row">
                <div class="col-xs-12 form-group">
                    <label for="folder_id" class="control-label">{{ trans('quickadmin.files.fields.folder').'*' }}</label>
                    <select name="folder_id" id="folder_id" class="form-control select2" required>
                        @foreach($folders as $optionId => $optionLabel)
                            <option value="{{ $optionId }}" @selected((string) old('folder_id', $file->folder_id) === (string) $optionId)>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                    <p class="help-block"></p>
                    @if($errors->has('folder_id'))
                        <p class="help-block">
                            {{ $errors->first('folder_id') }}
                        </p>
                    @endif
                </div>
            </div>
            <div class="row">
                <div class="col-xs-12 form-group">
                    <label for="filename" class="control-label">{{ trans('quickadmin.files.fields.filename').'*' }}</label>
                    <input type="file" name="filename[]" id="filename" class="form-control file-upload"
                           data-url="{{ route('admin.media.upload') }}" data-bucket="filename" data-filekey="filename">
                    <p class="help-block"></p>
                    <div class="photo-block">
                        <div class="progress-bar form-group">&nbsp;</div>
                        <div class="files-list">
                            @foreach($file->getMedia('filename') as $media)
                                <p class="form-group">
                                    <a href="{{ url('admin/'.$file->uuid.'/download') }}" target="_blank">{{ $media->name }} ({{ $media->human_readable_size }})</a>
                                </p>
                            @endforeach
                        </div>
                    </div>
                    @if($errors->has('filename'))
                        <p class="help-block">
                            {{ $errors->first('filename') }}
                        </p>
                    @endif
                </div>
            </div>
            
        </div>
    </div>

    <input type="submit" class="btn btn-danger" value="{{ trans('quickadmin.qa_update') }}">
    </form>
@stop

@section('javascript')
    @parent

    @include('admin.files.upload', ['replaceId' => $file->id, 'remaining' => null])
@stop
