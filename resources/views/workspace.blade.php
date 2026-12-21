@extends('invoice-layout')
@section('title', 'Shop setup')
@section('content')
<nav>
    <a href="{{ route('vendor.dashboard') }}">&larr; Dashboard</a>
    <a href="{{ route('vendor.reports.index') }}">Reports</a>
    <a href="{{ route('vendor.voice') }}">Voice</a>
    <a href="{{ route('vendor.audit') }}">Activity</a>
</nav>
<h1>{{ $vendor->name }}</h1>
@if(session('saved'))<p role="status">Shop settings saved.</p>@endif
<section>
    <h2>Getting started</h2>
    @foreach($checks as $label => [$route, $done])
        <div class="row">
            <a href="{{ route('vendor.'.$route) }}">{{ $label }}</a>
            <span>{{ $done ? 'Complete' : 'Set up' }}</span>
        </div>
    @endforeach
</section>
<form method="post" action="{{ route('vendor.workflow.update') }}">
    @csrf
    @method('PUT')
    <section>
        <h2>Public pages</h2>
        <label>Website<input type="url" name="website" placeholder="https://" value="{{ old('website', $settings->website) }}"></label>
        <label>Time zone<select name="timezone">
            @foreach(timezone_identifiers_list() as $zone)
                <option @selected(old('timezone', $vendor->timezone) === $zone)>{{ $zone }}</option>
            @endforeach
        </select></label>
        <div class="row">
            @foreach(['tracking_enabled'=>'Tracking links','show_items'=>'Item details','show_delivery'=>'Expected date','show_notes'=>'Public notes'] as $key=>$label)
                <label>{{ $label }}<select name="{{ $key }}">
                    <option value="0">Off</option>
                    <option value="1" @selected(old($key, $settings->{$key} ?? true))>On</option>
                </select></label>
            @endforeach
        </div>
        <p>Staff sign-in &middot; {{ route('shop.login', $vendor->slug) }}</p>
        @if($settings->bookings_enabled)
            <p><a href="{{ route('booking.create', $vendor->slug) }}">{{ route('booking.create', $vendor->slug) }}</a></p>
        @endif
        <div class="row">
            @foreach(['bookings' => 'Booking requests', 'chat' => 'Ticket messages'] as $key => $label)
                <label>{{ $label }}
                    <select name="{{ $key }}">
                        <option value="0">Off</option>
                        <option value="1" @selected(old($key, $settings->{$key.'_enabled'}))>On</option>
                    </select>
                </label>
            @endforeach
        </div>
    </section>
    <section>
        <h2>Automatic customer notifications</h2>
        <p class="muted">SMS requires plan access. Manual email requests remain available to authorised staff.</p>
        <div class="row">
            @foreach(['email_updates'=>'Email','sms_updates'=>'SMS','all_steps'=>'Every stage by email'] as $key=>$label)
                <label>{{ $label }}<select name="{{ $key }}">
                    <option value="0">Off</option>
                    <option value="1" @selected(old($key, $settings->{$key}))>On</option>
                </select></label>
            @endforeach
        </div>
    </section>
    <section>
        <h2>English tracking page</h2>
        <p class="muted">Leave a name blank to keep the standard step name.</p>
        @foreach($steps as $step)
            <label>{{ $step['label'] }}
                <input maxlength="48" name="names[{{ $step['value'] }}]" placeholder="{{ $step['label'] }}"
                    value="{{ old('names.'.$step['value'], $settings->step_names[$step['value']] ?? '') }}">
            </label>
        @endforeach
    </section>
    <section>
        <h2>Extra label sizes</h2>
        <p class="muted">Enter both dimensions in millimetres. Clear both to remove a size.</p>
        @for($i = 0; $i < 4; $i++)
            <div class="row">
                <label>Width<input type="number" min="50" max="120" name="sizes[{{ $i }}][width]" value="{{ old('sizes.'.$i.'.width', $settings->label_sizes[$i][0] ?? '') }}"></label>
                <label>Height<input type="number" min="25" max="120" name="sizes[{{ $i }}][height]" value="{{ old('sizes.'.$i.'.height', $settings->label_sizes[$i][1] ?? '') }}"></label>
            </div>
        @endfor
    </section>
    <section>
        <h2>Default label by service type</h2>
        @foreach($types as $type)
            @php($index = array_search($type->label_default['stock'] ?? [], $settings->label_sizes ?? [], true))
            <p>{{ $type->name }}</p>
            <div class="row">
                <label>Design<select name="defaults[{{ $type->uuid }}][design]">
                    @foreach(['Standard','Private','QR only'] as $design)
                        <option @selected(($type->label_default['design'] ?? '') === $design)>{{ $design }}</option>
                    @endforeach
                </select></label>
                <label>Stock<select name="defaults[{{ $type->uuid }}][stock]">
                    <option value="0">60 x 40 mm</option>
                    @for($i=0; $i<4; $i++)
                        <option value="{{ $i+1 }}" @selected($index === $i)>Extra size {{ $i+1 }}</option>
                    @endfor
                </select></label>
            </div>
        @endforeach
    </section>
    <button class="primary">Save shop settings</button>
</form>
@endsection
