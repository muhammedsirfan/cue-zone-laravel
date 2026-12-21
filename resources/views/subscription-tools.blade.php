@extends('invoice-layout')
@section('title', 'Subscription management')
@section('content')
<nav><a href="{{ route('admin.billing') }}">&larr; Billing</a></nav>
<h1>{{ $vendor->name }}</h1>
@if(session('saved'))<p role="status">Changes saved.</p>@endif
<p>{{ $subscription->plan->name }} &middot; {{ $subscription->currency }} {{ $subscription->monthly_amount }} monthly</p>
<form method="post">
    @csrf
    <label>New plan
        <select name="plan" required>
            <option value="">Choose a plan</option>
            @foreach($plans as $plan)
                <option value="{{ $plan->uuid }}">{{ $plan->name }}</option>
            @endforeach
        </select>
    </label>
    <p class="muted">Changing plans removes any current promotional discount.</p>
    <button name="action" value="plan">Apply plan</button>
</form>
@if($subscription->trial_ends_on)
    <section>
        <h2>Trial ends {{ $subscription->trial_ends_on->format('d M Y') }}</h2>
        <form method="post">
            @csrf
            <label>Extend through<input type="date" name="through" required></label>
            <button name="action" value="trial">Extend trial</button>
        </form>
    </section>
@endif
<section>
    <h2>Voice balance &middot; {{ $balance }} credits</h2>
    <form method="post">
        @csrf
        <input type="hidden" name="reference" value="{{ $reference }}">
        <label>Prepaid credits to add<input required name="minutes" type="number" min="1" max="100000"></label>
        <button name="action" value="minutes">Add credits</button>
    </form>
    <table>
        <thead><tr><th>Date</th><th>Entry</th><th>Credits</th></tr></thead>
        @foreach($entries as $entry)
            <tr><td>{{ $entry->created_at }}</td><td>{{ $entry->kind }}</td><td>{{ $entry->credits }}</td></tr>
        @endforeach
    </table>
</section>
@endsection
