@extends('invoice-layout')
@section('title', 'Customer invoices')
@section('content')
<nav><a href="{{ route('vendor.tickets.show', $ticket) }}">&larr; {{ $ticket->number }}</a></nav>
<h1>Customer invoices</h1>
@if($admin)
    <form class="row" method="post" action="{{ route('vendor.tickets.invoices.settings', $ticket) }}">
        @csrf
        @method('PUT')
        <span>Invoicing is {{ $settings->invoices_enabled ? 'on' : 'off' }} for this shop.</span>
        <button name="enabled" value="{{ $settings->invoices_enabled ? 0 : 1 }}">
            {{ $settings->invoices_enabled ? 'Disable' : 'Enable' }} for shop
        </button>
    </form>
@endif
@forelse($invoices as $invoice)
    <section class="row">
        <a href="{{ route('vendor.tickets.invoices.show', [$ticket, $invoice->id]) }}">{{ $invoice->number }}</a>
        <span>{{ $invoice->created_at->format('d M Y') }}</span>
        <strong>{{ $invoice->document['currency'] }} {{ $invoice->total }}</strong>
        <span>{{ $invoice->active ? 'Issued' : 'Cancelled' }}</span>
    </section>
@empty
    <p>No invoices for this ticket.</p>
@endforelse
@if($canIssue)
    <section>
        <h2>New invoice</h2>
        <form method="post" action="{{ route('vendor.tickets.invoices.store', $ticket) }}">
            @csrf
            <label>Bill to
                <input name="customer" required maxlength="200" value="{{ old('customer', $ticket->customer->name) }}">
            </label>
            <div id="lines">
                @foreach(old('lines', $lines ?: [[]]) as $line)
                    <div class="line">
                        <label>Description
                            <input name="lines[{{ $loop->index }}][description]" required maxlength="200" value="{{ $line['description'] ?? '' }}">
                        </label>
                        <label>Quantity
                            <input name="lines[{{ $loop->index }}][quantity]" type="number" required step=".01" min=".01" max="99999.99" value="{{ $line['quantity'] ?? 1 }}">
                        </label>
                        <label>Unit price
                            <input name="lines[{{ $loop->index }}][unit_price]" type="number" required min="0" step=".01" max="99999999.99" value="{{ $line['unit_price'] ?? '' }}">
                        </label>
                        <button type="button">Remove</button>
                    </div>
                @endforeach
            </div>
            <button type="button" id="add">+ Add line</button>
            <footer class="row">
                <span>Tax {{ $settings->tax_percent }}% &middot; {{ $ticket->vendor->currency }} <strong id="total"></strong></span>
                <button class="primary">Issue invoice</button>
            </footer>
        </form>
    </section>
    <script nonce="{{ Vite::cspNonce() }}">
        const lines = document.getElementById('lines');
        const add = document.getElementById('add');
        let next = lines.childElementCount;
        function update() {
            let cents = 0n;
            for (const row of lines.children) {
                const [, quantity, price] = row.querySelectorAll('input');
                const units = field => BigInt(Math.round((field.valueAsNumber || 0) * 100));
                if (quantity.validity.valid && price.validity.valid) {
                    cents += (units(quantity) * units(price) + 50n) / 100n;
                }
                row.querySelector('button').disabled = lines.childElementCount === 1;
            }
            const rate = BigInt({{ (int) round($settings->tax_percent * 100) }});
            cents += (cents * rate + 5000n) / 10000n;
            document.getElementById('total').textContent = (cents / 100n) + '.' + String(cents % 100n).padStart(2,'0');
            add.disabled = lines.childElementCount >= 50;
        }
        add.addEventListener('click', () => {
            const row = lines.firstElementChild.cloneNode(true);
            for (const input of row.querySelectorAll('input')) {
                input.name = input.name.replace(/\[\d+\]/, '[' + next + ']');
                input.value = input.name.endsWith('[quantity]') ? '1' : '';
            }
            next++;
            lines.append(row);
            row.querySelector('input').focus();
            update();
        });
        lines.addEventListener('click', event => {
            if (event.target.matches('button') && lines.childElementCount > 1) {
                event.target.closest('.line').remove();
                update();
            }
        });
        lines.addEventListener('input', update);
        update();
    </script>
@endif
@endsection
