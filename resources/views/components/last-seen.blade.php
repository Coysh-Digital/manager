{{-- When the report behind a finding was made. Not when the rule last ran - see ObservedFrom. --}}
@props(['finding'])

<span title="When the report behind this finding was made, {{ \App\Support\ViewerTimezone::apply($finding->observed_at)->format('j M Y, H:i T') }}">last seen {{ $finding->observed_at->diffForHumans(short: true) }}</span>
