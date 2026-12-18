@extends('layouts.app')

@section('content')
    <h3 class="page-title">@lang('quickadmin.files.title')</h3>
    <form method="POST" action="{{ route('admin.files.store') }}" enctype="multipart/form-data">
        @csrf

    <div class="panel panel-default">
        <div class="panel-heading">
            @lang('quickadmin.qa_create')
        </div>

        <div class="panel-body">
            <div class="row">
                <div class="col-xs-12 form-group">
                    <label for="folder_id" class="control-label">{{ trans('quickadmin.files.fields.folder').'*' }}</label>
                    <select name="folder_id" id="folder_id" class="form-control select2" required>
                        @foreach($folders as $optionId => $optionLabel)
                            <option value="{{ $optionId }}" @selected((string) old('folder_id', request('folder_id')) === (string) $optionId)>{{ $optionLabel }}</option>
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
                    <label for="my_id" class="control-label">{{ trans('quickadmin.files.fields.filename').'*' }}</label>
                    <input type="file" name="filename[]" id="my_id" class="form-control file-upload"
                           data-url="{{ route('admin.media.upload') }}" data-bucket="filename" data-filekey="filename" multiple>
                    <p class="help-block"></p>
                    <div class="photo-block">
                        <div class="progress-bar form-group">&nbsp;</div>
                        <div class="files-list"></div>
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

    <input type="submit" class="btn btn-danger" id="submitBtn" value="{{ trans('quickadmin.qa_save') }}">
    </form>
@stop

@section('javascript')
    @parent

    @include('admin.files.upload', ['replaceId' => null, 'remaining' => $limited ? \App\File::BASIC_LIMIT - $userFilesCount : null])
@stop
