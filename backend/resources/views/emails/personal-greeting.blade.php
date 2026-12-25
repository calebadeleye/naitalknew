<!DOCTYPE html>
<html>
<body style="margin:0;padding:16px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#222;">
<p>{{ $greeting }}</p>
@foreach ($lines as $line)
<p>{{ $line }}</p>
@endforeach
@php $src = (isset($message) && ! empty($imagePath) && is_file($imagePath)) ? $message->embed($imagePath) : $image; @endphp
<p><img src="{{ $src }}" alt="{{ $imageAlt }}" width="420" style="width:100%;max-width:420px;height:auto;border:0;"></p>
<p>{{ $closing }}<br>
Caleb Adeleye<br>
CEO, Naitalk<br>
info@naitalk.com · 0708 705 7654</p>
</body>
</html>
