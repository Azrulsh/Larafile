<form method="POST" action="{{ $action }}" style="display: inline-block;"
      data-confirm="{{ $confirmation ?? trans('quickadmin.qa_are_you_sure') }}" onsubmit="return confirm(this.dataset.confirm)">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif
    <input type="submit" class="btn btn-xs {{ $method === 'POST' ? 'btn-success' : 'btn-danger' }}" value="{{ trans($label) }}">
</form>
