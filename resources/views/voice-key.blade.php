@extends('invoice-layout')
@section('title', 'New agent key')
@section('content')
<h1>Agent key created</h1>
<p>Store this secret securely now. Only its final six characters will be shown again.</p>
<label>Bearer token<input readonly value="{{ $secret }}" autocomplete="off"></label>
<a href="{{ route('vendor.voice') }}">Back to voice settings</a>
@endsection
