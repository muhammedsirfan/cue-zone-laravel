{{-- The preheader stays code-free: inbox lists and lock screens show it. --}}
<x-mail::message :preheader="__('mail.code.preheader')" :reason="__('mail.reason.code')">
# {{ __('mail.code.subject') }}

{{ __('mail.code.intro', ['minutes' => $minutes]) }}

<x-mail::code :code="$code" :label="__('mail.code.label')" />

{{ __('mail.code.warning', ['app' => App\Support\Mail\Brand::name()]) }}

{{ __('mail.code.not_you') }}
</x-mail::message>
