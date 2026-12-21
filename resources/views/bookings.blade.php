@extends('invoice-layout')
@section('title', 'Bookings')
@section('content')
<nav>
    <a href="{{ route('vendor.dashboard') }}">&larr; Dashboard</a>
    @foreach(['new', 'converted', 'dismissed'] as $tab)
        <a href="?status={{ $tab }}" @if($tab === $status) aria-current="page" @endif>{{ ucfirst($tab) }}</a>
    @endforeach
</nav>
<h1>{{ ucfirst($status) }} bookings ({{ $bookings->total() }})</h1>
@forelse($bookings as $booking)
    <section>
        <header>
            <h2>B-{{ $booking->sequence }} &middot; {{ $booking->name }}</h2>
            <span class="muted">{{ $booking->created_at->diffForHumans() }}</span>
        </header>
        <p>{{ $booking->phone }} {{ $booking->email }}</p>
        <p>{{ $booking->problem }}</p>
        <p>{{ $booking->address }}</p>
        @if($booking->latitude !== null)
            <p>Location {{ $booking->latitude }}, {{ $booking->longitude }}</p>
        @endif
        @if($status === 'new')
            <div class="row">
                @if($canCreate)
                    <a href="{{ route('vendor.tickets.create', ['booking' => $booking->uuid]) }}">Create ticket &rarr;</a>
                @endif
                <form method="post" action="{{ route('vendor.bookings.dismiss', $booking) }}">
                    @csrf
                    <button>Dismiss request</button>
                </form>
            </div>
        @elseif($canView && $booking->ticket)
            <a href="{{ route('vendor.tickets.show', $booking->ticket) }}">{{ $booking->ticket->number }}</a>
        @endif
    </section>
@empty
    <p>No {{ $status }} requests.</p>
@endforelse
<footer class="row">
    @if($bookings->previousPageUrl())<a href="{{ $bookings->previousPageUrl() }}">Previous</a>@endif
    @if($bookings->nextPageUrl())<a href="{{ $bookings->nextPageUrl() }}">Next</a>@endif
</footer>
@endsection
