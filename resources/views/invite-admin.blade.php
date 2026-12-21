@extends('invoice-layout')
@section('title', 'Admin invitation')
@section('content')
<nav><a href="{{ route('admin.vendors.show', $vendor) }}">&larr; {{ $vendor->name }}</a></nav>
<h1>Invite {{ $user->name }}</h1>
<p>{{ $user->email }}</p>
@isset($url)
    <label>Private setup link<input readonly value="{{ $url }}"></label>
    <p>{{ $sent === null ? 'Email was not requested.' : ($sent ? 'Submitted to the mail transport.' : 'Email delivery failed. Copy the link above.') }}</p>
@else
    <p>The new link will replace any previous one and expire after 24 hours. Share it only with the named administrator.</p>
    <form method="post" action="{{ route('admin.invite.issue', $vendor) }}">
        @csrf
        <button name="email" value="0">Create link</button>
        <button class="primary" name="email" value="1">Create and email link</button>
    </form>
@endisset
@endsection
