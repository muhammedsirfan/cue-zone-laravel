@extends('invoice-layout')
@section('title', 'Activity')
@section('content')
<nav><a href="{{ $back }}">&larr; Back</a></nav>
<h1>Activity</h1>
<table>
    <thead><tr><th>Time</th><th>Resource</th><th>Action</th><th>User ID</th></tr></thead>
    <tbody>
        @forelse($rows as $row)
            <tr>
                <td>{{ $row->created_at }}</td>
                <td>{{ class_basename($row->auditable_type) }} #{{ $row->auditable_id }}</td>
                <td>{{ $row->event }}</td>
                <td>{{ $row->user_id ?? 'System' }}</td>
            </tr>
        @empty
            <tr><td colspan="4">No activity yet.</td></tr>
        @endforelse
    </tbody>
</table>
<nav>
    @if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Previous</a>@endif
    @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Next</a>@endif
</nav>
@endsection
