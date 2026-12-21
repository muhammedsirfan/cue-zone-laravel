@extends('invoice-layout')
@section('title', $section)
@section('content')
<nav>
    <a href="{{ route('admin.dashboard') }}">&larr; Dashboard</a>
    @foreach(['billing','activity','voice','issues','system'] as $page)
        <a href="{{ route('admin.'.$page) }}">{{ ucfirst($page) }}</a>
    @endforeach
</nav>
<h1>{{ $section }}</h1>
<p><a href="{{ route('admin.starters') }}">Business defaults</a></p>
@if($section === 'Billing')
    <section>
        <h2>Monthly recurring revenue</h2>
        <p><a href="{{ route('admin.bands') }}">Manage staff pricing</a></p>
        @forelse($mrr as $currency => $total)
            <p>{{ $currency }} {{ number_format((float)$total, 2) }}</p>
        @empty
            <p>No active paid subscriptions.</p>
        @endforelse
    </section>
    <section>
        <nav><a href="?filter=all">All subscriptions</a><a href="?filter=due">Payments due</a><a href="?filter=trials">Trials</a></nav>
        @forelse($rows as $subscription)
            <div class="row">
                <a href="{{ route('admin.vendors.show', $subscription->vendor) }}">{{ $subscription->vendor->name }}</a>
                <span>{{ $subscription->plan->name }} &middot; {{ $subscription->vendor->status->label() }}</span>
                <span>{{ $subscription->currency }} {{ $subscription->monthly_amount }}</span>
                <a href="{{ route('admin.subscription-tools', $subscription->vendor) }}">Manage</a>
                <span>{{ $subscription->renews_on->format('d M Y') }}</span>
            </div>
        @empty
            <p>No matching subscriptions.</p>
        @endforelse
    </section>
@elseif($section === 'Voice')
    <p>Current billing period by shop. Overall counts only.</p>
    @foreach($rows as $row)
        <section>
            <h2>{{ $row['name'] }}</h2>
            <p>Since {{ $row['since'] }} &middot; {{ $row['calls'] }} calls &middot; {{ $row['minutes'] }} billed minutes &middot; {{ $row['chats'] }} chats</p>
            <p>Available balance {{ $row['balance'] }} credits</p>
        </section>
    @endforeach
@elseif($section === 'Issues')
    <nav><a href="?history=0">Open</a><a href="?history=1">All issues</a></nav>
    @forelse($rows as $issue)
        <section>
            <h2>#{{ $issue->id }} &middot; {{ $issue->component }}</h2>
            <p>{{ $issue->code }} &middot; {{ $issue->created_at }} &middot; Shop {{ $issue->vendor_id ?? 'unknown' }}</p>
            @if($issue->resolved_at)
                <p>Resolved {{ $issue->resolved_at }}</p>
            @else
                <form method="post" action="{{ route('admin.issues.resolve', $issue->id) }}">
                    @csrf
                    <button>Mark resolved</button>
                </form>
            @endif
        </section>
    @empty
        <p>No matching issues.</p>
    @endforelse
@else
    @foreach($services as $label => $value)
        <section class="row"><strong>{{ $label }}</strong><span>{{ $value }}</span></section>
    @endforeach
@endif
@isset($rows)
    <nav>
        @if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Previous</a>@endif
        @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Next</a>@endif
    </nav>
@endisset
@isset($payments)
    <section>
        <h2>Recent payments</h2>
        @foreach($payments as $payment)
            <div class="row">
                <a href="{{ route('admin.vendors.payments.receipt', [$payment->vendor, $payment]) }}">{{ $payment->receipt_number }}</a>
                <span>{{ $payment->vendor->name }}</span>
                <span>{{ $payment->paid_on->format('d M Y') }}</span>
                <span>{{ $payment->currency }} {{ $payment->amount }}</span>
            </div>
        @endforeach
    </section>
@endisset
@endsection
