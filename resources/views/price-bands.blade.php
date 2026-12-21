@extends('invoice-layout')
@section('title', 'Staff pricing')
@section('content')
<nav><a href="{{ route('admin.billing') }}">&larr; Billing</a></nav>
<h1>Monthly pricing by active users</h1>
<p>The first band starts at one user. Each next band starts after the previous limit. Leave all rows blank for flat pricing.</p>
<p>Prices apply to new subscriptions and when the active team changes on a banded plan. Recorded payments stay unchanged.</p>
@if(session('saved'))<p role="status">{{ session('saved') }} saved.</p>@endif
@foreach($plans as $plan)
    <section>
        <details>
            <summary>{{ $plan->name }} &middot; up to {{ $plan->max_users }} users &middot; {{ $plan->currency }}</summary>
            <form method="post" action="{{ route('admin.bands.update', $plan) }}">
                @csrf
                @method('PUT')
                <h2>Assistant allowances</h2>
                <p>Monthly allowances are used first. Set a rate to zero for free use beyond the allowance.</p>
                @foreach(['included_minutes'=>'Included minutes', 'included_chats'=>'Included chats', 'minute_cost'=>'Credits per extra minute', 'chat_cost'=>'Credits per extra chat'] as $key=>$label)
                    <label>{{ $label }}<input required type="number" min="0" name="{{ $key }}" value="{{ $plan->{$key} }}"></label>
                @endforeach
                <h2>Staff prices</h2>
                @for($i=0; $i<10; $i++)
                    <div class="row">
                        <label>Through user<input type="number" min="1" max="{{ $plan->max_users }}" name="bands[{{ $i }}][through]" value="{{ $plan->staff_bands[$i]['through'] ?? '' }}"></label>
                        <label>Monthly price<input type="number" min="0" step=".01" name="bands[{{ $i }}][price]" value="{{ $plan->staff_bands[$i]['price'] ?? '' }}"></label>
                    </div>
                @endfor
                <button class="primary">Save {{ $plan->name }}</button>
            </form>
        </details>
    </section>
@endforeach
@endsection
