<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('storefront.sandbox.title') }}</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f4f5; margin: 0; padding: 2rem 1rem; color: #18181b; }
        main { max-width: 28rem; margin: 0 auto; background: #fff; border-radius: .75rem; padding: 1.5rem; box-shadow: 0 1px 3px rgba(0,0,0,.1); }
        .notice { background: #fef3c7; border: 1px solid #f59e0b; border-radius: .5rem; padding: .75rem; font-size: .9rem; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: .5rem 1rem; }
        dt { color: #52525b; }
        button { display: block; width: 100%; margin-top: .75rem; padding: .75rem; border-radius: .5rem; border: 1px solid #d4d4d8; background: #fff; font-size: 1rem; cursor: pointer; }
        button.paid { background: #16a34a; color: #fff; border-color: #16a34a; }
        button:focus-visible { outline: 3px solid #2563eb; outline-offset: 2px; }
    </style>
</head>
<body>
<main>
    <h1>{{ __('storefront.sandbox.title') }}</h1>
    <p class="notice" role="note">{{ __('storefront.sandbox.notice') }}</p>
    <dl>
        <dt>{{ __('storefront.sandbox.description') }}</dt><dd>{{ $payment->description }}</dd>
        <dt>{{ __('storefront.sandbox.amount') }}</dt><dd>{{ number_format($payment->amount_minor / 100, 2, ',', '.') }} {{ $payment->currency }}</dd>
        <dt>{{ __('storefront.sandbox.status') }}</dt><dd>{{ $payment->status }}</dd>
    </dl>
    @if (in_array($payment->status, ['open', 'pending'], true))
        <form method="post" action="{{ url('/sandbox-psp/checkout/'.$payment->ref) }}">
            @csrf
            @foreach ($outcomes as $outcome)
                <button type="submit" name="outcome" value="{{ $outcome }}" class="{{ $outcome }}">{{ __('storefront.sandbox.'.$outcome) }}</button>
            @endforeach
        </form>
    @else
        <p><a href="{{ $payment->redirect_url }}">{{ __('storefront.sandbox.back') }}</a></p>
    @endif
</main>
</body>
</html>
