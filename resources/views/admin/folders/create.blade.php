@extends('layouts.app')

@section('content')
    <h3 class="page-title">@lang('quickadmin.folders.title')</h3>
    <form method="POST" action="{{ route('admin.folders.store') }}">
        @csrf

    <div class="panel panel-default">
        <div class="panel-heading">
            @lang('quickadmin.qa_create')
        </div>
        
        <div class="panel-body">
            <div class="row">
                <div class="col-xs-12 form-group">
                    <label for="name" class="control-label">{{ trans('quickadmin.folders.fields.name').'*' }}</label>
                    <input type="text" name="name" id="name" class="form-control" value="{{ old('name') }}" required>
                    <p class="help-block"></p>
                    @if($errors->has('name'))
                        <p class="help-block">
                            {{ $errors->first('name') }}
                        </p>
                    @endif
                </div>
            </div>
            
        </div>
    </div>

    <input type="submit" class="btn btn-danger" value="{{ trans('quickadmin.qa_save') }}">
    </form>
@stop

