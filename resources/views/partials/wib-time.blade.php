@php($localTime = \Illuminate\Support\Carbon::parse($timestamp, 'UTC')->timezone('Asia/Jakarta')->locale('id'))
<time datetime="{{ $localTime->toIso8601String() }}">{{ $localTime->translatedFormat(($seconds ?? false) ? 'd M Y, H:i:s' : 'd M Y, H:i') }} WIB</time>
