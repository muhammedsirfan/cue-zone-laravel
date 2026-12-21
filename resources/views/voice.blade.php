@extends('invoice-layout')
@section('title', 'Voice agent')
@section('content')
<nav><a href="{{ route('vendor.welcome') }}">&larr; Shop setup</a></nav>
<h1>Voice agent</h1>
<p>Since {{ $usage['since'] }} &middot; {{ $usage['calls'] }} calls &middot; {{ $usage['minutes'] }} billed minutes &middot; {{ $usage['chats'] }} chats</p>
<p>Available balance: {{ $balance }} credits</p>
@if($balance < 10)
    <p class="danger">Low prepaid balance. Included usage applies before credits.</p>
@endif
<p>Configured driver: {{ $driver }}</p>
@if($included)
    <form method="post" action="{{ route('vendor.voice.update') }}">
        @csrf
        @method('PUT')
        <label>Agent API
            <select name="enabled"><option value="0">Off</option><option value="1" @selected($settings->voice_enabled)>On</option></select>
        </label>
        <label>Languages
            <select name="languages[]" multiple required>
                @foreach(['en'=>'English','ar'=>'Arabic','hi'=>'Hindi'] as $code=>$label)
                    <option value="{{ $code }}" @selected(in_array($code, $settings->voice_languages ?? ['en']))>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Greeting<textarea name="greeting" maxlength="500">{{ $settings->voice_greeting }}</textarea></label>
        <button class="primary">Save preferences</button>
    </form>
    <section>
        <h2>Issue an API key</h2>
        <form method="post" action="{{ route('vendor.voice.issue') }}">
            @csrf
            <label>Key name<input name="name" maxlength="80" required></label>
            <button>Create key</button>
        </form>
    </section>
@else
    <p>Voice access is unavailable on the current plan.</p>
@endif
<section>
    <h2>Agent keys</h2>
    @foreach($keys as $key)
        <div class="row">
            <span>{{ $key->name }} &middot; ...{{ $key->suffix }}</span>
            @if($key->revoked_at)
                <span>Revoked</span>
            @else
                <form method="post" action="{{ route('vendor.voice.revoke', $key->id) }}">
                    @csrf
                    @method('DELETE')
                    <button class="danger">Revoke key</button>
                </form>
            @endif
        </div>
    @endforeach
</section>
<section>
    <h2>Calls</h2>
    @forelse($calls as $call)
        <section>
            <p>{{ $call->created_at }} &middot; {{ $call->channel }} &middot; {{ $call->language }} &middot; ...{{ $call->last_four }}</p>
            <p>{{ $call->outcome ?? 'In progress' }} @if($call->ended_at) &middot; {{ $call->duration_seconds }} seconds @endif</p>
            <p>{{ $call->summary }}</p>
        </section>
    @empty
        <p>No calls yet.</p>
    @endforelse
    <nav>
        @if($calls->previousPageUrl())<a href="{{ $calls->previousPageUrl() }}">Newer</a>@endif
        @if($calls->nextPageUrl())<a href="{{ $calls->nextPageUrl() }}">Older</a>@endif
    </nav>
</section>
<section>
    <h2>Recent agent requests</h2>
    @foreach($activity as $entry)
        <p>{{ $entry->created_at }} &middot; Key #{{ $entry->key_id }} &middot; {{ $entry->action }} &middot; {{ $entry->status }}</p>
    @endforeach
</section>
@endsection
