<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:24px;background:#ffffff;color:#1c1c1c;font:16px/1.5 -apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif">
<div style="max-width:600px;margin:0 auto">
    <h1 style="margin:0 0 16px;font-size:22px;line-height:1.3">{{ $title }}</h1>
    @foreach ($parts as $part)
        @isset($part['heading'])
            <h2 style="margin:28px 0 8px;font-size:17px">{{ $part['heading'] }}</h2>
        @endisset
        @isset($part['text'])
            <p style="margin:0 0 14px">{!! nl2br(e($part['text'])) !!}</p>
        @endisset
        @isset($part['link'])
            <p style="margin:0 0 14px"><a href="{{ $part['href'] }}" style="color:#1c1c1c">{{ $part['link'] }}</a></p>
        @endisset
        @isset($part['rows'])
            <table style="width:100%;margin:0 0 16px;border-collapse:collapse">
                @foreach ($part['rows'] as [$left, $right])
                    <tr>
                        <td style="padding:6px 12px 6px 0;border-bottom:1px solid #dddddd;vertical-align:top" @if ($right === '') colspan="2" @endif>{{ $left }}</td>
                        @if ($right !== '')
                            <td style="padding:6px 0;border-bottom:1px solid #dddddd;text-align:right;vertical-align:top">{{ $right }}</td>
                        @endif
                    </tr>
                @endforeach
            </table>
        @endisset
    @endforeach
    @if ($seller !== [])
        <p style="margin:28px 0 0;color:#555555;font-size:14px">{!! nl2br(e(implode("\n", $seller))) !!}</p>
    @endif
</div>
</body>
</html>
