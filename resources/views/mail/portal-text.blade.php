{!! $title !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($actionUrl)
{!! $actionLabel !!}: {!! $actionUrl !!}

@endif
@if ($closing)
{!! $closing !!}

@endif
{!! $institution !!}
