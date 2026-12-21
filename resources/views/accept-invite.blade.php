@extends('invoice-layout')
@section('title', 'Set your password')
@section('content')
<h1>{{ $name }}</h1>
<form method="post" action="{{ route('invitation.accept', $token) }}">
    @csrf
    <label>New password<input type="password" name="password" autocomplete="new-password" required></label>
    <label>Confirm password<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
    <button class="primary">Set password</button>
</form>
@endsection
