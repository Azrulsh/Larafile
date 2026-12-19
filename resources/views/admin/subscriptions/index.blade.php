@inject('request', 'Illuminate\Http\Request')
@extends('layouts.app')

@section('content')
    <h3 class="page-title">Subscriptions</h3>

    @if(!config('services.stripe.key') || !config('services.stripe.secret'))
        <div class="alert alert-danger">
            <p>
                Subscriptions are currently unavailable.
            </p>
        </div>
    @else
        @forelse($roles->chunk(3) as $chunk)
            <div class="row">
                <div class="col-md-10 col-md-offset-1">
                    <div class="row">
                        @foreach ($chunk as $plan)
                            <div class="col-xs-6 col-sm-6 col-md-4 col-lg-4">
                                <div class="panel @if($plan->id == $user_role) panel-success @endif">
                                    <div class="panel-heading text-center">
                                        <h3 style="text-transform: uppercase;">{{ $plan->title }} plan</h3>
                                        @if($plan->id == $user_role)
                                            Your current plan
                                        @endif
                                    </div>
                                    <div class="panel-body text-center">
                                        <p style="font-size:24px"><strong>${{ $plan->price }} / month</strong></p>
                                    </div>
                                    <div class="panel-footer text-center">
                                        @unless($plan->id == $user_role)
                                            <form method="POST" action="{{ route('admin.subscriptions.update', $plan->id) }}" id="role-{{ $plan->id }}">
                                                @csrf
                                                @method('PUT')
                                            <script
                                                    src="https://checkout.stripe.com/checkout.js" class="stripe-button"
                                                    data-key="{{ config('services.stripe.key') }}"
                                                    data-amount="{{ $plan->price * 100 }}"
                                                    data-currency="usd"
                                                    data-name="{{ config('app.name') }}"
                                                    data-label="Subscribe now!"
                                                    data-description="Subscription"
                                                    data-image="https://stripe.com/img/documentation/checkout/marketplace.png"
                                                    data-locale="auto"
                                                    data-zip-code="false"
                                            >
                                            </script>
                                            </form>
                                            @else
                                                <form method="POST" action="{{ route('admin.subscriptions.destroy', $plan->id) }}" id="role-{{ $plan->id }}">
                                                    @csrf
                                                    @method('DELETE')
                                                <button class="btn btn-warning">
                                                    <i class="fa fa-times" aria-hidden="true"></i>
                                                    Unsubscribe
                                                </button>
                                                </form>
                                                @endunless
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @empty
            <div class="alert alert-danger">
                <p>No subscription plans are available.</p>
            </div>
        @endforelse
    @endif
@stop
