@php
    $page = $records->getPageName();
    $key = $page === 'page' ? 'q' : $page.'_q';
@endphp
<form method="get" class="form-inline form-group" role="search">
    @if($page !== 'page')
        <input type="hidden" name="tab" value="{{ $page }}">
    @endif
    @foreach(request()->only(['filter', 'show_deleted', 'folders', 'files', 'folders_q', 'files_q']) as $name => $value)
        @if($name !== $page && $name !== $key && is_scalar($value))
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach
    <input type="search" class="form-control input-sm" name="{{ $key }}" aria-label="Search all records"
           value="{{ is_string(request($key)) ? request($key) : '' }}">
    <button class="btn btn-default btn-sm" type="submit">{{ __('Search') }}</button>
</form>
