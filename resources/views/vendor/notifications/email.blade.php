{{-- Notifications built from a MailMessage without a view of their own: password reset, email verification and any a project adds. --}}
<x-mail::message :preheader="$introLines[0] ?? null" :reason="$reason ?? null">
@if (! empty($greeting))
# {{ $greeting }}
@else
# {{ $level === 'error' ? __('Whoops!') : __('mail.greeting') }}
@endif

@foreach ($introLines as $line)
{{ $line }}

@endforeach

@isset($actionText)
<x-mail::button :url="$actionUrl" :color="$level === 'error' ? 'error' : 'primary'">
{{ $actionText }}
</x-mail::button>
@endisset

@foreach ($outroLines as $line)
{{ $line }}

@endforeach

@if (! empty($salutation))
{{ $salutation }}
@else
{{ __('mail.sign_off') }}<br>
{{ App\Support\Mail\Brand::name() }}
@endif
</x-mail::message>
