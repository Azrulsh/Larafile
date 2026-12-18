@can($gateKey.'delete')
    @include('partials.action-form', ['action' => route($routeKey.'.restore', $row->id), 'method' => 'POST', 'label' => 'quickadmin.qa_restore'])
@endcan
@can($gateKey.'delete')
    @include('partials.action-form', ['action' => route($routeKey.'.perma_del', $row->id), 'method' => 'DELETE', 'label' => 'quickadmin.qa_permadel'])
@endcan
