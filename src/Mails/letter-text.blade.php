{!! $title !!}

@foreach ($parts as $part)
@isset($part['heading'])

{!! $part['heading'] !!}

@endisset
@isset($part['text'])
{!! $part['text'] !!}

@endisset
@isset($part['link'])
{!! $part['link'] !!}: {!! $part['href'] !!}

@endisset
@isset($part['rows'])
@foreach ($part['rows'] as [$left, $right])
{!! $left !!}{!! $right === '' ? '' : ": $right" !!}
@endforeach

@endisset
@endforeach
@if ($seller !== [])
{!! implode("\n", $seller) !!}
@endif
