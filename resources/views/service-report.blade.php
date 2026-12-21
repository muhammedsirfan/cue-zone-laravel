@extends('invoice-layout')
@section('title', 'Service report')
@section('content')
<nav><button id="print">Print / save PDF</button></nav>
<h1>{{ $vendor->name }}</h1>
<p>{{ $from->format('d M Y') }} &ndash; {{ $to->format('d M Y') }}</p>
<p>Revenue {{ $report['totals']['currency'] }} {{ $report['totals']['revenue'] }}</p>
<p>Cancelled {{ $report['totals']['cancelled'] }} &middot; Average turnaround {{ $report['totals']['turnaroundDays'] ?? 'N/A' }} days</p>
<p>Voice usage {{ round($report['voiceSeconds']/60, 1) }} minutes</p>
<table>
    <thead><tr><th>Period</th><th>Received</th><th>Delivered</th><th>Revenue</th></tr></thead>
    <tbody>
        @foreach($report['series'] as $row)
            <tr><td>{{ $row['period'] }}</td><td>{{ $row['received'] }}</td><td>{{ $row['delivered'] }}</td><td>{{ $row['revenue'] }}</td></tr>
        @endforeach
    </tbody>
</table>
<script nonce="{{ Vite::cspNonce() }}">
    document.getElementById('print').onclick = () => window.print();
</script>
@endsection
