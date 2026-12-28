<!doctype html>
<html lang="{{ $locale }}">
<body style="background:#f5f5f5;color:#232323;font:16px/1.6 Arial,sans-serif;padding:24px">
<div style="display:none;max-height:0;overflow:hidden">{{ $preheader }}</div>
<div style="max-width:560px;margin:auto;background:white;padding:32px;border-radius:12px">
@if (!empty($brand['logo']))
<img src="{{ $brand['logo'] }}" alt="{{ $brand['name'] }}" style="max-height:48px;max-width:240px">
@else
<strong>{{ $brand['name'] }}</strong>
@endif
{{ $slot }}
</div>
</body>
</html>
