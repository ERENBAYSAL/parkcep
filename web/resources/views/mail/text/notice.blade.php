Merhaba {!! $name !!},

{!! $title !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if (! empty($buttonLabel) && ! empty($url))
{!! $buttonLabel !!}: {!! $url !!}

@endif
@if (! empty($footnote))
{!! $footnote !!}

@endif
-- {!! $appName !!}
@if (! empty($showPreferences))
Bildirim tercihleriniz: {!! $preferencesUrl !!}
@endif
