@extends('invoice-layout')
@section('title', 'Service assistant')
@section('content')
<nav><a href="{{ route('tracking.show', $token) }}">&larr; {{ $ticket->number }}</a></nav>
<h1>AI service assistant</h1>
<p>This is an AI conversation. Messages and call audio are processed by Google Gemini. Keep personal and payment details private.</p>
<label>Language<select id="language">
    @foreach($languages as $lang)
        <option value="{{ $lang }}">{{ ['en'=>'English','ar'=>'Arabic','hi'=>'Hindi'][$lang] }}</option>
    @endforeach
</select></label>
<section id="conversation" role="log" aria-live="polite" dir="auto"></section>
<form id="question">
    @csrf
    <label>Ask about your service<textarea name="message" maxlength="1000" rows="3" required dir="auto"></textarea></label>
    <div class="row">
        <button class="primary" id="send">Send message</button>
        <button type="button" id="callback">Request a human callback</button>
    </div>
</form>
@if($features['call'])
    <section id="voice">
        <h2>Voice call</h2>
        <p class="muted">Start a call to speak with the AI assistant. A call lasts up to ten minutes.</p>
        <button id="start">Start call</button>
        <button id="mute" hidden>Mute</button>
        <button id="end" hidden>Hang up</button>
        <p id="timer" role="status"></p>
    </section>
@endif
<p id="notice" role="status"></p>
<script nonce="{{ Vite::cspNonce() }}">
    const byId = id => document.getElementById(id);
    const form = byId('question');
    const notice = byId('notice');
    const language = byId('language');
    const log = byId('conversation');
    const endpoint = @js(route('assistant.open', $token));
    function caption(who, text) {
        if (!text) return;
        const row = document.createElement('p');
        row.dir = 'auto';
        row.textContent = who + ' - ' + text;
        log.append(row);
        while (log.children.length > 32) log.firstElementChild.remove();
    }
    async function send(action, data = {}) {
        const response = await fetch(endpoint + '/' + action, {
            method: 'POST', keepalive: action === 'end',
            headers: {'X-CSRF-TOKEN': form.elements._token.value, 'Accept':'application/json', 'Content-Type':'application/json'},
            body: JSON.stringify({language:language.value, ...data})
        });
        if (!response.ok) throw new Error('Unavailable');
        return response.json();
    }
    form.onsubmit = async event => {
        event.preventDefault();
        const message = form.elements.message.value.trim();
        if (!message) return;
        byId('send').disabled = true;
        caption('You', message);
        form.elements.message.value = '';
        notice.textContent = 'Waiting for a reply...';
        try {
            const reply = await send('chat', {message});
            caption('AI', reply.text);
            notice.textContent = '';
        } catch {
            notice.textContent = 'Assistant unavailable. You can request a callback.';
        } finally {
            byId('send').disabled = false;
        }
    };
    byId('callback').onclick = async event => {
        event.target.disabled = true;
        try {
            await send('callback');
            notice.textContent = 'Callback requested. The shop will contact you.';
        } catch {
            event.target.disabled = false;
            notice.textContent = 'Unable to request a callback. Please contact the shop directly.';
        }
    };
    @if($features['call'])
        @include('live-audio')
    @endif
</script>
@endsection
