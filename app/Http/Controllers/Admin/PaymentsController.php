<?php

namespace App\Http\Controllers\Admin;

use App\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePaymentsRequest;
use App\Http\Requests\Admin\UpdatePaymentsRequest;

class PaymentsController extends Controller
{
    /**
     * Display a listing of Payment.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (! Gate::allows('payment_access')) {
            return abort(401);
        }

        $query = Payment::with(['user:id,email', 'role:id,title'])
            ->when(! Gate::allows('user_management_access'), function ($query) {
                $query->where('user_id', auth()->id());
            });
        $payments = $this->listing($query, ['user.email', 'role.title', 'payment_amount']);

        return view('admin.payments.index', compact('payments'));
    }


}
