@extends('invoice-layout')
@section('title', 'Service tracking')
@section('content')
<nav><strong>Cue Zone</strong><a href="{{ route('login') }}">Staff sign-in &rarr;</a></nav>
<section>
    <h1>Track your service</h1>
    <p>Scan the QR code on your receipt or paste the private tracking link your shop sent you.</p>
    <form action="{{ route('front.track') }}" method="post">
        @csrf
        <label>Tracking link<input name="link" maxlength="512" autocomplete="off" required></label>
        <button class="primary">View progress</button>
    </form>
</section>
<section>
    <h2>Request a service</h2>
    <p>Enter the shop code from your service provider to open its booking page.</p>
    <form action="{{ route('front.book') }}" method="post">
        @csrf
        <label>Shop code<input name="slug" required maxlength="120" pattern="[a-zA-Z0-9_-]+"></label>
        <button>Find shop</button>
    </form>
</section>
<section>
    <h2>For service teams</h2>
    <p>Receive items, inspect them and send an estimate. Customers can follow the repair, review the estimate and see when the order is ready for collection.</p>
    @foreach($plans as $plan)
        <section>
            <div class="row">
                <strong>{{ $plan->name }}</strong>
                <span>From {{ $plan->currency }} {{ $plan->staff_bands[0]['price'] ?? $plan->monthly_price }} per month</span>
            </div>
            <p>{{ $plan->description }}</p>
            <p class="muted">Up to {{ $plan->max_users }} active users</p>
        </section>
    @endforeach
</section>
@endsection
