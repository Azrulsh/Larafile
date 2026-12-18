@extends('layouts.app')

@section('content')
    <h3 class="page-title">@lang('quickadmin.users.title')</h3>
    
    <form method="POST" action="{{ route('admin.users.update', $user->id) }}">
        @csrf
        @method('PUT')

    <div class="panel panel-default">
        <div class="panel-heading">
            @lang('quickadmin.qa_edit')
        </div>

        <div class="panel-body">
            <div class="row">
                <div class="col-xs-12 form-group">
                    <label for="name" class="control-label">{{ trans('quickadmin.users.fields.name').'*' }}</label>
                    <input type="text" name="name" id="name" class="form-control" value="{{ old('name', $user->name) }}" required>
                    <p class="help-block"></p>
                    @if($errors->has('name'))
                        <p class="help-block">
                            {{ $errors->first('name') }}
                        </p>
                    @endif
                </div>
            </div>
            <div class="row">
                <div class="col-xs-12 form-group">
                    <label for="email" class="control-label">{{ trans('quickadmin.users.fields.email').'*' }}</label>
                    <input type="email" name="email" id="email" class="form-control" value="{{ old('email', $user->email) }}" required>
                    <p class="help-block"></p>
                    @if($errors->has('email'))
                        <p class="help-block">
                            {{ $errors->first('email') }}
                        </p>
                    @endif
                </div>
            </div>
            <div class="row">
                <div class="col-xs-12 form-group">
                    <label for="password" class="control-label">{{ trans('quickadmin.users.fields.password').'*' }}</label>
                    <input type="password" name="password" id="password" class="form-control">
                    <p class="help-block"></p>
                    @if($errors->has('password'))
                        <p class="help-block">
                            {{ $errors->first('password') }}
                        </p>
                    @endif
                </div>
            </div>
            <div class="row">
                <div class="col-xs-12 form-group">
                    <label for="role_id" class="control-label">{{ trans('quickadmin.users.fields.role').'*' }}</label>
                    <select name="role_id" id="role_id" class="form-control select2" required>
                        @foreach($roles as $optionId => $optionLabel)
                            <option value="{{ $optionId }}" @selected((string) old('role_id', $user->role_id) === (string) $optionId)>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                    <p class="help-block"></p>
                    @if($errors->has('role_id'))
                        <p class="help-block">
                            {{ $errors->first('role_id') }}
                        </p>
                    @endif
                </div>
            </div>
            
        </div>
    </div>

    <input type="submit" class="btn btn-danger" value="{{ trans('quickadmin.qa_update') }}">
    </form>
@stop

