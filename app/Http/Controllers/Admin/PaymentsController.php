<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Payment;
use Illuminate\Support\Facades\Gate;

class PaymentsController extends Controller
{
    public function index()
    {
        abort_unless(Gate::allows('payment_access'), 401);

        $query = Payment::with(['user:id,email', 'role:id,title'])
            ->when(! Gate::allows('user_management_access'), function ($query) {
                $query->where('user_id', auth()->id());
            });
        $payments = $this->listing($query, ['user.email', 'role.title', 'payment_amount']);

        return view('admin.payments.index', compact('payments'));
    }
}
