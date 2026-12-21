@extends('invoice-layout')
@section('title', $name)
@section('content')
@if($logo)<img class="logo" src="{{ $logo }}" alt="">@endif
<h1>{{ $name }}</h1>
<p>{{ $phone }}</p>
@if($reference = session('booking.'.$vendor->id))
    <section>
        <h2>Request received &middot; {{ $reference }}</h2>
        <p>Keep this number. The shop will contact you to confirm your service.</p>
    </section>
@else
    <section>
        <h2>Request a service</h2>
        @if($voice)
            <section id="voice">
                <p>Optional AI booking call. Google Gemini processes your call audio. Review the draft before sending it.</p>
                <label>Language<select id="language">
                    @foreach($languages as $lang)
                        <option value="{{ $lang }}">{{ ['en'=>'English','ar'=>'Arabic','hi'=>'Hindi'][$lang] }}</option>
                    @endforeach
                </select></label>
                <button type="button" id="start">Start call</button>
                <button type="button" id="mute" hidden>Mute</button>
                <button type="button" id="end" hidden>Hang up</button>
                <p id="timer"></p>
                <p id="captions" role="log" dir="auto"></p>
            </section>
        @endif
        <form id="booking" method="post" action="{{ route('booking.store', $vendor->slug) }}">
            @csrf
            <div class="row">
                <label>Name<input required autocomplete="name" name="name" maxlength="120" value="{{ old('name') }}"></label>
                <label>Phone<input required autocomplete="tel" type="tel" name="phone" maxlength="32" value="{{ old('phone') }}"></label>
            </div>
            <label>Email (optional)<input autocomplete="email" name="email" type="email" value="{{ old('email') }}"></label>
            <label>What needs attention?<textarea required name="problem" rows="4" maxlength="4000">{{ old('problem') }}</textarea></label>
            <label>Service address (optional)<input name="address" maxlength="255" value="{{ old('address') }}"></label>
            <input type="hidden" name="latitude">
            <input type="hidden" name="longitude">
            <div class="row">
                <button type="button" id="pin">Include my location</button>
                <button class="primary">Send request</button>
            </div>
            <p id="notice" role="status" class="muted"></p>
        </form>
    </section>
    <script nonce="{{ Vite::cspNonce() }}">
        const pin = document.getElementById('pin');
        const notice = document.getElementById('notice');
        const fields = pin.form.elements;
        pin.hidden = !navigator.geolocation;
        pin.onclick = () => {
            if (fields.latitude.value) {
                fields.latitude.value = fields.longitude.value = '';
                pin.textContent = 'Include my location';
                notice.textContent = 'Location removed.';
                return;
            }
            pin.disabled = true;
            navigator.geolocation.getCurrentPosition(({coords}) => {
                fields.latitude.value = coords.latitude.toFixed(6);
                fields.longitude.value = coords.longitude.toFixed(6);
                pin.textContent = 'Remove location';
                notice.textContent = 'Your coordinates will be included when you send this request.';
                pin.disabled = false;
            }, () => {
                notice.textContent = 'Location unavailable. You can type an address instead.';
                pin.disabled = false;
            }, {timeout:10000});
        };
    </script>
    @if($voice)
        <script nonce="{{ Vite::cspNonce() }}">
            (() => {
                const byId = id => document.getElementById(id);
                const form = byId('booking');
                const language = byId('language');
                const notice = byId('notice');
                function caption(who, text) {
                    if (text) byId('captions').textContent = who + ' - ' + text;
                }
                async function send(action, data = {}) {
                    const response = await fetch(form.action + '/call/' + action, {
                        method:'POST', keepalive: action === 'end',
                        headers:{'X-CSRF-TOKEN': form.elements._token.value, 'Accept':'application/json', 'Content-Type':'application/json'},
                        body: JSON.stringify({language:language.value, ...data})
                    });
                    if (!response.ok) throw new Error('Unavailable');
                    return response.json();
                }
                @include('live-audio', ['bookingMode'=>true])
            })();
        </script>
    @endif
@endif
@endsection
