@extends('invoice-layout')
@section('title', $invoice->number)
@section('content')
<nav>
    <a href="{{ route('vendor.tickets.invoices.index', $ticket) }}">&larr; Invoices</a>
    <button class="primary" id="print">Print / save PDF</button>
</nav>
<header>
    <div>
        <h1>{{ $doc['seller'] }}</h1>
        <p>{{ $doc['address'] }}<br>{{ $doc['phone'] }}</p>
        @if($doc['tax_number'])<p>Tax no. {{ $doc['tax_number'] }}</p>@endif
    </div>
    <div>
        <h2>Invoice {{ $invoice->number }}</h2>
        <p>{{ $invoice->created_at->format('d M Y') }} &middot; {{ $doc['ticket'] }}</p>
    </div>
</header>
@if(!$invoice->active)
    <h2 class="danger">Cancelled on {{ $invoice->cancelled_at->format('d M Y') }}</h2>
    <p class="controls">{{ $invoice->reason }}</p>
@endif
<section>
    <p>Bill to <strong>{{ $doc['customer'] }}</strong></p>
    <table>
        <thead><tr><th>Description</th><th>Qty</th><th>Unit price</th><th>Amount</th></tr></thead>
        <tbody>
        @foreach($doc['lines'] as $line)
            <tr>
                <td>{{ $line['description'] }}</td><td>{{ $line['quantity'] }}</td>
                <td>{{ $line['price'] }}</td><td>{{ $line['amount'] }}</td>
            </tr>
        @endforeach
        <tr><td colspan="3">Subtotal</td><td>{{ $doc['subtotal'] }}</td></tr>
        <tr><td colspan="3">Tax ({{ $doc['rate'] }}%)</td><td>{{ $doc['tax'] }}</td></tr>
        <tr><th colspan="3">Total ({{ $doc['currency'] }})</th><th>{{ $invoice->total }}</th></tr>
        </tbody>
    </table>
</section>
@if($canCancel)
    <details class="controls">
        <summary class="danger">Cancel this invoice</summary>
        <form method="post" action="{{ route('vendor.tickets.invoices.cancel', [$ticket, $invoice->id]) }}">
            @csrf
            <label>Reason for cancellation <input name="reason" required maxlength="500"></label>
            <button class="danger">Confirm cancellation</button>
        </form>
    </details>
@endif
<script nonce="{{ Vite::cspNonce() }}">
    document.getElementById('print').addEventListener('click', () => window.print());
</script>
@endsection
