@extends('invoice-layout')
@section('title', 'Messages')
@section('content')
<nav>
    <a href="{{ $back }}">&larr; {{ $ticket->number }}</a>
    <a href="{{ $url }}">Refresh messages</a>
</nav>
<h1>Ticket messages</h1>
<p class="muted">The shop and anyone with the tracking link can read these messages. Keep passwords and payment details private.</p>
@if($canSend)
    <form action="{{ $url }}" method="post">
        @csrf
        <label>Message<textarea name="body" required maxlength="2000" rows="3"></textarea></label>
        <button class="primary">Send message</button>
    </form>
@endif
@forelse($messages as $message)
    <section>
        <header>
            <strong>{{ $message->staff_id ? 'Shop' : 'Customer' }}</strong>
            <span class="muted">{{ $message->created_at->diffForHumans() }}</span>
        </header>
        <p>{{ $message->body }}</p>
    </section>
@empty
    <p>No messages yet.</p>
@endforelse
<nav>
    @if($messages->previousPageUrl())<a href="{{ $messages->previousPageUrl() }}">Newer</a>@endif
    @if($messages->nextPageUrl())<a href="{{ $messages->nextPageUrl() }}">Older</a>@endif
</nav>
@endsection
