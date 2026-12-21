@extends('invoice-layout')
@section('title', 'Business defaults')
@section('content')
<nav><a href="{{ route('admin.billing') }}">&larr; Platform</a></nav>
<h1>Business defaults</h1>
<p>These settings are copied only when a shop is created. Existing shops keep their own settings.</p>
@if(session('saved'))<p role="status">Defaults saved for {{ session('saved') }}.</p>@endif
@foreach($industries as $industry)
    <section>
        <details>
            <summary>{{ $industry->name }}</summary>
            <form method="post" action="{{ route('admin.starters.save', $industry) }}">
                @csrf
                @method('PUT')
                <label>Initial service type<input name="name" required maxlength="80" value="{{ $industry->starter['name'] ?? $industry->name }}"></label>
                <label>Item identifier<input name="identifier" required maxlength="50" value="{{ $industry->starter['identifier'] ?? 'Serial number' }}"></label>
                <div class="row">
                    <label>Label width (mm)<input name="width" type="number" min="50" max="120" value="{{ $industry->starter['width'] ?? 60 }}"></label>
                    <label>Label height (mm)<input name="height" type="number" min="25" max="120" value="{{ $industry->starter['height'] ?? 40 }}"></label>
                </div>
                <h2>Intake fields</h2>
                <p class="muted">Leave unused names blank. Public fields appear on customer tracking pages.</p>
                @for($i=0; $i<10; $i++)
                    @php($field = $industry->starter['fields'][$i] ?? [])
                    <div class="row">
                        <label>Field<input maxlength="70" name="fields[{{ $i }}][label]" value="{{ $field['label'] ?? '' }}"></label>
                        <label>Type<select name="fields[{{ $i }}][type]">
                            @foreach(['text','textarea','date','number','checkbox'] as $type)
                                <option @selected(($field['type'] ?? '') === $type)>{{ $type }}</option>
                            @endforeach
                        </select></label>
                        <label>Required<input type="checkbox" name="fields[{{ $i }}][required]" value="1" @checked($field['is_required'] ?? false)></label>
                        <label>Public<input type="checkbox" name="fields[{{ $i }}][public]" value="1" @checked($field['is_public'] ?? false)></label>
                    </div>
                @endfor
                <h2>Staff roles</h2>
                <p>Selected permissions apply to all shop tickets. Unselected permissions stay off.</p>
                @for($i=0; $i<4; $i++)
                    @php($role = $industry->starter['roles'][$i] ?? [])
                    <label>Name<input name="roles[{{ $i }}][name]" maxlength="50" value="{{ $role['name'] ?? '' }}"></label>
                    <label>Permissions<select multiple name="roles[{{ $i }}][permissions][]">
                        @foreach($permissions as $permission)
                            <option value="{{ $permission->value }}" @selected(isset($role['permissions'][$permission->value]))>{{ $permission->label() }}</option>
                        @endforeach
                    </select></label>
                @endfor
                <button class="primary">Save defaults</button>
            </form>
        </details>
    </section>
@endforeach
@endsection
